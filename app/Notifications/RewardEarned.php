<?php

namespace App\Notifications;

/** An incentive target was reached or a referral paid out; the money is already in the wallet. */
class RewardEarned extends AppNotification
{
    public const INCENTIVE = 'incentive';

    public const REFERRAL = 'referral';

    /** The reward kind (INCENTIVE or REFERRAL), the amount already credited, and a detail line such as the incentive title. */
    public function __construct(
        private readonly string $kind,
        private readonly float $amount,
        private readonly string $detail,
    ) {}

    /** "reward.incentive" or "reward.referral"; the apps open the matching incentives or referrals screen on a tap. */
    protected function type(): string
    {
        return 'reward.'.$this->kind;
    }

    /** "Target reached!" for an incentive, "Referral reward" for a referral. */
    protected function title(object $notifiable): string
    {
        return $this->kind === self::INCENTIVE ? __('Target reached!') : __('Referral reward');
    }

    /** The amount added to the wallet, followed by the detail line the caller passed. */
    protected function body(object $notifiable): string
    {
        return __(':amount was added to your wallet. :detail', ['amount' => money($this->amount), 'detail' => $this->detail]);
    }

    /** The "payments" preference switches the push off; the inbox entry is still stored. */
    protected function preference(): ?string
    {
        return 'payments';
    }
}
