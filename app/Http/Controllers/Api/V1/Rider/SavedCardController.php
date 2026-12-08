<?php

namespace App\Http\Controllers\Api\V1\Rider;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\SavedCardResource;
use App\Models\SavedCard;
use App\Services\Payment\SavedCardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Cards saved at Stripe (only brand, last digits and expiry are stored here). */
class SavedCardController extends ApiController
{
    /** SavedCardService keeps the local card list in step with the rider's Stripe customer. */
    public function __construct(private readonly SavedCardService $cards) {}

    /** The rider's cards, default first, after syncing them with Stripe; 422 when saved cards are not available. */
    public function index(Request $request): JsonResponse
    {
        return $this->success(SavedCardResource::collection($this->cards->sync($request->user())));
    }

    /** Opens Stripe's page to add a card; the app lists the cards again when it returns. */
    public function store(Request $request): JsonResponse
    {
        $session = $this->cards->startAdding($request->user());

        return $this->created(['checkout_url' => $session->url, 'return_url' => route('payments.cards.return')]);
    }

    /** Removes one of the rider's own cards at Stripe and here; another card becomes the default when needed. */
    public function destroy(Request $request, SavedCard $savedCard): JsonResponse
    {
        $this->abortUnlessOwner($savedCard, 'user_id', $request->user()->id);
        $this->cards->remove($request->user(), $savedCard);

        return $this->success(message: __('Card removed.'));
    }

    /** Makes one of the rider's own cards the default, the one charged when a card ride ends. */
    public function makeDefault(Request $request, SavedCard $savedCard): JsonResponse
    {
        $this->abortUnlessOwner($savedCard, 'user_id', $request->user()->id);
        $this->cards->makeDefault($request->user(), $savedCard);

        return $this->success(message: __('Default card updated.'));
    }
}
