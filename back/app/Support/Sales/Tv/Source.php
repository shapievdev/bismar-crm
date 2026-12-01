<?php

declare(strict_types=1);

namespace App\Support\Sales\Tv;

use App\Support\Analytics\AnalyticsUnavailable;
use App\Support\Analytics\ClickHouse;
use Carbon\CarbonImmutable;

/** Read-only adapters. Missing datasets disable only the affected blocks. */
class Source
{
    public function __construct(private readonly ClickHouse $ch) {}

    public function snapshot(CarbonImmutable $month, CarbonImmutable $now): array
    {
        $bindings = ['from' => $month->toDateString(), 'to' => min($month->endOfMonth()->toDateString(), $now->toDateString()), 'today' => $now->toDateString(), 'clock' => $now->format('H:i:s')];
        $data = ['receipts' => null, 'plans' => null, 'employees' => null, 'collections' => null, 'freshness' => null, 'wholesale_orders' => null, 'wholesale_shipments' => null];
        $queries = [
            'plans' => ["SELECT department, sum(plan_value) elapsed_plan, max(monthly_value) month_plan, sumIf(plan_value,plan_date=toDate(:today)) day_plan FROM mart.retail_kpi_plan_day WHERE metric='revenue' AND plan_date BETWEEN toDate(:from) AND toDate(:to) GROUP BY department", $bindings],
            'employees' => ['SELECT `сотрудник_документа_ид` id, `сотрудник_документа_полное_имя` full_name, `сотрудник_документа_должность` job,`сотрудник_документа_путь_группы` group_path,u.user_ids FROM dim.employees d LEFT JOIN (SELECT employee_id,any(user_ids) user_ids FROM raw_dir.employees GROUP BY employee_id) u ON d.`сотрудник_документа_ид`=u.employee_id WHERE coalesce(`сотрудник_документа_удален`,0)=0 AND coalesce(`сотрудник_документа_недействителен`,0)=0', []],
            'collections' => ["SELECT `направление` channel, `ид_менеджера` employee_id, sumIf(coalesce(`сумма_факт`,0),`тип_значения`='Fakt' AND `дата_операции`>=toDate(:from) AND `дата_операции`<=toDate(:to)) actual, sumIf(coalesce(`сумма_план`,0),`тип_значения`='Plan') target, max(`дата_загрузки_источника`) loaded_at FROM mart.rnp_manager_collections WHERE `месяц_отчета`=toDate(:from) AND `направление` IN ('corp','opt') GROUP BY channel,employee_id", $bindings],
            'freshness' => ['SELECT max(_loaded_at) loaded_at, max(doc_datetime) last_receipt FROM raw2.cheki WHERE doc_date BETWEEN toDate(:from) AND toDate(:to)', $bindings],
            'receipts' => [$this->receiptSql(), [...$bindings, 'folder' => 'ОПТ-отдел']],
            'wholesale_orders' => [$this->wholesaleOrdersSql(), [...$bindings, 'folder' => 'ОПТ-отдел']],
            'wholesale_shipments' => [$this->wholesaleShipmentsSql(), [...$bindings, 'folder' => 'ОПТ-отдел']],
        ];
        foreach ($queries as $key => [$sql, $parameters]) {
            // Supply only placeholders actually used by the query.
            $parameters = array_filter($parameters, fn ($key) => str_contains($sql, ':'.$key), ARRAY_FILTER_USE_KEY);
            try {
                $data[$key] = $this->ch->select($sql, $parameters);
            } catch (AnalyticsUnavailable) {
                // The public response names the missing business input, never the SQL error.
            }
        }

        return $data;
    }

    /** Classify wholesale by the employee folder and the order's responsible account. */
    private function wholesaleCtes(): string
    {
        return <<<'SQL'
            WITH active_employees AS (
                SELECT employee_id,any(user_ids) user_ids,any(employee_group_path) folder_path
                FROM raw_dir.employees
                WHERE coalesce(deleted,0)=0 AND coalesce(invalid,0)=0
                GROUP BY employee_id
            ), roster AS (
                SELECT employee_id FROM active_employees
                WHERE arrayExists(x->lowerUTF8(trim(x))=lowerUTF8(:folder),splitByChar('/',coalesce(folder_path,'')))
            ), account_links AS (
                SELECT employee_id,employee_id responsible_id FROM active_employees
                UNION ALL
                SELECT employee_id,arrayJoin(extractAll(coalesce(user_ids,''),'[a-fA-F0-9]{8}-[a-fA-F0-9]{4}-[a-fA-F0-9]{4}-[a-fA-F0-9]{4}-[a-fA-F0-9]{12}')) responsible_id FROM active_employees
            ), accounts AS (
                SELECT lower(l.responsible_id) account_id,any(l.employee_id) owner_id
                FROM account_links l GROUP BY account_id HAVING uniqExact(l.employee_id)=1
            ), headers AS (
                SELECT doc_uuid,
                    argMax(tuple(doc_date,doc_posted,doc_deleted,`Док_Ответственный_id`,`Док_СуммаДокумента`,`Док_ПричинаОтмены_id`),_loaded_at) v,
                    max(_loaded_at) loaded_at
                FROM raw2.zakazy_head
                WHERE doc_type='ЗаказПокупателя'
                GROUP BY doc_uuid
            ), wholesale_links AS (
                SELECT h.doc_uuid order_id,a.owner_id employee_id,h.v v,h.loaded_at loaded_at
                FROM headers h INNER JOIN accounts a ON lower(toString(h.v.4))=a.account_id
                WHERE a.owner_id IN (SELECT employee_id FROM roster)
            )
            SQL;
    }

