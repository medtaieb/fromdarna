<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PromoCode extends Model
{
    use HasFactory;

    protected $fillable = [
        'code',
        'store_id',
        'type',
        'value',
        'min_order_millimes',
        'max_uses',
        'used_count',
        'first_order_only',
        'starts_at',
        'ends_at',
        'is_active',
        'created_by',
    ];

    protected $casts = [
        'value'              => 'integer',
        'min_order_millimes' => 'integer',
        'max_uses'           => 'integer',
        'used_count'         => 'integer',
        'first_order_only'   => 'boolean',
        'is_active'          => 'boolean',
        'starts_at'          => 'datetime',
        'ends_at'            => 'datetime',
    ];

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Valide un code promo pour un panier donné et retourne [valid(bool), error(?string), discountMillimes(int)]
     */
    public function evaluateForOrder(int $storeId, int $subtotalMillimes, int $deliveryFeeMillimes, ?User $user = null): array
    {
        if (!$this->is_active) {
            return [false, __('Ce code promo n\'est plus actif.'), 0];
        }

        if ($this->starts_at && now()->isBefore($this->starts_at)) {
            return [false, __('Ce code promo n\'est pas encore valable.'), 0];
        }

        if ($this->ends_at && now()->isAfter($this->ends_at)) {
            return [false, __('Ce code promo a expiré.'), 0];
        }

        if ($this->store_id !== null && (int) $this->store_id !== (int) $storeId) {
            return [false, __('Ce code promo n\'est pas valable pour ce restaurant.'), 0];
        }

        if ($this->max_uses !== null && $this->used_count >= $this->max_uses) {
            return [false, __('Ce code promo a atteint sa limite d\'utilisations.'), 0];
        }

        if ($subtotalMillimes < $this->min_order_millimes) {
            return [false, __('Montant minimum requis : :amount.', ['amount' => \App\Support\Money::tnd($this->min_order_millimes)]), 0];
        }

        if ($this->first_order_only) {
            if (!$user) {
                return [false, __('Connectez-vous pour utiliser ce code réservé aux nouveaux clients.'), 0];
            }
            $hasPrior = Order::where('user_id', $user->id)
                ->whereNotIn('status', ['CANCELLED', 'REJECTED'])
                ->exists();
            if ($hasPrior) {
                return [false, __('Ce code promo est réservé à votre première commande.'), 0];
            }
        }

        $discount = match ($this->type) {
            'percent'       => (int) round($subtotalMillimes * ($this->value / 100)),
            'fixed'         => min($subtotalMillimes, (int) $this->value),
            'free_delivery' => $deliveryFeeMillimes,
            default         => 0,
        };

        return [true, null, max(0, $discount)];
    }

    public function summaryLabel(): string
    {
        return match ($this->type) {
            'percent'       => "-{$this->value} %",
            'fixed'         => '-' . \App\Support\Money::tnd($this->value),
            'free_delivery' => __('Livraison gratuite'),
            default         => $this->code,
        };
    }
}
