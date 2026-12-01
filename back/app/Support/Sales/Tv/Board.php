<?php

declare(strict_types=1);

namespace App\Support\Sales\Tv;

use App\Enums\SalesPlanKind;
use App\Models\SalesPlan;
use Carbon\CarbonImmutable;

/** Public TV projection: never return monetary facts, plans or client names. */
class Board
{
    private const DEPARTMENTS = ['ЭИ' => 'ЭИ и сад', 'ХОЗ' => 'Сантехника и хоз', 'ЭЛЕК' => 'Электрика', 'Вода' => 'Водоснабжение', 'КРЕПЕЖ' => 'Крепёж', 'ЛКМ' => 'ЛКМ'];

    public function __construct(private readonly Source $source) {}

    public function forMonth(CarbonImmutable $month): array
    {
        $now = CarbonImmutable::now('Europe/Moscow');
        $month = $month->startOfMonth();
        $data = $this->source->snapshot($month, $now);
        $known = $data['receipts'] !== null;
        $plans = collect($data['plans'] ?? [])->keyBy('department');
        $employees = collect($data['employees'] ?? [])->keyBy('id');
        $accounts = [];
        foreach ($data['employees'] ?? [] as $employee) {
            preg_match_all('/[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}/i', (string) ($employee['user_ids'] ?? ''), $ids);
            foreach ($ids[0] as $id) {
                $accounts[strtolower($id)][$employee['id']] = $employee;
            }
        }
        foreach ($accounts as $id => $matches) {
            if (count($matches) === 1) {
                $employees->put($id, array_values($matches)[0]);
            } else {
                $employees->forget($id);
            }
        }

        $wholesaleSource = $data['wholesale_orders'] ?? null;
        $wholesaleFacts = $data['wholesale_shipments'] ?? null;
        $wholesaleShipmentLoaded = collect($wholesaleFacts ?? [])->pluck('loaded_at')->filter()->max();
        $wholesaleShipmentLoaded = $this->loadedAt($wholesaleShipmentLoaded, $now)?->toIso8601String();
        $wholesaleLoaded = collect($wholesaleSource ?? [])->pluck('loaded_at')->filter()->max();
        $wholesaleLoaded = $this->loadedAt($wholesaleLoaded, $now)?->toIso8601String();
        $wholesalePeople = collect($data['employees'] ?? [])->filter(function ($person): bool {
            $folders = array_map(fn ($part) => mb_strtolower(trim($part)), explode('/', (string) ($person['group_path'] ?? '')));

            return in_array('опт-отдел', $folders, true);
        })->unique('id')->map(fn ($person) => Metrics::shortName((string) $person['full_name']))->filter()->sort()->values()->all();
        $wholesaleMissing = $wholesaleFacts !== null
            ? 'Фактические отгрузки по заказам опта подключены. Не найден утверждённый план продаж канала.'
            : 'Источник фактических отгрузок по заказам опта пока недоступен.';

        $current = $month->isSameMonth($now);
        $sum = function (string $scope, string $entity, string $bucket) use ($data, $known): ?array {
            if (! $known) {
                return null;
            }
            $row = collect($data['receipts'])->first(fn ($row) => $row['scope_kind'] === $scope && $row['entity'] === $entity && $row['bucket'] === $bucket);

            return $row ?? ['revenue' => 0, 'receipts' => 0, 'positions' => 0];
        };
        $storeMonth = $sum('store', '', 'month');
        $storeDay = $current ? $sum('store', '', 'day') : null;
        $previous = $current ? $sum('store', '', 'previous') : null;
        $storePlan = $plans->get('__STORE__');
        $monthCompletion = Metrics::percent($this->number($storeMonth, 'revenue'), $this->number($storePlan, 'month_plan'));
        $dayCompletion = Metrics::percent($this->number($storeDay, 'revenue'), $this->number($storePlan, 'day_plan'));
        $hourlyMissing = 'Не подключён утверждённый профиль часов розницы.';
        $channelMissing = 'Не найден подтверждённый план продаж канала и единый источник отгрузок по правилам ТВ.';
        $channels = [];
        foreach (['retail' => 'Розница', 'corp' => 'Корпоративный отдел', 'opt' => 'Опт'] as $id => $label) {
            $channels[] = ['id' => $id, 'label' => $label, 'completion' => $id === 'retail' ? $this->rounded($monthCompletion) : null, 'status' => 'unknown', 'rank' => null];
        }
        // Company totals and shares require all three channels; never label retail as the company.
        $company = [
            $this->metric('C1', 'Компания · план месяца', null, 'Для сводки нужны утверждённые планы и продажи всех трёх каналов.'),
        ];
        foreach ($channels as $channel) {
            $company[] = $this->metric('C2-'.$channel['id'], $channel['label'].' · план месяца', $channel['completion'], $channel['id'] === 'retail' ? 'Нет плана или данных чеков.' : ($channel['id'] === 'opt' ? $wholesaleMissing : $channelMissing));
        }
        $company[] = $this->metric('C3', 'Прогноз месяца по каналам', null, 'Нужны планы каналов и утверждённые профили темпа.');
        $company[] = $this->metric('C4', 'Доли каналов в продажах', null, 'Не рассчитываются по неполной сумме каналов.');
        $retailMetrics = [
            $this->metric('R1', 'План дня', $dayCompletion, $current ? 'Нет дневного плана или данных чеков.' : 'Дневные показатели доступны для текущего месяца.'),
            $this->metric('R2', 'Темп к текущей минуте', null, $hourlyMissing),
            $this->metric('R3', 'Отклонение от темпа', null, $hourlyMissing, 'pp'),
            $this->metric('R4', 'Чеки к прошлой неделе', Metrics::percent($this->number($storeDay, 'receipts'), $this->number($previous, 'receipts')), 'Нет сопоставимого прошлого дня.'),
            $this->metric('R5', 'Средний чек к прошлой неделе', Metrics::percent($this->average($storeDay, 'revenue'), $this->average($previous, 'revenue')), 'Нет сопоставимого прошлого дня.'),
            $this->metric('R6', 'Позиций в чеке к прошлой неделе', Metrics::percent($this->average($storeDay, 'positions'), $this->average($previous, 'positions')), 'Нет сопоставимого прошлого дня.'),
            $this->metric('R7', 'План месяца', $monthCompletion, 'Нет месячного плана или данных чеков.'),
            $this->metric('R8', 'Прогноз месяца', null, $hourlyMissing),
        ];
        $departments = [];
        foreach (self::DEPARTMENTS as $key => $name) {
            $plan = $plans->get($key);
            $day = $current ? $sum('department', $key, 'day') : null;
            $fact = $sum('department', $key, 'month');
            $completion = Metrics::percent($this->number($day, 'revenue'), $this->number($plan, 'day_plan'));
            $departments[] = ['id' => $key, 'name' => $name, 'completion' => $this->rounded($completion), 'month_completion' => $this->rounded(Metrics::percent($this->number($fact, 'revenue'), $this->number($plan, 'month_plan'))), 'rank' => null, 'status' => 'unknown', '_sort' => $completion];
        }
        $departments = $this->rank($departments);
        $consultants = [];
        $representatives = [];
        $personalPlans = SalesPlan::query()->where('period', $month->toDateString())->where('kind', SalesPlanKind::Person)->where('revenue', '>', 0)->with('salesPerson.user')->get();
        foreach ($personalPlans as $personalPlan) {
            $user = $personalPlan->salesPerson?->user;
            if ($user === null || $user->dismissed_at !== null) {
                continue;
            }
            // Require an exact, unique directory match; do not guess from till names.
            $matches = $employees->filter(fn ($row) => mb_strtolower(trim((string) $row['full_name'])) === mb_strtolower(trim($user->name)))->unique('id');
            if ($matches->count() !== 1) {
                continue;
            }
            $employee = $matches->first();
            $name = Metrics::shortName((string) $employee['full_name']);
            $inWholesale = in_array('опт-отдел', array_map(fn ($folder) => mb_strtolower(trim($folder)), explode('/', (string) ($employee['group_path'] ?? ''))), true);
            if ($inWholesale) {
                if ($wholesaleFacts !== null && $name !== null && str_contains(mb_strtolower((string) ($employee['job'] ?? '')), 'торговый представитель')) {
                    $shipments = collect($wholesaleFacts)->firstWhere('employee_id', (string) $employee['id']);
                    $completion = Metrics::percent((float) ($shipments['revenue'] ?? 0), (float) $personalPlan->revenue);
                    $representatives[] = ['id' => (string) $employee['id'], 'name' => $name, 'completion' => $this->rounded($completion), 'rank' => null, '_sort' => $completion];
                }

                continue;
            }
            $fact = $sum('employee', (string) $employee['id'], 'month');
            $completion = Metrics::percent($this->number($fact, 'revenue'), (float) $personalPlan->revenue);
            if ($name !== null && $completion !== null) {
                $consultants[] = ['id' => (string) $employee['id'], 'name' => $name, 'completion' => $this->rounded($completion), 'rank' => null, '_sort' => $completion];
            }
        }
        $records = $this->records($data['receipts'] ?? [], $employees->all(), $storeDay, $departments, $sum, $current && $known);
        $corporate = [
            $this->metric('K1', 'План продаж месяца', null, $channelMissing),
            $this->metric('K2', 'Темп и статус', null, 'Не подключён рабочий календарь канала.'),
            $this->metric('K3', 'Прогноз месяца', null, 'Нужны план продаж и рабочий календарь.'),
            $this->metric('K4', 'План оплат отдела', null, 'Личные планы оплат найдены, но не заменяют утверждённый план канала.'),
            $this->metric('K7', 'Активная база АМ', null, 'Нужно подтвердить закрепление АМ и состав базы за три месяца.'),
            $this->metric('K8', 'Новые клиенты хантеров', null, 'Нет подтверждённого реквизита «Привлёк» и личных планов новых клиентов.'),
        ];
        $wholesale = [
            $this->metric('O1', 'План продаж месяца', null, $wholesaleMissing),
            $this->metric('O2', 'Темп и статус', null, 'Не подключён рабочий календарь канала.'),
            $this->metric('O3', 'Прогноз месяца', null, 'Нужны план продаж и рабочий календарь.'),
            $this->metric('O6', 'План АКБ', null, 'Не найдены утверждённые планы АКБ торговых представителей.'),
            $this->metric('O7', 'Выполнение маршрута', null, 'Визиты Моби-С пока не подключены.'),
            $this->metric('O8', 'Фокусные группы', null, 'Нет утверждённых планов фокусных групп.'),
        ];
        $payments = [];
        foreach ($data['collections'] ?? [] as $row) {
            $employee = $employees->get($row['employee_id']);
            $name = $employee ? Metrics::shortName((string) $employee['full_name']) : null;
            if ($name === null || (float) $row['target'] <= 0 || $row['channel'] !== 'corp' || ! str_contains(mb_strtolower((string) $employee['job']), 'аккаунт')) {
                continue;
            }
            $payments[] = ['id' => (string) $row['employee_id'], 'name' => $name, 'completion' => $this->rounded(Metrics::percent((float) $row['actual'], (float) $row['target']))];
        }
        usort($payments, fn ($a, $b) => strcmp($a['name'], $b['name'])); // K6 is not the sales ranking K5.
        $freshness = $data['freshness'][0] ?? null;
        $loaded = $this->loadedAt($freshness['loaded_at'] ?? null, $now);

        return [
            'period' => $month->format('Y-m'), 'generated_at' => $now->toIso8601String(),
            'refresh_seconds' => 300, 'slide_seconds' => 20, 'channels' => $channels,
            'freshness' => ['loaded_at' => $loaded?->toIso8601String(), 'last_receipt_at' => $freshness['last_receipt'] ?? null, 'stale' => $loaded === null || $loaded->diffInSeconds($now, true) > 300],
            'company' => ['metrics' => $company],
            'retail' => ['metrics' => $retailMetrics, 'departments' => $departments, 'consultants' => array_slice($this->rank($consultants), 0, 10), 'records' => $records],
            'corp' => ['metrics' => $corporate, 'managers' => $payments],
            'opt' => ['metrics' => $wholesale, 'teams' => [], 'representatives' => array_slice($this->rank($representatives), 0, 10), 'source' => ['available' => $wholesaleSource !== null || $wholesaleFacts !== null, 'folder' => 'ОПТ-отдел', 'people' => $wholesalePeople, 'has_orders' => ! empty($wholesaleSource), 'loaded_at' => $wholesaleLoaded, 'basis' => 'shipments', 'shipments_available' => $wholesaleFacts !== null, 'has_shipments' => ! empty($wholesaleFacts), 'shipments_loaded_at' => $wholesaleShipmentLoaded]],
            'notes' => [
                'Предварительная классификация канала — по папке клиента в справочнике 1С; анонимный чек с пустым UUID клиента считается розничным. Неизвестные непустые клиенты, ЕКОМ, корп и опт исключены. Нужна сверка с утверждённым реквизитом канала.',
                'Возврат учитывается в день возврата по клиенту и продавцу исходного чека. Возвраты без однозначной связи пропущены.',
                'Без утверждённого почасового профиля темп и прогноз розницы пропущены. Корп и опт не используют календарные дни вместо рабочего календаря.',
                'Опт определяется ответственным в заказе из папки «ОПТ-отдел». Факт — проведённые реализации и связанные возвраты по дате документа; дата создания заказа не ограничивает месяц отгрузки. Возвраты без связи с заказом не распределяются между каналами.',
                'Ровно ±3 п.п. относятся к статусу «В графике». Отсутствующий показатель — не нулевой результат.',
            ],
        ];
    }

