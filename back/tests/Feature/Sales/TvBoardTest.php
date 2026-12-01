<?php

declare(strict_types=1);

namespace Tests\Feature\Sales;

use App\Enums\Permission;
use App\Enums\SalesPlanKind;
use App\Models\SalesPerson;
use App\Models\SalesPlan;
use App\Support\Analytics\AnalyticsUnavailable;
use App\Support\Analytics\ClickHouse;
use App\Support\Sales\Tv\Board;
use App\Support\Sales\Tv\Metrics;
use App\Support\Sales\Tv\Source;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\Concerns\ActsAsSpaClient;
use Tests\Concerns\MakesUsers;
use Tests\Support\FakeClickHouse;
use Tests\TestCase;

final class TvBoardTest extends TestCase
{
    use ActsAsSpaClient, MakesUsers, RefreshDatabase;

    private function snapshot(): array
    {
        return [
            'receipts' => [
                ['scope_kind' => 'store', 'entity' => '', 'bucket' => 'month', 'revenue' => 550, 'receipts' => 20, 'positions' => 40],
                ['scope_kind' => 'store', 'entity' => '', 'bucket' => 'day', 'revenue' => 55, 'receipts' => 10, 'positions' => 20],
                ['scope_kind' => 'store', 'entity' => '', 'bucket' => 'previous', 'revenue' => 100, 'receipts' => 20, 'positions' => 30],
                ['scope_kind' => 'department', 'entity' => 'Вода', 'bucket' => 'day', 'revenue' => 30, 'receipts' => 6, 'positions' => 12],
                ['scope_kind' => 'department', 'entity' => 'ЛКМ', 'bucket' => 'day', 'revenue' => 25, 'receipts' => 5, 'positions' => 8],
                ['scope_kind' => 'employee', 'entity' => 'employee-a', 'bucket' => 'day', 'revenue' => 30, 'receipts' => 6, 'positions' => 12],
                ['scope_kind' => 'employee', 'entity' => 'employee-b', 'bucket' => 'day', 'revenue' => 25, 'receipts' => 10, 'positions' => 8],
            ],
            'plans' => [
                ['department' => '__STORE__', 'month_plan' => 1000, 'day_plan' => 100],
                ['department' => 'Вода', 'month_plan' => 100, 'day_plan' => 30],
                ['department' => 'ЛКМ', 'month_plan' => 100, 'day_plan' => 10],
            ],
            'employees' => [
                ['id' => 'employee-a', 'full_name' => 'Иванов Иван Иванович', 'job' => 'Продавец'],
                ['id' => 'employee-b', 'full_name' => 'Петров Пётр Петрович', 'job' => 'Аккаунт-менеджер'],
            ],
            'collections' => [
                ['channel' => 'corp', 'employee_id' => 'employee-b', 'actual' => 400, 'target' => 500],
                ['channel' => 'corp', 'employee_id' => 'dismissed', 'actual' => 999, 'target' => 100],
                ['channel' => 'corp', 'employee_id' => 'employee-a', 'actual' => 999, 'target' => 100],
            ],
            'freshness' => [['loaded_at' => '2026-11-19 09:00:00', 'last_receipt' => '2026-11-19 11:59:00']],
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-19 12:00:00', 'Europe/Moscow'));
        $source = Mockery::mock(Source::class);
        $source->shouldReceive('snapshot')->andReturn($this->snapshot());
        $this->app->instance(Source::class, $source);
        $this->app->instance(ClickHouse::class, FakeClickHouse::empty());
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_a_screen_account_gets_only_the_percentage_projection(): void
    {
        $user = $this->userWith(Permission::ViewTvBoard);
        $response = $this->actingAs($user)->getJson(route('analytics.race.tv', ['period' => '2026-11']))->assertOk();
        $response->assertJsonPath('data.channels.0.completion', 55)
            ->assertJsonPath('data.corp.managers.0.name', 'Пётр П.')
            ->assertJsonPath('data.corp.managers.0.completion', 80)
            ->assertJsonCount(1, 'data.corp.managers');
        $json = $response->getContent();
        foreach (['revenue', 'amount', 'target', 'month_plan', 'day_plan', 'client_id', 'customer_name', 'full_name', 'Иванов Иван', '400', '500'] as $private) {
            $this->assertStringNotContainsString($private, $json);
        }
        $this->getJson(route('analytics.sales'))->assertForbidden();
        $this->getJson(route('analytics.race'))->assertForbidden();
    }

    public function test_wholesale_source_is_visible_without_publishing_order_amounts_or_an_unplanned_ranking(): void
    {
        $snapshot = $this->snapshot();
        $snapshot['employees'][0]['group_path'] = 'Компания / ОПТ-отдел';
        $snapshot['employees'][1]['group_path'] = 'Корпоративный отдел';
        $snapshot['wholesale_orders'] = [['employee_id' => 'employee-a', 'orders' => 7, 'order_total' => 1234567]];
        $source = Mockery::mock(Source::class);
        $source->shouldReceive('snapshot')->andReturn($snapshot);
        $this->app->instance(Source::class, $source);

        $response = $this->actingAs($this->userWith(Permission::ViewTvBoard))
            ->getJson(route('analytics.race.tv', ['period' => '2026-11']))->assertOk();
        $response->assertJsonPath('data.opt.source.available', true)
            ->assertJsonPath('data.opt.source.has_orders', true)
            ->assertJsonPath('data.opt.source.people.0', 'Иван И.')
            ->assertJsonCount(1, 'data.opt.source.people')
            ->assertJsonCount(0, 'data.opt.representatives')
            ->assertJsonPath('data.channels.2.completion', null);
        $this->assertStringNotContainsString('order_total', $response->getContent());
        $this->assertStringNotContainsString('1234567', $response->getContent());
    }

    public function test_wholesale_personal_plan_uses_shipments_and_never_order_amounts(): void
    {
        $snapshot = $this->snapshot();
        $snapshot['employees'][0]['group_path'] = 'ОПТ-отдел';
        $snapshot['employees'][0]['job'] = 'Торговый представитель';
        $snapshot['wholesale_orders'] = [['employee_id' => 'employee-a', 'order_total' => 9999999, 'orders' => 40]];
        $snapshot['wholesale_shipments'] = [['employee_id' => 'employee-a', 'revenue' => 600, 'documents' => 3]];
        $source = Mockery::mock(Source::class);
        $source->shouldReceive('snapshot')->andReturn($snapshot);
        $this->app->instance(Source::class, $source);
        $person = $this->learner();
        $person->update(['last_name' => 'Иванов', 'first_name' => 'Иван', 'middle_name' => 'Иванович']);
        $seller = SalesPerson::query()->create(['external_name' => 'Опт Иванов', 'user_id' => $person->id]);
        SalesPlan::query()->create(['period' => '2026-11-01', 'kind' => SalesPlanKind::Person, 'sales_person_id' => $seller->id, 'revenue' => 1000]);

        $data = app(Board::class)->forMonth(CarbonImmutable::parse('2026-11-01'));
        $this->assertSame('shipments', $data['opt']['source']['basis']);
        $this->assertTrue($data['opt']['source']['shipments_available']);
        $this->assertTrue($data['opt']['source']['has_shipments']);
        $this->assertEquals(60, $data['opt']['representatives'][0]['completion']);
        $this->assertCount(0, $data['retail']['consultants']);
        $this->assertNull($data['channels'][2]['completion']); // Personal plans do not replace the channel plan.
        $this->assertStringNotContainsString('9999999', json_encode($data));
        $this->assertStringNotContainsString('revenue', json_encode($data));
    }

    public function test_placeholder_and_future_loading_dates_are_unknown_not_live_timestamps(): void
    {
        $snapshot = $this->snapshot();
        $snapshot['wholesale_shipments'] = [['employee_id' => 'employee-a', 'revenue' => 600, 'loaded_at' => '1970-01-01 00:00:00.000']];
        $snapshot['wholesale_orders'] = [['employee_id' => 'employee-a', 'loaded_at' => '2099-01-01 00:00:00']];
        $snapshot['freshness'][0]['loaded_at'] = '1970-01-01 00:00:00';
        $source = Mockery::mock(Source::class);
        $source->shouldReceive('snapshot')->andReturn($snapshot);
        $this->app->instance(Source::class, $source);
        $data = app(Board::class)->forMonth(CarbonImmutable::parse('2026-11-01'));
        $this->assertTrue($data['opt']['source']['has_shipments']);
        $this->assertNull($data['opt']['source']['shipments_loaded_at']);
        $this->assertNull($data['opt']['source']['loaded_at']);
        $this->assertNull($data['freshness']['loaded_at']);
        $this->assertTrue($data['freshness']['stale']);
    }

    public function test_receipt_ratios_are_not_double_counted_across_departments_and_records_require_ten_checks(): void
    {
        $board = app(Board::class)->forMonth(CarbonImmutable::parse('2026-11-01'));
        $metrics = collect($board['retail']['metrics'])->keyBy('code');
        $this->assertEquals(55, $metrics['R1']['value']);
        $this->assertEquals(50, $metrics['R4']['value']);
        $this->assertEquals(110, $metrics['R5']['value']);
        $this->assertEquals(133, $metrics['R6']['value']);
        $this->assertNull($metrics['R2']['value']);
        $this->assertSame('ЛКМ', $board['retail']['departments'][0]['id']);
        $this->assertSame(1, $board['retail']['departments'][0]['rank']);
        $records = collect($board['retail']['records'])->keyBy('code');
        $this->assertSame('Пётр П.', $records['R14']['name']);
        $this->assertNull($board['company']['metrics'][0]['value']);
    }

    public function test_status_boundaries_use_percentage_points_before_display_rounding(): void
    {
        $this->assertSame('on-track', Metrics::status(51, 48));
        $this->assertSame('on-track', Metrics::status(45, 48));
        $this->assertSame('ahead', Metrics::status(51.01, 48));
        $this->assertSame('behind', Metrics::status(44.99, 48));
        $this->assertSame('unknown', Metrics::status(null, 48));
        $this->assertSame('Юсуп И.', Metrics::shortName('ЭЛЕК Исмаилов Юсуп'));
        $this->assertNull(Metrics::shortName('Касса №1'));
        $this->assertNull(Metrics::shortName('ОПТ Менеджер Север'));
        $this->assertNull(Metrics::shortName('ОПТ Оператор Камиль'));
        $this->assertSame('Иван К.', Metrics::shortName('Кассиров Иван Иванович'));
        $this->assertNull(Metrics::percent(55, 0));
        $this->assertEqualsWithDelta(110, Metrics::percent(55, 50), 0.000001);
    }

    public function test_guest_and_unprivileged_users_cannot_read_and_invalid_periods_are_rejected(): void
    {
        $this->getJson(route('analytics.race.tv'))->assertUnauthorized();
        $this->actingAs($this->learner())->getJson(route('analytics.race.tv'))->assertForbidden();
        $this->actingAs($this->userWith(Permission::ViewAnalytics));
        $this->getJson(route('analytics.race.tv', ['period' => '2026-13']))->assertUnprocessable();
        $this->getJson(route('analytics.race.tv', ['period' => '2026-12']))->assertUnprocessable();
    }

    public function test_failure_of_one_source_does_not_cancel_other_blocks(): void
    {
        $ch = new class extends ClickHouse
        {
            public function select(string $sql, array $bindings = []): array
            {
                if (str_contains($sql, 'retail_kpi_plan_day')) {
                    return [['department' => '__STORE__', 'month_plan' => 1000, 'day_plan' => 100]];
                }
                throw new AnalyticsUnavailable('private error');
            }
        };
        $snapshot = (new Source($ch))->snapshot(CarbonImmutable::parse('2026-11-01'), CarbonImmutable::now());
        $this->assertCount(1, $snapshot['plans']);
        $this->assertNull($snapshot['receipts']);
        $this->assertNull($snapshot['collections']);
    }
}
