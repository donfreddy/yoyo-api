<?php

namespace App\Services\Payment;

/** A hosted checkout page: the URL the rider opens and the provider's id for it. */
final class CheckoutSession
{
    /** The page URL the app opens and the page's reference (session, order or link id), both saved on the payment. */
    public function __construct(
        public readonly string $url,
        public readonly string $reference,
    ) {}
}
