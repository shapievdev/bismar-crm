<?php

declare(strict_types=1);

namespace App\Actions\Referrals;

use App\Models\EmployeeReferral;
use App\Models\ReferralProgram;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class RegisterReferral
{
    public function handle(User $employee, int $referrerId, ?User $actor): EmployeeReferral
    {
        return DB::transaction(function () use ($employee, $referrerId, $actor): EmployeeReferral {
            $program = ReferralProgram::query()->lockForUpdate()->findOrFail(1);
            $referrer = User::whereNull('dismissed_at')->find($referrerId);
            if ($referrer === null || $employee->id === $referrerId) {
                throw ValidationException::withMessages(['referrer_id' => 'Выберите другого работающего сотрудника.']);
            }
            if (! $program->enabled) {
                throw ValidationException::withMessages(['referrer_id' => 'Программа рекомендаций приостановлена.']);
            }
            if ($employee->hired_at === null || $employee->isDismissed()) {
                throw ValidationException::withMessages(['hired_at' => 'Для участия нужна дата приёма работающего сотрудника.']);
            }
            if (EmployeeReferral::where('employee_id', $employee->id)->exists()) {
                throw ValidationException::withMessages(['referrer_id' => 'Рекомендация для этого сотрудника уже зарегистрирована.']);
            }

            return EmployeeReferral::create([
                'employee_id' => $employee->id, 'referrer_id' => $referrerId,
                'achievement_id' => $program->achievement_id, 'months' => $program->months,
                'bonus_amount' => $program->bonus_amount,
                'require_employed_referrer' => $program->require_employed_referrer,
                'employee_message' => $program->employee_message, 'hr_message' => $program->hr_message,
                'due_on' => CarbonImmutable::parse($employee->hired_at)->addMonthsNoOverflow($program->months)->toDateString(),
                'created_by' => $actor?->id,
            ]);
        });
    }
}
