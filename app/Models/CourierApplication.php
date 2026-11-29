<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CourierApplication extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'zone_id',
        'name',
        'phone',
        'email',
        'vehicle_type',
        'cin_number',
        'notes',
        'status',
        'rejection_reason',
        'reviewed_by',
        'reviewed_at',
    ];

    protected $casts = [
        'reviewed_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function isApproved(): bool
    {
        return $this->status === 'approved';
    }

    public function isRejected(): bool
    {
        return $this->status === 'rejected';
    }

    public function vehicleLabel(): string
    {
        return match ($this->vehicle_type) {
            'scooter' => 'Scooter 🛵',
            'moto'    => 'Moto 🏍️',
            'voiture' => 'Voiture 🚗',
            'velo'    => 'Vélo 🚲',
            default   => $this->vehicle_type ?? 'Non spécifié',
        };
    }
}
