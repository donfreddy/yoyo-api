<?php

namespace App\Http\Controllers\Api\V1\Common;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\PaymentResource;
use App\Models\Payment;
use App\Models\Ride;
use App\Services\Payment\PaymentMethods;
use App\Services\Payment\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Hosted-checkout payments. The app opens checkout_url in a web view, closes it when the page reaches
 * return_url, then calls confirm. Drivers use top-up to settle cash-ride commission dues.
 */
class PaymentController extends ApiController
{
    /** A gateway's signature or token in the return query can be long; anything longer is refused. */
    private const MAX_RETURN_VALUE = 2000;

    /** PaymentService opens the gateway checkout and moves the money once the gateway reports it paid. */
    public function __construct(private readonly PaymentService $payments) {}

    /** Methods and gateways switched on in Admin → Payment Configuration. */
    public function methods(Request $request, PaymentMethods $methods): JsonResponse
    {
        return $this->success($methods->forUser($request->user()));
    }

    /** Opens a wallet top-up checkout on the chosen gateway; refused when the wallet is off, below the minimum or past the balance cap. */
    public function topUp(Request $request): JsonResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:99999999'],
            'gateway' => ['required', 'string', 'max:30'],
        ]);

        return $this->created(new PaymentResource($this->payments->topUp($request->user(), (float) $data['amount'], $data['gateway'])));
    }

    /** Opens a checkout for the rider's own completed card or online ride (404 for others); refused when nothing is left to pay. */
    public function payRide(Request $request, Ride $ride): JsonResponse
    {
        $this->abortUnlessOwner($ride, 'rider_id', $request->user()->id);
        $gateway = $request->validate(['gateway' => ['required', 'string', 'max:30']])['gateway'];

        return $this->created(new PaymentResource($this->payments->payRide($ride, $request->user(), $gateway)));
    }

    /**
     * Asks the gateway how the user's own payment went once the hosted page closes; when paid, the money moves exactly once.
     * The optional return_query is what the gateway added to the return URL the app's web view stopped at.
     */
    public function confirm(Request $request, Payment $payment): JsonResponse
    {
        $this->abortUnlessOwner($payment, 'user_id', $request->user()->id);
        $query = $request->validate([
            'return_query' => ['nullable', 'array', 'max:'.PaymentService::RETURN_QUERY_KEYS],
            'return_query.*' => ['nullable', 'string', 'max:'.self::MAX_RETURN_VALUE], // kept shorter by recordReturn()
        ])['return_query'] ?? [];
        $this->payments->recordReturn($payment, array_filter($query, 'is_string'));

        return $this->success(new PaymentResource($this->payments->confirm($payment)));
    }

    /** The user's payments, newest first and paginated, each with its ride. */
    public function history(Request $request): JsonResponse
    {
        $payments = $request->user()->payments()->with('ride')->latest('id')->paginate((int) setting('wallet.per_page'));

        return $this->success(PaymentResource::collection($payments));
    }
}
