<?php

namespace App\Services\Realtime;

use App\Models\User;
use Firebase\JWT\JWT;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Firebase Realtime Database over REST, authenticated with the service account (whose token also
 * authorises FCM pushes, see PushService). Unconfigured or failing Firebase never breaks a request.
 */
class FirebaseService
{
    private const OAUTH_URL = 'https://oauth2.googleapis.com/token';

    private const CUSTOM_TOKEN_AUDIENCE = 'https://identitytoolkit.googleapis.com/google.identity.identitytoolkit.v1.IdentityToolkit';

    private const SCOPES = 'https://www.googleapis.com/auth/firebase.database https://www.googleapis.com/auth/firebase.messaging https://www.googleapis.com/auth/userinfo.email';

    private const TOKEN_TTL_SECONDS = 3600;

    private const HTTP_TIMEOUT_SECONDS = 5;

    private const RULES_FILE = 'firebase/database.rules.json';

    private ?array $credentials = null;

    /** The service-account key store (an admin upload or the file named in .env); the key is read on first use. */
    public function __construct(private readonly FirebaseCredentials $keys) {}

    /** Firebase Auth uid used for an app user (rules match it against ride participants). */
    public static function uidFor(User|int $user): string
    {
        return 'user_'.($user instanceof User ? $user->id : $user);
    }

    /** Whether realtime writes can happen: both a service-account key and a database URL are set. */
    public function isConfigured(): bool
    {
        return $this->hasCredentials() && $this->databaseUrl() !== null;
    }

    /** A service-account key is available (push notifications need no database URL). */
    public function hasCredentials(): bool
    {
        return $this->credentials() !== null;
    }

    /** Realtime Database URL from the admin settings, else .env, without a trailing slash; null when unset. */
    public function databaseUrl(): ?string
    {
        $url = setting('firebase.database_url') ?: config('services.firebase.database_url');

        return $url ? rtrim($url, '/') : null;
    }

    /** Project the apps sign in to; their Firebase ID tokens are verified against it. */
    public function projectId(): ?string
    {
        return setting('firebase.project_id') ?: config('services.firebase.project_id');
    }

    /** Token the apps exchange with signInWithCustomToken() to read their realtime nodes. */
    public function customToken(User $user): ?string
    {
        $credentials = $this->credentials();
        if (! $credentials) {
            return null;
        }

        $now = time();

        return JWT::encode([
            'iss' => $credentials['client_email'],
            'sub' => $credentials['client_email'],
            'aud' => self::CUSTOM_TOKEN_AUDIENCE,
            'iat' => $now,
            'exp' => $now + self::TOKEN_TTL_SECONDS,
            'uid' => self::uidFor($user),
            'claims' => ['user_type' => $user->user_type->value],
        ], $credentials['private_key'], 'RS256');
    }

    /** Merges $data into the node at $path (PATCH), leaving its other children as they are. */
    public function update(string $path, array $data): void
    {
        $this->request('patch', $path, $data);
    }

    /** Removes the node at $path and everything under it. */
    public function delete(string $path): void
    {
        $this->request('delete', $path);
    }

    /**
     * Replaces the database's security rules with firebase/database.rules.json, which let each app read only its own nodes.
     *
     * @throws RequestException|ConnectionException when Firebase refuses the rules or cannot be reached
     */
    public function deployRules(): void
    {
        Http::timeout(self::HTTP_TIMEOUT_SECONDS)
            ->withQueryParameters(['access_token' => $this->accessToken()])
            ->withBody((string) file_get_contents(base_path(self::RULES_FILE)), 'application/json')
            ->put($this->databaseUrl().'/.settings/rules.json')
            ->throw();
    }

    /** Sends one REST call with an access token; skipped when unconfigured, and any failure is logged, never thrown. */
    private function request(string $method, string $path, ?array $data = null): void
    {
        if (! $this->isConfigured()) {
            return;
        }

        try {
            $response = Http::timeout(self::HTTP_TIMEOUT_SECONDS)
                ->withQueryParameters(['access_token' => $this->accessToken()])
                ->send(strtoupper($method), $this->databaseUrl().'/'.trim($path, '/').'.json', $data === null ? [] : ['json' => $data]);

            if ($response->failed()) {
                Log::warning("Firebase {$method} {$path} failed", ['status' => $response->status(), 'body' => $response->body()]);
            }
        } catch (Throwable $e) {
            Log::warning("Firebase {$method} {$path} error: ".$e->getMessage());
        }
    }

    /** OAuth access token cached just under its 1-hour lifetime, per key and scopes so a change gets a fresh one. */
    public function accessToken(): string
    {
        $credentials = $this->credentials();
        $cacheKey = 'ridex.firebase.access_token.'.md5(self::SCOPES).'.'.($credentials['private_key_id'] ?? $credentials['client_email']);

        return Cache::remember($cacheKey, self::TOKEN_TTL_SECONDS - 300, function () use ($credentials) {
            $now = time();

            $assertion = JWT::encode([
                'iss' => $credentials['client_email'],
                'scope' => self::SCOPES,
                'aud' => self::OAUTH_URL,
                'iat' => $now,
                'exp' => $now + self::TOKEN_TTL_SECONDS,
            ], $credentials['private_key'], 'RS256');

            return Http::asForm()->timeout(self::HTTP_TIMEOUT_SECONDS)->post(self::OAUTH_URL, [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $assertion,
            ])->throw()->json('access_token');
        });
    }

    /** The service-account key, loaded once per instance; null when none is set. */
    private function credentials(): ?array
    {
        return $this->credentials ??= $this->keys->get();
    }
}
