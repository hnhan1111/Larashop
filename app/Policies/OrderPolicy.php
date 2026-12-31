<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\User;

class OrderPolicy
{
    public function view(User $user, Order $order): bool
    {
        return $user->active && ($user->id === $order->user_id || in_array($user->role, ['admin', 'owner'], true));
    }

    public function update(User $user, Order $order): bool
    {
        return $user->active && in_array($user->role, ['admin', 'owner'], true);
    }

    public function pay(User $user, Order $order): bool
    {
        return $user->active && $user->id === $order->user_id;
    }
}
