<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Gateway-tokenised card. Only brand/last4/expiry are stored – never the PAN. */
class SavedCard extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'user_id', 'gateway', 'gateway_customer_id', 'gateway_payment_method_id',
        'brand', 'last4', 'exp_month', 'exp_year', 'is_default',
    ];

    protected $hidden = ['gateway_customer_id', 'gateway_payment_method_id'];

    /** is_default reads as a boolean; the default card is the one charged when a card ride ends. */
    protected function casts(): array
    {
        return ['is_default' => 'boolean'];
    }

    /** The rider who saved the card. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
