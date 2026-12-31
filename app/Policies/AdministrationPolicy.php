<?php

namespace App\Policies;

use App\Models\User;
use App\Services\AdminCatalog;

class AdministrationPolicy
{
    // Technical administrator only: configuration, account roles, system checks.
    public function manage(User $user): bool
    {
        return $user->active && $user->role === 'admin';
    }

    // Shop owner and technical admin may operate the business.
    public function operate(User $user): bool
    {
        return $user->active && in_array($user->role, ['admin', 'owner'], true);
    }

    public function section(User $user, string $section): bool
    {
        return isset(AdminCatalog::SECTIONS[$section]) && $this->operate($user)
            && ($section !== 'users' || $this->manage($user));
    }
}
