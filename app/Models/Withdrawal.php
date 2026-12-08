<?php

namespace App\Models;

use App\Enums\WithdrawalStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Withdrawal extends Model
{
    protected $fillable = [
        'user_id', 'amount', 'currency', 'method', 'account_details', 'status',
        'transaction_reference', 'admin_note', 'processed_by', 'processed_at',
    ];

    /** status reads as a WithdrawalStatus, amount with 2 decimals, account_details is stored encrypted and read as an array. */
    protected function casts(): array
    {
        return [
            'status' => WithdrawalStatus::class,
            'amount' => 'decimal:2',
            'account_details' => 'encrypted:array',
            'processed_at' => 'datetime',
        ];
    }

    /** The driver's user account asking for the payout; the amount leaves their wallet on request and returns if rejected. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The admin who last approved, paid or rejected the request. */
    public function processedBy(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'processed_by');
    }
}
