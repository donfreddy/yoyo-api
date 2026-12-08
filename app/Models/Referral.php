<?php

namespace App\Models;

use App\Enums\ReferralStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Referral extends Model
{
    protected $fillable = ['referrer_id', 'referred_id', 'referral_code', 'referrer_reward', 'referred_reward', 'status', 'rewarded_at'];

    /** status reads as a ReferralStatus (pending, completed, expired), both rewards with 2 decimals, rewarded_at as a date. */
    protected function casts(): array
    {
        return [
            'status' => ReferralStatus::class,
            'referrer_reward' => 'decimal:2',
            'referred_reward' => 'decimal:2',
            'rewarded_at' => 'datetime',
        ];
    }

    /** The user who shared their code; earns referrer_reward once the referred user completes a first ride. */
    public function referrer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referrer_id');
    }

    /** The user who signed up with the code; earns referred_reward after their first completed ride. */
    public function referred(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referred_id');
    }
}
