<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Actions\Referrals\RegisterReferral;
use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Referrals\SaveReferralProgramRequest;
use App\Models\Achievement;
use App\Models\Department;
use App\Models\EmployeeReferral;
use App\Models\ReferralProgram;
use App\Models\User;
use App\Support\Referrals\ReferralAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class ReferralController extends Controller
{
    public function options(Request $request): array
    {
        abort_unless($request->user()->can(Permission::ManageUsers->value) || $request->user()->can(Permission::ConfigureReferrals->value), 403);
        $program = ReferralProgram::current();

        return ['data' => ['enabled' => $program->enabled, 'title' => $program->title,
            'months' => $program->months, 'bonus_amount' => $program->bonus_amount,
            'people' => User::whereNull('dismissed_at')->orderByRaw('last_name COLLATE "und-x-icu"')->get()->map(fn ($user) => ['id' => $user->id, 'name' => $user->name]),
            'departments' => Department::orderBy('name')->get(['id', 'name']),
        ]];
    }

    public function settings(Request $request): array
    {
        abort_unless($request->user()->can(Permission::ConfigureReferrals->value), 403);

        return ['data' => ReferralProgram::current()];
    }

    public function saveSettings(SaveReferralProgramRequest $request): array
    {
        abort_unless($request->user()->can(Permission::ConfigureReferrals->value), 403);

        return DB::transaction(function () use ($request): array {
            $program = ReferralProgram::lockForUpdate()->findOrFail(1);
            Achievement::query()->whereKey($request->validated('achievement_id'))->lockForUpdate()->firstOrFail();
            $attributes = $request->validated();
            $attributes['hr_user_ids'] = array_map(intval(...), $attributes['hr_user_ids']);
            $attributes['hr_department_ids'] = array_map(intval(...), $attributes['hr_department_ids']);
            $program->update($attributes);

            return ['data' => $program];
        });
    }

    public function mine(Request $request): array
    {
        $program = ReferralProgram::current();

        return ['data' => [
            'program' => $program->only(['enabled', 'title', 'months', 'bonus_amount']),
            'items' => EmployeeReferral::where('referrer_id', $request->user()->id)->with('employee', 'referrer', 'achievement', 'payer')->latest('id')->get()->map($this->row(...)),
        ]];
    }

    public function forEmployee(Request $request, User $user): array
    {
        abort_unless($request->user()->can(Permission::ManageUsers->value) || ReferralAccess::manages($request->user()), 403);
        $row = EmployeeReferral::where('employee_id', $user->id)->with('employee', 'referrer', 'achievement', 'payer')->first();

        return ['data' => $row ? $this->row($row) : null];
    }

    public function register(Request $request, User $user, RegisterReferral $register): array
    {
        abort_unless($request->user()->can(Permission::ManageUsers->value), 403);
        $input = $request->validate(['referrer_id' => ['required', 'integer', 'exists:users,id']]);
        $row = $register->handle($user, (int) $input['referrer_id'], $request->user());

        return ['data' => $this->row($row->load('employee', 'referrer', 'achievement', 'payer'))];
    }

    public function index(Request $request): array
    {
        abort_unless(ReferralAccess::manages($request->user()), 403);
        $input = $request->validate([
            'status' => ['nullable', Rule::in(['waiting', 'ready', 'paid', 'cancelled'])],
            'search' => ['nullable', 'string', 'max:200'], 'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $query = EmployeeReferral::query()->with('employee', 'referrer', 'achievement', 'payer')
            ->when($input['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($input['search'] ?? null, fn ($q, $search) => $q->where(fn ($q) => $q
                ->whereHas('employee', fn ($q) => $q->matching($search))
                ->orWhereHas('referrer', fn ($q) => $q->matching($search))));
        $summary = ['waiting' => (clone $query)->where('status', 'waiting')->count(),
            'ready' => (clone $query)->where('status', 'ready')->count(),
            'ready_amount' => (string) (clone $query)->where('status', 'ready')->sum('bonus_amount')];
        $page = $query->orderByRaw("CASE status WHEN 'ready' THEN 0 WHEN 'waiting' THEN 1 ELSE 2 END")
            ->orderBy('due_on')->orderBy('id')->paginate(25);

        return ['data' => $page->getCollection()->map($this->row(...)), 'summary' => $summary,
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()]];
    }

    public function pay(Request $request, EmployeeReferral $referral): array
    {
        abort_unless(ReferralAccess::manages($request->user()), 403);
        $input = $request->validate(['payment_note' => ['nullable', 'string', 'max:1000']]);

        return DB::transaction(function () use ($request, $referral, $input): array {
            $row = EmployeeReferral::lockForUpdate()->findOrFail($referral->id);
            if ($row->status === 'paid') {
                return ['data' => $this->row($row->load('employee', 'referrer', 'achievement', 'payer'))];
            }
            if ($row->status !== 'ready') {
                throw ValidationException::withMessages(['status' => 'Эта премия ещё не готова к выплате.']);
            }
            $row->update(['status' => 'paid', 'paid_at' => now(), 'paid_by' => $request->user()->id, 'payment_note' => $input['payment_note'] ?? null]);

            return ['data' => $this->row($row->load('employee', 'referrer', 'achievement', 'payer'))];
        });
    }

    public function cancel(Request $request, EmployeeReferral $referral): array
    {
        abort_unless(ReferralAccess::manages($request->user()), 403);
        $input = $request->validate(['reason' => ['required', 'string', 'max:1000']]);

        return DB::transaction(function () use ($referral, $input): array {
            $row = EmployeeReferral::lockForUpdate()->findOrFail($referral->id);
            if ($row->status !== 'waiting') {
                throw ValidationException::withMessages(['status' => 'Отменить можно только ожидающую рекомендацию.']);
            }
            $row->update(['status' => 'cancelled', 'cancellation_reason' => $input['reason']]);

            return ['data' => $this->row($row->load('employee', 'referrer', 'achievement', 'payer'))];
        });
    }

    private function row(EmployeeReferral $row): array
    {
        return [
            ...$row->only(['id', 'employee_id', 'referrer_id', 'months', 'bonus_amount', 'status', 'payment_note', 'cancellation_reason']),
            'employee' => $row->employee ? ['id' => $row->employee->id, 'name' => $row->employee->name] : null,
            'referrer' => $row->referrer ? ['id' => $row->referrer->id, 'name' => $row->referrer->name] : null,
            'hired_on' => $row->employee?->hired_at?->toDateString(),
            'due_on' => $row->status === 'waiting' && $row->employee?->hired_at
                ? $row->employee->hired_at->copy()->addMonthsNoOverflow($row->months)->toDateString() : $row->due_on?->toDateString(),
            'qualified_at' => $row->qualified_at?->toIso8601String(), 'paid_at' => $row->paid_at?->toIso8601String(),
            'paid_by' => $row->payer?->name,
            'achievement' => $row->achievement ? ['id' => $row->achievement->id, 'title' => $row->achievement->title] : null,
        ];
    }
}
