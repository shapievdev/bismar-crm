<?php

declare(strict_types=1);

namespace App\Support\Referrals;

use App\Enums\Permission;
use App\Models\ReferralProgram;
use App\Models\User;

final class ReferralAccess
{
    public static function manages(User $user, ?ReferralProgram $program = null): bool
    {
        if ($user->isDismissed()) {
            return false;
        }
        if ($user->can(Permission::ConfigureReferrals->value) || $user->can(Permission::ManageReferrals->value) || $user->can(Permission::ManageUsers->value)) {
            return true;
        }
        $program ??= ReferralProgram::current();

        return in_array((int) $user->id, $program->hr_user_ids, true)
            || ($program->hr_department_ids !== [] && $user->departments()->whereIn('departments.id', $program->hr_department_ids)->exists());
    }

    public static function recipients(ReferralProgram $program): iterable
    {
        // Назначенный HR получает и уведомления, и доступ к журналу выплат.
        $explicit = $program->hr_user_ids !== [] || $program->hr_department_ids !== [];

        return User::whereNull('dismissed_at')->with('roles', 'permissions', 'departments')->get()
            ->filter(fn (User $user) => $explicit
                ? in_array((int) $user->id, $program->hr_user_ids, true)
                    || $user->departments->whereIn('id', $program->hr_department_ids)->isNotEmpty()
                : $user->can(Permission::ManageReferrals->value) || $user->can(Permission::ManageUsers->value));
    }
}
