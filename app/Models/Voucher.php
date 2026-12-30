<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Voucher extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'active' => 'boolean', 'public' => 'boolean'];
    }

    public function scopeCurrent($q)
    {
        return $q->where('active', true)->where('starts_at', '<=', now())->where('ends_at', '>', now())->where(fn ($b) => $b->whereNull('limit')->orWhereColumn('used', '<', 'limit'));
    }

    public function savings(int $subtotal): int
    {
        return min($subtotal, $this->type === 'percent' ? intdiv($subtotal * $this->value, 100) : $this->value);
    }
}
