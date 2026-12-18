<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Order extends Model
{
    use HasFactory;

    protected $fillable = [
        'ref', 'user_id', 'store_id', 'courier_id', 'zone_id',
        'status', 'fulfillment_type', 'scheduled_for', 'delivery_status',
        'accepted_at', 'ready_at',
        'courier_assigned_at', 'courier_accepted_at', 'arrived_at_store_at',
        'picked_up_at', 'departed_to_customer_at', 'arrived_at_customer_at',
        'delivered_at', 'cancelled_at', 'cancelled_by',
        'payment_method', 'payment_status',
        'subtotal_millimes', 'delivery_fee_millimes', 'promo_code_id', 'promo_code', 'discount_millimes', 'total_millimes',
        'delivery_landmark', 'delivery_city', 'delivery_building',
        'delivery_floor', 'delivery_door', 'delivery_phone',
        'delivery_lat', 'delivery_lng', 'distance_km', 'delivery_code',
        'customer_note', 'rejection_reason', 'cancellation_reason', 'idempotency_key',
    ];

    protected $casts = [
        'subtotal_millimes'       => 'integer',
        'delivery_fee_millimes'   => 'integer',
        'discount_millimes'       => 'integer',
        'total_millimes'          => 'integer',
        'delivery_lat'            => 'float',
        'delivery_lng'            => 'float',
        'distance_km'             => 'float',
        'scheduled_for'           => 'datetime',
        'accepted_at'             => 'datetime',
        'ready_at'                => 'datetime',
        'courier_assigned_at'     => 'datetime',
        'courier_accepted_at'     => 'datetime',
        'arrived_at_store_at'     => 'datetime',
        'picked_up_at'            => 'datetime',
        'departed_to_customer_at' => 'datetime',
        'arrived_at_customer_at'  => 'datetime',
        'delivered_at'            => 'datetime',
        'cancelled_at'            => 'datetime',
    ];

    // ── Labels statuts commande ───────────────────────────────────────────
    public const STATUS_LABELS = [
        'PLACED'    => ['Reçue',               'o'],
        'ACCEPTED'  => ['En préparation',       'x'],
        'READY'     => ['Prête',                'g'],
        'PICKED_UP' => ['En livraison',         'g'],
        'DELIVERED' => ['Terminée',             'g'],
        'CANCELLED' => ['Annulée',              'r'],
        'REJECTED'  => ['Refusée',              'r'],
        'FAILED'    => ['Échec',                'r'],
    ];

    // ── Labels statuts livraison ──────────────────────────────────────────
    public const DELIVERY_STATUS_LABELS = [
        'PENDING_COURIER'      => ['En attente du livreur',       'o'],
        'ASSIGNED'             => ['Affectée',                    'x'],
        'ARRIVED_AT_STORE'     => ['Arrivé au restaurant',        'x'],
        'PICKED_UP'            => ['Récupérée',                   'g'],
        'EN_ROUTE_TO_CUSTOMER' => ['En route vers le client',     'g'],
        'ARRIVED_AT_CUSTOMER'  => ['Arrivé à destination',        'g'],
        'DELIVERED'            => ['Livrée',                      'g'],
    ];

    public function statusLabel(): string
    {
        return isset(self::STATUS_LABELS[$this->status]) ? __(self::STATUS_LABELS[$this->status][0]) : $this->status;
    }

    public function statusBadgeType(): string
    {
        return self::STATUS_LABELS[$this->status][1] ?? 'o';
    }

    public function deliveryStatusLabel(): ?string
    {
        if (!$this->delivery_status) {
            return null;
        }
        return isset(self::DELIVERY_STATUS_LABELS[$this->delivery_status]) ? __(self::DELIVERY_STATUS_LABELS[$this->delivery_status][0]) : $this->delivery_status;
    }

    public function deliveryStatusBadgeType(): string
    {
        if (!$this->delivery_status) {
            return 'o';
        }
        return self::DELIVERY_STATUS_LABELS[$this->delivery_status][1] ?? 'o';
    }

    public function canCustomerCancel(): bool
    {
        return in_array($this->status, ['PLACED', 'ACCEPTED', 'READY'], true)
            && !in_array($this->delivery_status, ['PICKED_UP', 'EN_ROUTE_TO_CUSTOMER', 'ARRIVED_AT_CUSTOMER', 'DELIVERED'], true);
    }

    // ── Relations ─────────────────────────────────────────────────────────
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function courier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'courier_id');
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function incidents(): HasMany
    {
        return $this->hasMany(OrderIncident::class);
    }

    public function histories(): HasMany
    {
        return $this->hasMany(OrderHistory::class)->orderBy('created_at')->orderBy('id');
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(PortalNotification::class);
    }

    public function review(): HasOne
    {
        return $this->hasOne(Review::class);
    }

    public function complaints(): HasMany
    {
        return $this->hasMany(CustomerComplaint::class)->latest();
    }

    public function promoCode(): BelongsTo
    {
        return $this->belongsTo(PromoCode::class);
    }

    public function fulfillmentLabel(): string
    {
        return match ($this->fulfillment_type) {
            'scheduled' => __('Programmée') . ' (' . ($this->scheduled_for?->format('d/m H:i') ?? '') . ')',
            'takeaway'  => __('À emporter (Click & Collect)'),
            default     => __('Livraison immédiate'),
        };
    }

    /**
     * Enregistre une entrée d'historique et de traçabilité sur la commande
     */
    public function recordHistory(
        string $action,
        string $description,
        ?User $actor = null,
        ?string $fromStatus = null,
        ?string $toStatus = null,
        ?int $courierId = null,
        array $metadata = []
    ): OrderHistory {
        return $this->histories()->create([
            'actor_id'    => $actor?->id,
            'actor_role'  => $actor?->role ?? 'system',
            'action'      => $action,
            'from_status' => $fromStatus,
            'to_status'   => $toStatus,
            'courier_id'  => $courierId,
            'description' => $description,
            'metadata'    => $metadata ?: null,
        ]);
    }

    // ── Générateur de référence unique ────────────────────────────────────
    public static function generateRef(): string
    {
        $date = now()->format('Ymd');
        $last = static::whereDate('created_at', today())->count() + 1;
        return 'FD-' . $date . '-' . str_pad($last, 4, '0', STR_PAD_LEFT);
    }
}
