<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\User;

class OrderPolicy
{
    public function view(User $user, Order $order): bool
    {
        return $user->active && ($user->id === $order->user_id || $user->role==='owner');
    }

    public function update(User $user, Order $order): bool
    {
        return $user->active && $user->role==='owner';
    }

    public function pay(User $user, Order $order): bool
    {
        return $user->active && $user->id === $order->user_id;
    }
}