    private function wholesaleOrdersSql(): string
    {
        return $this->wholesaleCtes().<<<'SQL'

            SELECT employee_id,count() orders,sum(v.5) order_total,max(loaded_at) loaded_at
            FROM wholesale_links
            WHERE v.2=1 AND v.3=0 AND v.6=toUUID('00000000-0000-0000-0000-000000000000')
                AND v.1 BETWEEN toDate(:from) AND toDate(:to)
            GROUP BY employee_id
            SQL;
    }

    private function wholesaleShipmentsSql(): string
    {
        return $this->wholesaleCtes().<<<'SQL'

            SELECT w.employee_id employee_id,sum(s.amount) revenue,uniqExact(s.doc_id) documents,
                max(s._loaded_at) loaded_at
            FROM raw2.sales s INNER JOIN wholesale_links w ON s.order_id=w.order_id
            WHERE s.doc_posted=1 AND s.doc_deleted=0
                AND s.doc_type IN ('РасходнаяНакладная','ПриходнаяНакладная')
                AND s.doc_date BETWEEN toDate(:from) AND toDate(:to)
            GROUP BY w.employee_id
            SQL;
    }

    private function receiptSql(): string
    {
        return $this->wholesaleCtes().<<<'SQL'
            , latest AS (
                SELECT doc_id, line_no,
                    argMax(tuple(doc_date,doc_datetime,doc_posted,doc_deleted,is_return,source_receipt_id,customer_id,seller_id,item_id,amount_total,if(order_id!=toUUID('00000000-0000-0000-0000-000000000000'),order_id,doc_order_id)),_loaded_at) v
                FROM raw2.cheki
                WHERE doc_date BETWEEN subtractDays(toDate(:from),7) AND toDate(:to)
                GROUP BY doc_id,line_no
            ), original_lines AS (
                SELECT doc_id,line_no,
                    argMax(tuple(customer_id,seller_id,item_id,is_return,doc_posted,doc_deleted,if(order_id!=toUUID('00000000-0000-0000-0000-000000000000'),order_id,doc_order_id)),_loaded_at) v
                FROM raw2.cheki WHERE doc_id IN (SELECT v.6 FROM latest WHERE v.5=1)
                GROUP BY doc_id,line_no
            ), originals AS (
                SELECT doc_id,v.3 item_id,any(v.1) customer_id,any(v.2) seller_id,
                    uniqExact(v.1) clients,uniqExact(v.2) sellers,any(v.7) order_id,uniqExact(v.7) order_count
                FROM original_lines WHERE v.4=0 AND v.5=1 AND v.6=0
                GROUP BY doc_id,item_id
            ), clients AS (
                SELECT `контрагент_ид_справочника` client_id,
                    any(`контрагент_путь_группы`) path
                FROM dim.counterparties GROUP BY client_id
            ), items AS (
                SELECT `товар_ид` item_id,any(`товар_группа_уровень_1`) folder
                FROM dim.item GROUP BY item_id
            ), classified AS (
                SELECT l.doc_id doc_id,l.line_no line_no,l.v.1 day,l.v.2 moment,l.v.5 returned,
                    if(l.v.5=1,o.seller_id,l.v.8) seller_id,
                    if(l.v.5=1,o.customer_id,l.v.7) customer_id,
                    if(l.v.5=1,-abs(toFloat64(l.v.10)),toFloat64(l.v.10)) revenue,
                    l.v.9 item_id,if(l.v.5=1,o.order_id,l.v.11) order_id,
                    (l.v.5=0 OR (o.clients=1 AND o.sellers=1 AND o.order_count=1)) linked
                FROM latest l LEFT JOIN originals o ON l.v.6=o.doc_id AND l.v.9=o.item_id
                WHERE l.v.3=1 AND l.v.4=0
                    AND (l.v.1<toDate(:today) OR formatDateTime(l.v.2,'%H:%i:%S')<=:clock)
            ), retail AS (
                SELECT c.*, i.folder,
                    multiIf(
                        i.folder IN ('04 Инструменты и оборудование','05 Ручной инструмент','15 Сад'),'ЭИ',
                        i.folder IN ('11 Сантехника','12 Хозяйственные товары'),'ХОЗ',
                        i.folder IN ('02 Электротовары','03 Освещение'),'ЭЛЕК',
                        i.folder='01 Инженерная сантехника','Вода',
                        startsWith(i.folder,'07 '),'КРЕПЕЖ',
                        i.folder='08 Лакокрасочные материалы','ЛКМ','') department
                FROM classified c
                LEFT JOIN clients d ON toString(c.customer_id)=d.client_id
                LEFT JOIN items i ON toString(c.item_id)=i.item_id
                WHERE c.linked AND c.order_id NOT IN (SELECT order_id FROM wholesale_links) AND (
                    c.customer_id=toUUID('00000000-0000-0000-0000-000000000000')
                    OR arrayExists(x->trim(x)='Розница',splitByChar('/',coalesce(d.path,'')))
                )
            )
            SELECT bucket,scope.1 scope_kind,scope.2 entity,
                sum(revenue) revenue,
                uniqExactIf(doc_id,returned=0) receipts,
                countIf(returned=0) positions
            FROM retail
            ARRAY JOIN arrayFilter(x->x!='',[
                if(day>=toDate(:from),'month',''),
                if(day=toDate(:today),'day',''),
                if(day=subtractDays(toDate(:today),7) AND formatDateTime(moment,'%H:%i:%S')<=:clock,'previous','')
            ]) AS bucket
            ARRAY JOIN [('store',''),('department',department),('employee',toString(seller_id))] AS scope
            GROUP BY bucket,scope_kind,entity
            SQL;
    }
}
