<?php

namespace App\Models;

use App\Enums\TransactionSource;
use App\Enums\TransactionType;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Append-only ledger: never update or delete rows, post a reversing entry instead.
 * Create entries only through WalletService.
 */
class WalletTransaction extends Model
{
    use HasUuid;

    protected $fillable = [
        'user_id', 'type', 'source', 'amount', 'balance_before', 'balance_after', 'currency',
        'description', 'reference_type', 'reference_id', 'created_by_admin_id', 'meta',
    ];

    /** type (credit or debit) and source read as enums, amount and both balances with 2 decimals, meta as an array. */
    protected function casts(): array
    {
        return [
            'type' => TransactionType::class,
            'source' => TransactionSource::class,
            'amount' => 'decimal:2',
            'balance_before' => 'decimal:2',
            'balance_after' => 'decimal:2',
            'meta' => 'array',
        ];
    }

    /** The user whose wallet the entry belongs to. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** What the entry is for: a ride, payment, withdrawal, referral or incentive progress row; null for admin adjustments. */
    public function reference(): MorphTo
    {
        return $this->morphTo();
    }

    /** The admin who posted a manual adjustment; null for automatic entries. */
    public function createdByAdmin(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'created_by_admin_id');
    }

    /** Signed amount: + for credit, − for debit. */
    public function getSignedAmountAttribute(): float
    {
        return $this->type === TransactionType::Credit ? (float) $this->amount : -(float) $this->amount;
    }
}
