<?php

namespace App\Services\Referral;

use App\Enums\ReferralStatus;
use App\Enums\RideStatus;
use App\Enums\TransactionSource;
use App\Models\Referral;
use App\Models\User;
use App\Notifications\RewardEarned;
use App\Services\Wallet\WalletService;
use Illuminate\Support\Facades\DB;

/** Refer & Earn: both sides are rewarded once the referred user completes their first ride (rider) or trip (driver). */
class ReferralService
{
    /** Rewards are credited through the wallet ledger, once per referral and person. */
    public function __construct(private readonly WalletService $wallet) {}

    /** On the user's first completed ride, credits and notifies both sides of their pending referral; otherwise does nothing. */
    public function rewardFirstRide(User $user): void
    {
        if (! setting('referral.enabled') || $this->completedRides($user) !== 1) {
            return;
        }

        DB::transaction(function () use ($user) {
            $referral = Referral::where('referred_id', $user->id)
                ->where('status', ReferralStatus::Pending)
                ->lockForUpdate()
                ->first();

            if (! $referral) {
                return;
            }

            $description = __('Referral reward');
            if ((float) $referral->referrer_reward > 0) {
                $this->wallet->credit($referral->referrer, (float) $referral->referrer_reward, TransactionSource::ReferralBonus, $referral, $description, once: true);
                $referral->referrer->notify(new RewardEarned(RewardEarned::REFERRAL, (float) $referral->referrer_reward, __(':name took their first ride.', ['name' => $user->name])));
            }
            if ((float) $referral->referred_reward > 0) {
                $this->wallet->credit($user, (float) $referral->referred_reward, TransactionSource::ReferralBonus, $referral, $description, once: true);
                $user->notify(new RewardEarned(RewardEarned::REFERRAL, (float) $referral->referred_reward, __('Thanks for joining through a friend.')));
            }

            $referral->update(['status' => ReferralStatus::Completed, 'rewarded_at' => now()]);
        });
    }

    /** Share details and progress for the Refer & Earn screen. */
    public function summary(User $user): array
    {
        $referrals = Referral::where('referrer_id', $user->id)->with('referred:id,name')->latest()->get();

        return [
            'enabled' => (bool) setting('referral.enabled'),
            'code' => $user->referral_code,
            'referrer_reward' => (float) setting('referral.referrer_reward'),
            'referred_reward' => (float) setting('referral.referred_reward'),
            'currency' => setting('currency.code'),
            'total_earned' => (float) $referrals->where('status', ReferralStatus::Completed)->sum('referrer_reward'),
            'referrals' => $referrals->map(fn (Referral $referral) => [
                'name' => $referral->referred?->name,
                'status' => $referral->status->value,
                'reward' => (float) $referral->referrer_reward,
                'joined_at' => $referral->created_at?->toIso8601String(),
                'rewarded_at' => $referral->rewarded_at?->toIso8601String(),
            ])->all(),
        ];
    }

    /** Completed rides taken as a rider, or driven as a driver. */
    private function completedRides(User $user): int
    {
        $rides = $user->isDriver() ? $user->driver?->rides() : $user->rides();

        return (int) $rides?->where('status', RideStatus::Completed)->count();
    }
}
