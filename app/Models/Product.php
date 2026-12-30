<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'featured' => 'boolean', 'variable' => 'boolean'];
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function skus()
    {
        return $this->hasMany(Sku::class);
    }

    public function offers()
    {
        return $this->skus()->where('active', true);
    }

    public function images()
    {
        return $this->hasMany(ProductImage::class)->orderBy('position')->orderBy('id');
    }

    public function cover()
    {
        return $this->hasOne(ProductImage::class)->ofMany(['position' => 'min', 'id' => 'min']);
    }

    public function scopeVisible($q)
    {
        return $q->where('active', true)->whereHas('category', fn ($c) => $c->visible())->whereHas('offers');
    }

    public function imageUrl()
    {
        return $this->cover ? route('image', [$this->cover->id, $this->cover->updated_at->timestamp]) : asset('fashion/tee.webp');
    }
}
