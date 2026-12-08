<?php

namespace App\Services\Payment;

use App\Exceptions\ApiException;
use App\Models\SavedCard;
use App\Models\User;
use App\Services\Payment\Gateways\StripeGateway;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Saved cards live at Stripe (tokenised: no card number ever reaches us). Our rows mirror the rider's
 * Stripe customer so the app can list, remove and pick a default card.
 */
class SavedCardService
{
    /** Takes the gateway registry; saved cards need Stripe to be set up. */
    public function __construct(private readonly PaymentGateways $gateways) {}

    /** @return Collection<int, SavedCard> the rider's cards, default first, after syncing with Stripe */
    public function sync(User $user): Collection
    {
        $cards = collect($this->stripe()->savedCards($user));

        DB::transaction(function () use ($user, $cards) {
            foreach ($cards as $card) {
                $saved = $user->savedCards()->withTrashed()->firstOrNew(['gateway' => 'stripe', 'gateway_payment_method_id' => $card['payment_method_id']]);
                $saved->fill([
                    'gateway_customer_id' => $user->stripe_customer_id,
                    'brand' => $card['brand'],
                    'last4' => $card['last4'],
                    'exp_month' => $card['exp_month'],
                    'exp_year' => $card['exp_year'],
                ]);
                $saved->deleted_at = null;
                $saved->save();
            }

            $user->savedCards()->where('gateway', 'stripe')->whereNotIn('gateway_payment_method_id', $cards->pluck('payment_method_id'))->delete();
            $this->ensureDefault($user);
        });

        return $user->savedCards()->orderByDesc('is_default')->latest('id')->get();
    }

    /** Hosted Stripe page that saves a card without charging it. */
    public function startAdding(User $user): CheckoutSession
    {
        return $this->stripe()->setupCheckout($user, route('payments.cards.return'));
    }

    /** Detaches the card at Stripe first, then soft-deletes it here and makes the newest remaining card the default if needed. */
    public function remove(User $user, SavedCard $card): void
    {
        $this->stripe()->detachCard($card);

        DB::transaction(function () use ($user, $card) {
            $card->update(['is_default' => false]);
            $card->delete();
            $this->ensureDefault($user);
        });
    }

    /** Makes this the user's only default card, the one charged automatically after card rides. */
    public function makeDefault(User $user, SavedCard $card): void
    {
        DB::transaction(function () use ($user, $card) {
            $user->savedCards()->whereKeyNot($card->id)->update(['is_default' => false]);
            $card->update(['is_default' => true]);
        });
    }

    /** Makes the newest card the default when the user has cards but none is marked default. */
    private function ensureDefault(User $user): void
    {
        if (! $user->savedCards()->where('is_default', true)->exists()) {
            $user->savedCards()->latest('id')->first()?->update(['is_default' => true]);
        }
    }

    /** The configured Stripe gateway; throws ApiException (422) when saved cards are not available. */
    private function stripe(): StripeGateway
    {
        return $this->gateways->card()
            ?? throw new ApiException(__('Saved cards are not available.'), 422, 'cards_unavailable');
    }
}