    private function records(array $rows, array $employees, ?array $store, array $departments, callable $sum, bool $available): array
    {
        $records = [];
        $eligible = collect($rows)->filter(fn ($row) => $row['bucket'] === 'day' && $row['scope_kind'] === 'employee' && isset($employees[$row['entity']]) && Metrics::shortName((string) $employees[$row['entity']]['full_name']) !== null);
        foreach (['R12' => 'Лидер дня', 'R14' => 'Лучший средний чек', 'R15' => 'Больше позиций в чеке'] as $code => $label) {
            $candidates = $eligible->filter(fn ($row) => ($code === 'R12' && (float) $row['revenue'] > 0) || ($code !== 'R12' && (int) $row['receipts'] >= 10))->sortByDesc(fn ($row) => $code === 'R12' ? (float) $row['revenue'] : $this->average($row, $code === 'R14' ? 'revenue' : 'positions'));
            $winner = $available ? $candidates->first() : null;
            $value = $winner ? ($code === 'R12' ? Metrics::percent((float) $winner['revenue'], $this->number($store, 'revenue')) : Metrics::percent($this->average($winner, $code === 'R14' ? 'revenue' : 'positions'), $this->average($store, $code === 'R14' ? 'revenue' : 'positions'))) : null;
            $records[] = [...$this->metric($code, $label, $value, 'Недостаточно подтверждённых данных.'), 'name' => $winner ? Metrics::shortName((string) $employees[$winner['entity']]['full_name']) : null];
        }
        $surges = [];
        foreach ($departments as $department) {
            $day = $sum('department', $department['id'], 'day');
            $previous = $sum('department', $department['id'], 'previous');
            $index = Metrics::percent($this->number($day, 'revenue'), $this->number($previous, 'revenue'));
            if ($available && $index !== null) {
                $surges[] = ['name' => $department['name'], 'value' => $index - 100];
            }
        }
        usort($surges, fn ($a, $b) => $b['value'] <=> $a['value']);
        $records[] = [...$this->metric('R13', 'Рывок дня', $surges[0]['value'] ?? null, 'Нет сопоставимого прошлого дня.'), 'name' => $surges[0]['name'] ?? null];

        return $records;
    }

