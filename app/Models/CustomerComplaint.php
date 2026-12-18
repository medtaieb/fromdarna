<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerComplaint extends Model
{
    use HasFactory;

    protected $fillable = [
        'order_id',
        'user_id',
        'type',
        'description',
        'photo_path',
        'status',
        'admin_response',
        'refund_millimes',
        'resolved_by',
        'resolved_at',
    ];

    protected $casts = [
        'refund_millimes' => 'integer',
        'resolved_at'     => 'datetime',
    ];

    public const TYPES = [
        'not_delivered' => 'Commande non reçue',
        'delayed'       => 'Retard important',
        'missing_item'  => 'Produit manquant',
        'wrong_item'    => 'Produit différent de la commande',
        'payment_issue' => 'Problème de paiement',
        'courier_issue' => 'Problème avec le livreur',
        'other'         => 'Autre réclamation',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function typeLabel(): string
    {
        return isset(self::TYPES[$this->type]) ? __(self::TYPES[$this->type]) : $this->type;
    }
}
