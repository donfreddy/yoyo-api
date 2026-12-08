<?php

namespace App\Http\Controllers\Api\V1\Webhook;

use App\Http\Controllers\Api\V1\ApiController;
use App\Services\Payment\InvalidWebhookException;
use App\Services\Payment\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Gateway notifications. The signature is verified, then the payment is re-checked with the gateway
 * (never trusting the payload), so a forged or replayed event cannot mark anything as paid.
 */
class PaymentWebhookController extends ApiController
{
    /** Checks the gateway's signature (400 when invalid) and re-checks the payment it names; unknown payments get a plain 200. */
    public function __invoke(Request $request, string $gateway, PaymentService $payments): JsonResponse
    {
        try {
            $payments->handleWebhook($gateway, $request);
        } catch (InvalidWebhookException) {
            return $this->error(__('Invalid signature.'), 400, 'invalid_signature');
        }

        return $this->success();
    }
}
