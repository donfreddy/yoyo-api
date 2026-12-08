<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PromoCodeUsage extends Model
{
    protected $fillable = ['promo_code_id', 'user_id', 'ride_id', 'discount_amount'];

    /** discount_amount reads with 2 decimals. */
    protected function casts(): array
    {
        return ['discount_amount' => 'decimal:2'];
    }

    /** The promo code that was redeemed. */
    public function promoCode(): BelongsTo
    {
        return $this->belongsTo(PromoCode::class);
    }

    /** The rider who used the code. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The completed ride the discount was applied to. */
    public function ride(): BelongsTo
    {
        return $this->belongsTo(Ride::class);
    }
}
