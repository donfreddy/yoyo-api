<?php

namespace App\Services\Auth;

use App\Exceptions\ApiException;
use App\Services\Realtime\FirebaseService;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Verifies Firebase/Google/Apple ID tokens: RS256 signature against cached JWKS (refetched once on unknown kid),
 * exp/nbf with 60 s leeway, and iss/aud = our app so tokens minted for another app are rejected.
 */
class IdTokenVerifier
{
    private const JWKS = [
        'firebase' => 'https://www.googleapis.com/service_accounts/v1/jwk/securetoken@system.gserviceaccount.com',
        'google' => 'https://www.googleapis.com/oauth2/v3/certs',
        'apple' => 'https://appleid.apple.com/auth/keys',
    ];

    /** Firebase gives the project id that Firebase phone tokens must be issued for. */
    public function __construct(private readonly FirebaseService $firebase) {}

    /**
     * Firebase Phone Auth token → verified phone number (E.164).
     *
     * @return array{uid: string, phone: string}
     */
    public function verifyFirebase(string $idToken): array
    {
        $projectId = $this->firebase->projectId();
        if (! $projectId) {
            throw new ApiException(__('Firebase is not configured.'), 503, 'firebase_not_configured');
        }

        $claims = $this->decode('firebase', $idToken, ["https://securetoken.google.com/{$projectId}"], [$projectId]);

        if (empty($claims['phone_number'])) {
            throw new ApiException(__('This token does not contain a verified phone number.'), 422, 'token_without_phone');
        }

        return ['uid' => $claims['sub'], 'phone' => $claims['phone_number']];
    }

    /** @return array{id: string, email: ?string, name: ?string, avatar: ?string} */
    public function verifyGoogle(string $idToken): array
    {
        $claims = $this->decode('google', $idToken, ['accounts.google.com', 'https://accounts.google.com'], config('services.google.client_ids'));

        return [
            'id' => $claims['sub'],
            'email' => ($claims['email_verified'] ?? false) ? ($claims['email'] ?? null) : null,
            'name' => $claims['name'] ?? null,
            'avatar' => $claims['picture'] ?? null,
        ];
    }

    /**
     * Apple only sends the user's name on the very first sign-in, so the app forwards it separately.
     *
     * @return array{id: string, email: ?string, name: null, avatar: null}
     */
    public function verifyApple(string $idToken): array
    {
        $claims = $this->decode('apple', $idToken, ['https://appleid.apple.com'], config('services.apple.client_ids'));

        $emailVerified = filter_var($claims['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN);

        return [
            'id' => $claims['sub'],
            'email' => $emailVerified ? ($claims['email'] ?? null) : null,
            'name' => null,
            'avatar' => null,
        ];
    }

    /**
     * @param  array<int, string>  $issuers
     * @param  array<int, string>  $audiences
     */
    private function decode(string $issuer, string $token, array $issuers, array $audiences): array
    {
        if (empty($audiences)) {
            throw new ApiException(__(':provider sign-in is not configured.', ['provider' => ucfirst($issuer)]), 503, 'social_not_configured');
        }

        JWT::$leeway = 60;

        try {
            $claims = (array) JWT::decode($token, $this->keys($issuer));
        } catch (\UnexpectedValueException $e) {
            // Unknown key id: keys were rotated after we cached them – refresh once.
            if (str_contains($e->getMessage(), '"kid"')) {
                try {
                    $claims = (array) JWT::decode($token, $this->keys($issuer, refresh: true));
                } catch (Throwable $retry) {
                    $this->reject($issuer, $retry);
                }
            } else {
                $this->reject($issuer, $e);
            }
        } catch (Throwable $e) {
            $this->reject($issuer, $e);
        }

        $aud = (array) ($claims['aud'] ?? []);
        if (! in_array($claims['iss'] ?? null, $issuers, true) || ! array_intersect($aud, $audiences) || empty($claims['sub'])) {
            throw new ApiException(__('This sign-in token was not issued for this app.'), 401, 'invalid_token_audience');
        }

        return $claims;
    }

    /** @return array<string, Key> */
    private function keys(string $issuer, bool $refresh = false): array
    {
        $cacheKey = "ridex.jwks.{$issuer}";
        if ($refresh) {
            Cache::forget($cacheKey);
        }

        $jwks = Cache::remember($cacheKey, now()->addHour(), function () use ($issuer) {
            $response = Http::timeout(10)->get(self::JWKS[$issuer]);
            if ($response->failed()) {
                throw new ApiException(__('Could not reach the sign-in provider. Please try again.'), 503, 'jwks_unavailable');
            }

            return $response->json();
        });

        return JWK::parseKeySet($jwks, 'RS256');
    }

    /** Rethrows an ApiException as it is; any other failure (bad signature, expired, malformed) is logged and becomes a 401. */
    private function reject(string $issuer, Throwable $e): never
    {
        if ($e instanceof ApiException) {
            throw $e;
        }

        Log::info("Rejected {$issuer} ID token: ".$e->getMessage());

        throw new ApiException(__('Invalid or expired sign-in token.'), 401, 'invalid_token');
    }
}