    private function rank(array $rows): array
    {
        usort($rows, fn ($a, $b) => ($b['_sort'] ?? -INF) <=> ($a['_sort'] ?? -INF) ?: strcmp($a['name'], $b['name']));
        $position = 0;
        $previous = null;
        foreach ($rows as $index => &$row) {
            if ($row['_sort'] !== null && $row['_sort'] !== $previous) {
                $position = $index + 1;
            }
            $row['rank'] = $row['_sort'] === null ? null : $position;
            $previous = $row['_sort'];
            unset($row['_sort']);
        }
        unset($row);

        return $rows;
    }

    private function loadedAt(mixed $value, CarbonImmutable $now): ?CarbonImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }
        try {
            $loaded = CarbonImmutable::parse($value, 'UTC');
        } catch (\Exception) {
            return null;
        }

        // ETL uses the Unix epoch when loading metadata has not been populated.
        // Never substitute the response time for an unknown source timestamp.
        return $loaded->year < 2000 || $loaded->greaterThan($now->addMinutes(5)) ? null : $loaded;
    }

    private function metric(string $code, string $label, ?float $value, string $reason, string $unit = 'percent'): array
    {
        return ['code' => $code, 'label' => $label, 'value' => $value === null ? null : round($value, $unit === 'pp' ? 1 : 0), 'unit' => $unit, 'reason' => $value === null ? $reason : null];
    }

    private function rounded(?float $value): ?float
    {
        return $value === null ? null : round($value);
    }

    private function number(?array $row, string $key): ?float
    {
        return isset($row[$key]) ? (float) $row[$key] : null;
    }

    private function average(?array $row, string $key): ?float
    {
        return $row !== null && (int) $row['receipts'] > 0 ? (float) $row[$key] / (int) $row['receipts'] : null;
    }
}
