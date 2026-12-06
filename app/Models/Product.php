<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    use HasFactory;

    protected $fillable = [
        'category_id',
        'name',
        'description',
        'price_millimes',
        'promo_price_millimes',
        'promo_starts_at',
        'promo_ends_at',
        'is_available',
        'image',
        'sort_order',
    ];

    protected $casts = [
        'price_millimes'       => 'integer',
        'promo_price_millimes' => 'integer',
        'promo_starts_at'      => 'datetime',
        'promo_ends_at'        => 'datetime',
        'is_available'         => 'boolean',
        'sort_order'           => 'integer',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function options(): HasMany
    {
        return $this->hasMany(ProductOption::class)->orderBy('sort_order');
    }

    public function hasActivePromo(): bool
    {
        if (!$this->promo_price_millimes || $this->promo_price_millimes >= $this->price_millimes) {
            return false;
        }
        $now = now();
        if ($this->promo_starts_at && $now->isBefore($this->promo_starts_at)) {
            return false;
        }
        if ($this->promo_ends_at && $now->isAfter($this->promo_ends_at)) {
            return false;
        }
        return true;
    }

    public function effectivePriceMillimes(): int
    {
        return $this->hasActivePromo() ? (int) $this->promo_price_millimes : (int) $this->price_millimes;
    }

    public function store(): BelongsTo
    {
        return $this->category->store();
    }

    // Accessors de compatibilité
    public function getPriceAttribute(): int
    {
        return $this->price_millimes;
    }

    public function getDescAttribute(): ?string
    {
        return $this->description;
    }

    public function getOkAttribute(): bool
    {
        return $this->is_available;
    }
}
