<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Models\EmployeeSuggestion;
use App\Models\User;

final class EmployeeSuggestionPolicy
{
    public function view(User $user, EmployeeSuggestion $suggestion): bool
    {
        return $suggestion->author_id === $user->id || $user->can(Permission::ReviewSuggestions->value);
    }
}
