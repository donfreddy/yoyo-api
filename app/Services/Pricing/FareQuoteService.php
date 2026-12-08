<?php

namespace App\Services\Pricing;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Upfront quotes live server-side, bound to the rider, so booking charges exactly the price shown and a
 * modified client cannot invent a cheaper fare. They expire after pricing.quote_ttl_minutes (surge may change).
 */
class FareQuoteService
{
    /** Caches the quote for this user for pricing.quote_ttl_minutes and returns its new id and expiry time for the app. */
    public function store(int $userId, array $payload): array
    {
        $id = (string) Str::uuid();
        $expiresAt = now()->addMinutes((int) setting('pricing.quote_ttl_minutes'));

        Cache::put($this->key($id), ['user_id' => $userId, 'expires_at' => $expiresAt->toIso8601String()] + $payload, $expiresAt);

        return ['quote_id' => $id, 'expires_at' => $expiresAt->toIso8601String()];
    }

    /** The quote, or null if unknown, expired, or belonging to another user. */
    public function get(string $id, int $userId): ?array
    {
        $quote = Cache::get($this->key($id));

        return $quote && $quote['user_id'] === $userId ? $quote : null;
    }

    /** Deletes the quote once a ride is booked from it, so it cannot be used twice. */
    public function forget(string $id): void
    {
        Cache::forget($this->key($id));
    }

    /** The cache key a quote id is stored under. */
    private function key(string $id): string
    {
        return "ridex.fare_quote.{$id}";
    }
}
