<?php

declare(strict_types=1);

namespace App\Actions\Referrals;

use App\Actions\Achievements\AwardAchievement;
use App\Models\EmployeeReferral;
use App\Models\ReferralProgram;
use App\Models\User;
use App\Support\Chat\Notifications;
use App\Support\Referrals\ReferralAccess;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final readonly class ProcessReferrals
{
    public function __construct(private AwardAchievement $award, private Notifications $notifications) {}

    public function handle(): int
    {
        if (! ReferralProgram::current()->enabled) {
            return 0;
        }
        $count = 0;
        EmployeeReferral::where('status', 'waiting')->orderBy('id')->chunkById(100, function ($rows) use (&$count): void {
            foreach ($rows as $row) {
                if ($this->process($row->id)) {
                    $count++;
                }
            }
        });

        return $count;
    }

    private function process(int $id): bool
    {
        return DB::transaction(function () use ($id): bool {
            $program = ReferralProgram::lockForUpdate()->findOrFail(1);
            if (! $program->enabled) {
                return false;
            }
            $referral = EmployeeReferral::lockForUpdate()->findOrFail($id);
            if ($referral->status !== 'waiting') {
                return false;
            }
            // Блокировки не дают кадровой правке вклиниться в проверку стажа.
            $people = User::whereIn('id', [$referral->employee_id, $referral->referrer_id])->orderBy('id')->lockForUpdate()->get();
            $employee = $people->find($referral->employee_id);
            $referrer = $people->find($referral->referrer_id);
            if (! $employee || ! $referrer) {
                return $this->cancel($referral, 'Запись сотрудника удалена.');
            }
            if ($employee->hired_at === null) {
                return false;
            }
            $due = CarbonImmutable::parse($employee->hired_at->toDateString(), config('onboarding.timezone'))->addMonthsNoOverflow($referral->months)->startOfDay();
            $referral->update(['due_on' => $due->toDateString()]);
            if ($employee->dismissed_at !== null && $employee->dismissed_at->startOfDay()->lt($due)) {
                return $this->cancel($referral, 'Приглашённый сотрудник уволился до окончания срока.');
            }
            if ($due->isFuture()) {
                return false;
            }
            if ($referral->require_employed_referrer && $referrer->isDismissed()) {
                return $this->cancel($referral, 'Пригласивший сотрудник больше не работает.');
            }

            $this->award->handle($referrer, $referral->achievement_id, 'Привёл в команду: '.$employee->name, $referral, $due);
            $referral->update(['status' => 'ready', 'qualified_at' => $due]);
            $text = fn (string $template): string => strtr($template, [
                '{employee}' => $employee->name, '{referrer}' => $referrer->name,
                '{months}' => (string) $referral->months,
                '{bonus}' => number_format((float) $referral->bonus_amount, 2, ',', ' '),
                '{date}' => $due->format('d.m.Y'),
            ]);
            // Сообщения и статус записываются вместе: повтор команды не выдаёт
            // вторую премию и не рассылает те же сообщения ещё раз.
            $this->notifications->send($referrer, $text($referral->employee_message));
            foreach (ReferralAccess::recipients($program) as $hr) {
                $this->notifications->send($hr, $text($referral->hr_message));
            }

            return true;
        });
    }

    private function cancel(EmployeeReferral $referral, string $reason): bool
    {
        $referral->update(['status' => 'cancelled', 'cancellation_reason' => $reason]);

        return false;
    }
}
