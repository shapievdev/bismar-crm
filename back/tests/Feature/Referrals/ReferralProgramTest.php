<?php

declare(strict_types=1);

namespace Tests\Feature\Referrals;

use App\Actions\Referrals\ProcessReferrals;
use App\Actions\Referrals\RegisterReferral;
use App\Enums\DepartmentRole;
use App\Enums\Permission;
use App\Models\Achievement;
use App\Models\AchievementAward;
use App\Models\Department;
use App\Models\EmployeeReferral;
use App\Models\Message;
use App\Models\ReferralProgram;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\ActsAsSpaClient;
use Tests\Concerns\MakesUsers;
use Tests\TestCase;

final class ReferralProgramTest extends TestCase
{
    use ActsAsSpaClient, MakesUsers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00:00'));
    }

    public function test_new_employee_records_referrer_and_snapshot_and_requires_hire_date(): void
    {
        $referrer = User::factory()->create();
        $payload = ['last_name' => 'Друг', 'first_name' => 'Иван', 'phone' => '+79991234567', 'password' => 'correct-horse-battery-staple', 'referrer_id' => $referrer->id];
        $this->actingAs($this->userWith(Permission::ManageUsers));
        $this->postJson(route('users.store'), $payload)->assertUnprocessable()->assertJsonValidationErrors('hired_at');
        $response = $this->postJson(route('users.store'), [...$payload, 'hired_at' => '2026-11-30'])->assertCreated();
        $this->assertDatabaseHas('employee_referrals', ['employee_id' => $response->json('data.id'), 'referrer_id' => $referrer->id, 'months' => 3, 'bonus_amount' => 10000, 'due_on' => '2027-02-28']);
    }

    public function test_exact_three_calendar_month_boundary_notifies_employee_and_hr_once(): void
    {
        $hr = $this->userWith(Permission::ManageReferrals);
        $referrer = User::factory()->create();
        $employee = User::factory()->create(['hired_at' => '2026-08-31']);
        $row = app(RegisterReferral::class)->handle($employee, $referrer->id, $hr);
        $process = app(ProcessReferrals::class);
        $this->travelTo(CarbonImmutable::parse('2026-11-29 12:00:00'));
        $this->assertSame(0, $process->handle());
        $this->assertSame('waiting', $row->fresh()->status);
        $this->travelTo(CarbonImmutable::parse('2026-11-30 10:00:00'));
        $this->assertSame(1, $process->handle());
        $this->assertSame('ready', $row->fresh()->status);
        $this->assertDatabaseHas('achievement_user', ['user_id' => $referrer->id, 'achievement_id' => $row->achievement_id]);
        $this->assertSame(1, Message::where('body', 'like', 'Спасибо, что привели%')->count());
        $this->assertSame(1, Message::where('body', 'like', 'Пора оформить премию%')->count());
        $messages = Message::count();
        $this->assertSame(0, $process->handle());
        $this->assertSame($messages, Message::count());
    }

    public function test_each_friend_gets_a_bonus_but_badge_is_not_duplicated_and_terms_are_frozen(): void
    {
        $referrer = User::factory()->create();
        $rows = [];
        foreach (range(1, 2) as $ignored) {
            $employee = User::factory()->create(['hired_at' => '2026-08-01']);
            $rows[] = app(RegisterReferral::class)->handle($employee, $referrer->id, null);
        }
        ReferralProgram::current()->update(['months' => 12, 'bonus_amount' => 500, 'employee_message' => 'Другой текст']);
        $this->assertSame(2, app(ProcessReferrals::class)->handle());
        $this->assertSame(1, AchievementAward::where('user_id', $referrer->id)->count());
        $this->assertSame(20000.0, (float) EmployeeReferral::where('referrer_id', $referrer->id)->sum('bonus_amount'));
        $this->assertSame(2, Message::where('body', 'like', 'Спасибо, что привели%')->count());
    }

    public function test_early_dismissal_cancels_but_dismissal_after_maturity_does_not_erase_entitlement(): void
    {
        $referrer = User::factory()->create();
        $early = User::factory()->create(['hired_at' => '2026-08-01', 'dismissed_at' => '2026-10-31']);
        $late = User::factory()->create(['hired_at' => '2026-08-01', 'dismissed_at' => '2026-11-02']);
        // Регистрировали, когда оба работали.
        foreach ([$early, $late] as $employee) {
            $dismissal = $employee->dismissed_at;
            $employee->forceFill(['dismissed_at' => null])->save();
            app(RegisterReferral::class)->handle($employee, $referrer->id, null);
            $employee->forceFill(['dismissed_at' => $dismissal])->save();
        }
        $this->assertSame(1, app(ProcessReferrals::class)->handle());
        $this->assertDatabaseHas('employee_referrals', ['employee_id' => $early->id, 'status' => 'cancelled']);
        $this->assertDatabaseHas('employee_referrals', ['employee_id' => $late->id, 'status' => 'ready']);
    }

    public function test_pause_and_employed_referrer_option_and_hire_date_correction(): void
    {
        $referrer = User::factory()->create();
        $employee = User::factory()->create(['hired_at' => '2026-08-01']);
        $row = app(RegisterReferral::class)->handle($employee, $referrer->id, null);
        ReferralProgram::current()->update(['enabled' => false]);
        $this->assertSame(0, app(ProcessReferrals::class)->handle());
        $this->assertSame('waiting', $row->fresh()->status);
        ReferralProgram::current()->update(['enabled' => true]);
        $employee->update(['hired_at' => '2026-11-01']);
        $this->assertSame(0, app(ProcessReferrals::class)->handle());
        $this->assertSame('2027-02-01', $row->fresh()->due_on->toDateString());
        $employee->update(['hired_at' => '2026-08-01']);
        $referrer->forceFill(['dismissed_at' => now()])->save();
        $this->assertSame(0, app(ProcessReferrals::class)->handle());
        $this->assertSame('cancelled', $row->fresh()->status);
        ReferralProgram::current()->update(['require_employed_referrer' => false]);
        $referrer->forceFill(['dismissed_at' => null])->save();
        $second = User::factory()->create(['hired_at' => '2026-08-01']);
        app(RegisterReferral::class)->handle($second, $referrer->id, null);
        $referrer->forceFill(['dismissed_at' => now()])->save();
        $this->assertSame(1, app(ProcessReferrals::class)->handle());
    }

    public function test_selected_and_pending_achievements_cannot_be_hidden_but_can_be_edited(): void
    {
        $admin = $this->administrator();
        $program = ReferralProgram::current();
        $this->actingAs($admin)->deleteJson(route('achievements.destroy', $program->achievement_id))->assertUnprocessable();
        $this->putJson(route('achievements.update', $program->achievement_id), ['title' => 'Нашёл талант'])->assertOk();
        $referrer = User::factory()->create();
        $employee = User::factory()->create(['hired_at' => '2026-11-01']);
        $row = app(RegisterReferral::class)->handle($employee, $referrer->id, $admin);
        $replacement = Achievement::create(['title' => 'Новый значок']);
        $program->update(['achievement_id' => $replacement->id]);
        $this->deleteJson(route('achievements.destroy', $row->achievement_id))->assertUnprocessable();
        $row->update(['status' => 'cancelled']);
        $this->deleteJson(route('achievements.destroy', $row->achievement_id))->assertNoContent();
    }

    public function test_hr_department_can_see_and_mark_payment_but_cannot_change_program(): void
    {
        $department = Department::factory()->create();
        $hr = User::factory()->create();
        $hr->departments()->attach($department, ['role' => DepartmentRole::Member->value]);
        ReferralProgram::current()->update(['hr_department_ids' => [$department->id]]);
        $employee = User::factory()->create(['hired_at' => '2026-08-01']);
        $referrer = User::factory()->create();
        $row = app(RegisterReferral::class)->handle($employee, $referrer->id, null);
        app(ProcessReferrals::class)->handle();
        $this->actingAs($hr)->getJson(route('referrals.index'))->assertOk()->assertJsonPath('data.0.status', 'ready');
        $this->getJson(route('referrals.settings'))->assertForbidden();
        $this->putJson(route('referrals.pay', $row), ['payment_note' => 'Ведомость 12'])->assertOk()->assertJsonPath('data.status', 'paid');
        $paidAt = $row->fresh()->paid_at;
        $this->putJson(route('referrals.pay', $row), ['payment_note' => 'Повтор'])->assertOk();
        $this->assertEquals($paidAt, $row->fresh()->paid_at);
        $this->assertSame('Ведомость 12', $row->fresh()->payment_note);
        $this->assertSame($hr->id, $row->fresh()->paid_by);
    }

    public function test_regular_employee_only_sees_their_own_referrals_and_cannot_pay_or_configure(): void
    {
        $referrer = User::factory()->create();
        $other = User::factory()->create();
        $employee = User::factory()->create(['hired_at' => '2026-11-01']);
        $row = app(RegisterReferral::class)->handle($employee, $referrer->id, null);
        $this->actingAs($other)->getJson(route('referrals.mine'))->assertOk()->assertJsonCount(0, 'data.items');
        $this->getJson(route('referrals.index'))->assertForbidden();
        $this->putJson(route('referrals.pay', $row), [])->assertForbidden();
        $this->putJson(route('referrals.settings.update'), [])->assertForbidden();
        $this->actingAs($referrer)->getJson(route('referrals.mine'))->assertOk()->assertJsonCount(1, 'data.items');
    }

    public function test_settings_validation_and_manual_cancellation_and_self_referral_rejection(): void
    {
        $admin = $this->administrator();
        $this->actingAs($admin)->putJson(route('referrals.settings.update'), [
            ...ReferralProgram::current()->toArray(), 'months' => 0, 'bonus_amount' => -1,
        ])->assertUnprocessable()->assertJsonValidationErrors(['months', 'bonus_amount']);
        $employee = User::factory()->create(['hired_at' => '2026-11-01']);
        $this->postJson(route('referrals.register', $employee), ['referrer_id' => $employee->id])->assertUnprocessable();
        $referrer = User::factory()->create();
        $this->postJson(route('referrals.register', $employee), ['referrer_id' => $referrer->id])->assertOk();
        $this->postJson(route('referrals.register', $employee), ['referrer_id' => $referrer->id])->assertUnprocessable();
        $row = EmployeeReferral::where('employee_id', $employee->id)->firstOrFail();
        $this->putJson(route('referrals.pay', $row), [])->assertUnprocessable();
        $this->postJson(route('referrals.cancel', $row), ['reason' => 'Ошибочно зарегистрирована'])->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->travelTo(CarbonImmutable::parse('2027-03-01'));
        $this->assertSame(0, app(ProcessReferrals::class)->handle());
    }

    public function test_settings_can_be_saved_with_empty_hr_lists_and_custom_terms(): void
    {
        $this->actingAs($this->userWith(Permission::ConfigureReferrals))
            ->putJson(route('referrals.settings.update'), [
                ...ReferralProgram::current()->toArray(), 'months' => 4, 'bonus_amount' => '12500.50',
                'hr_user_ids' => [], 'hr_department_ids' => [],
                'employee_message' => 'Спасибо за {employee}! Вам начислено {bonus} ₽.',
            ])->assertOk()->assertJsonPath('data.months', 4)->assertJsonPath('data.bonus_amount', '12500.50');
    }

    public function test_hr_identifiers_are_normalized_and_explicit_recipients_receive_notifications(): void
    {
        $hr = User::factory()->create();
        $admin = $this->administrator();
        $this->actingAs($admin)->putJson(route('referrals.settings.update'), [
            ...ReferralProgram::current()->toArray(), 'hr_user_ids' => [(string) $hr->id],
        ])->assertOk()->assertJsonPath('data.hr_user_ids.0', $hr->id);
        $employee = User::factory()->create(['hired_at' => '2026-08-01']);
        $referrer = User::factory()->create();
        app(RegisterReferral::class)->handle($employee, $referrer->id, $admin);
        $this->assertSame(1, app(ProcessReferrals::class)->handle());
        $this->actingAs($hr)->getJson(route('referrals.index'))->assertOk();
        $this->assertTrue(Message::where('body', 'like', 'Пора оформить премию%')
            ->whereHas('conversation', fn ($query) => $query->where('created_by_id', $hr->id))->exists());
        $this->assertFalse(Message::where('body', 'like', 'Пора оформить премию%')
            ->whereHas('conversation', fn ($query) => $query->where('created_by_id', $admin->id))->exists());
    }
}
