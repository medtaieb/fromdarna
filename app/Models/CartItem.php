<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CartItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'session_id',
        'user_id',
        'product_id',
        'quantity',
        'options_json',
        'note',
    ];

    protected $casts = [
        'quantity'     => 'integer',
        'options_json' => 'array',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function optionsSumMillimes(): int
    {
        $opts = is_array($this->options_json) ? $this->options_json : [];
        $sum = 0;
        foreach ($opts as $opt) {
            $sum += (int) ($opt['price_millimes'] ?? 0);
        }
        return $sum;
    }

    public function getUnitPriceWithOptionsAttribute(): int
    {
        if (!$this->product) {
            return 0;
        }
        return $this->product->effectivePriceMillimes() + $this->optionsSumMillimes();
    }

    /** Montant total de la ligne en millimes (prix effectif + suppléments) */
    public function getLineTotalAttribute(): int
    {
        return $this->unit_price_with_options * $this->quantity;
    }
}
