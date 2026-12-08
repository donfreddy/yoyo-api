<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Enums\PaymentPurpose;
use App\Enums\PaymentStatus;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    use HasUuid;

    protected $fillable = [
        'user_id', 'ride_id', 'purpose', 'method', 'gateway', 'amount', 'refunded_amount', 'currency',
        'status', 'gateway_transaction_id', 'gateway_response', 'failure_reason', 'paid_at', 'refunded_at',
    ];

    protected $hidden = ['gateway_response'];

    /** purpose, method and status read as enums, amounts with 2 decimals, gateway_response (hidden from JSON) as an array. */
    protected function casts(): array
    {
        return [
            'purpose' => PaymentPurpose::class,
            'method' => PaymentMethod::class,
            'status' => PaymentStatus::class,
            'amount' => 'decimal:2',
            'refunded_amount' => 'decimal:2',
            'gateway_response' => 'array',
            'paid_at' => 'datetime',
            'refunded_at' => 'datetime',
        ];
    }

    /** The user who paid: the rider for a fare or tip, or a rider or driver topping up their wallet. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The ride a fare or tip payment is for; null for wallet top-ups. */
    public function ride(): BelongsTo
    {
        return $this->belongsTo(Ride::class);
    }

    /** Amount still refundable (supports partial refunds). */
    public function refundableAmount(): float
    {
        return max(0, (float) $this->amount - (float) $this->refunded_amount);
    }
}
