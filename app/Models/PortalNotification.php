<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PortalNotification extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'store_id',
        'order_id',
        'audience',
        'type',
        'title',
        'body',
        'is_read',
        'read_at',
    ];

    protected $casts = [
        'is_read' => 'boolean',
        'read_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * Crée une notification persistante pour l'audience ciblée
     */
    public static function notify(
        string $audience,
        string $type,
        string $title,
        string $body,
        ?int $userId = null,
        ?int $storeId = null,
        ?int $orderId = null
    ): self {
        return static::create([
            'audience' => $audience,
            'type'     => $type,
            'title'    => $title,
            'body'     => $body,
            'user_id'  => $userId,
            'store_id' => $storeId,
            'order_id' => $orderId,
            'is_read'  => false,
        ]);
    }
}
