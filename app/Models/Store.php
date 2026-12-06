<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Store extends Model
{
    use HasFactory;

    protected $fillable = [
        'zone_id',
        'user_id',
        'name',
        'slug',
        'kind',
        'emoji',
        'c1',
        'c2',
        'address',
        'latitude',
        'longitude',
        'avg_prep_minutes',
        'min_order_millimes',
        'commission_bps',
        'is_open',
        'opening_time',
        'closing_time',
        'rating_avg',
        'reviews_count',
        'allows_takeaway',
        'allows_scheduled',
        'phone',
    ];

    protected $casts = [
        'is_open'            => 'boolean',
        'allows_takeaway'    => 'boolean',
        'allows_scheduled'   => 'boolean',
        'avg_prep_minutes'   => 'integer',
        'min_order_millimes' => 'integer',
        'commission_bps'     => 'integer',
        'reviews_count'      => 'integer',
        'rating_avg'         => 'float',
        'latitude'           => 'float',
        'longitude'          => 'float',
    ];

    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function categories(): HasMany
    {
        return $this->hasMany(Category::class)->orderBy('sort_order');
    }

    public function products(): HasManyThrough
    {
        return $this->hasManyThrough(Product::class, Category::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class)->latest();
    }

    public function promoCodes(): HasMany
    {
        return $this->hasMany(PromoCode::class);
    }

    public function isOpenAtTime(\Carbon\CarbonInterface $when): bool
    {
        $open = $this->opening_time ?: '09:00';
        $close = $this->closing_time ?: '23:30';
        $t = $when->format('H:i');

        if ($open <= $close) {
            return $t >= $open && $t <= $close;
        }
        return $t >= $open || $t <= $close;
    }

    public function distanceKmFrom(?float $lat, ?float $lng): ?float
    {
        if ($lat === null || $lng === null || !$this->latitude || !$this->longitude) {
            return null;
        }
        $earth = 6371.0;
        $dLat = deg2rad($lat - $this->latitude);
        $dLng = deg2rad($lng - $this->longitude);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($this->latitude)) * cos(deg2rad($lat)) * sin($dLng / 2) ** 2;
        return round($earth * 2 * asin(min(1.0, sqrt($a))), 2);
    }

    // Accessors de compatibilité avec les composants existants (store-card, etc.)
    public function getOpenAttribute(): bool
    {
        return $this->is_open;
    }

    public function getEtaAttribute(): int
    {
        return $this->avg_prep_minutes + 15;
    }

    public function getMinAttribute(): int
    {
        return $this->min_order_millimes;
    }
}
