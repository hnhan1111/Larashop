<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Sku extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['options' => 'array', 'active' => 'boolean'];
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public static function key(array $options): string
    {
        ksort($options);

        return hash('sha256', json_encode($options, JSON_UNESCAPED_UNICODE));
    }
}
