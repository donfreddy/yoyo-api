<?php

namespace Tests\Unit\Auth;

use App\Exceptions\ApiException;
use App\Services\Auth\IdTokenVerifier;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Exercises the real signature / claim checks: we generate an RSA key pair,
 * publish its public half as a fake JWKS endpoint and sign tokens with it.
 */
class IdTokenVerifierTest extends TestCase
{
    private string $privateKey;

    private array $jwks;

    protected function setUp(): void
    {
        parent::setUp();

        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $pem);
        $this->privateKey = $pem;
        $details = openssl_pkey_get_details($key)['rsa'];
        $b64 = fn (string $bin) => rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');

        $this->jwks = ['keys' => [['kty' => 'RSA', 'kid' => 'test-key', 'use' => 'sig', 'alg' => 'RS256', 'n' => $b64($details['n']), 'e' => $b64($details['e'])]]];

        // Closure so tests can rotate $this->jwks and the next fetch sees it.
        Http::fake(fn () => Http::response($this->jwks));
        config(['services.firebase.project_id' => 'ridex-test', 'services.google.client_ids' => ['google-client.apps'], 'services.apple.client_ids' => ['com.ridex.rider']]);
    }

    private function sign(array $claims, string $kid = 'test-key', ?string $privateKey = null): string
    {
        return JWT::encode($claims + ['iat' => time(), 'exp' => time() + 3600], $privateKey ?? $this->privateKey, 'RS256', $kid);
    }

    public function test_valid_firebase_token_returns_phone(): void
    {
        $token = $this->sign(['iss' => 'https://securetoken.google.com/ridex-test', 'aud' => 'ridex-test', 'sub' => 'uid-1', 'phone_number' => '+15551234567']);

        $this->assertSame(['uid' => 'uid-1', 'phone' => '+15551234567'], app(IdTokenVerifier::class)->verifyFirebase($token));
    }

    public function test_token_for_another_project_is_rejected(): void
    {
        $token = $this->sign(['iss' => 'https://securetoken.google.com/other-app', 'aud' => 'other-app', 'sub' => 'uid-1', 'phone_number' => '+15551234567']);

        try {
            app(IdTokenVerifier::class)->verifyFirebase($token);
            $this->fail('Token for another project accepted');
        } catch (ApiException $e) {
            $this->assertSame('invalid_token_audience', $e->errorCode);
        }
    }

    public function test_token_signed_with_foreign_key_is_rejected(): void
    {
        $attacker = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($attacker, $attackerPem);
        $token = $this->sign(['iss' => 'https://accounts.google.com', 'aud' => 'google-client.apps', 'sub' => 'g1'], privateKey: $attackerPem);

        try {
            app(IdTokenVerifier::class)->verifyGoogle($token);
            $this->fail('Forged token accepted');
        } catch (ApiException $e) {
            $this->assertSame('invalid_token', $e->errorCode);
        }
    }

    public function test_expired_token_is_rejected(): void
    {
        $token = JWT::encode(['iss' => 'https://accounts.google.com', 'aud' => 'google-client.apps', 'sub' => 'g1', 'iat' => time() - 7200, 'exp' => time() - 3600], $this->privateKey, 'RS256', 'test-key');

        try {
            app(IdTokenVerifier::class)->verifyGoogle($token);
            $this->fail('Expired token accepted');
        } catch (ApiException $e) {
            $this->assertSame('invalid_token', $e->errorCode);
        }
    }

    public function test_google_unverified_email_is_dropped(): void
    {
        $token = $this->sign(['iss' => 'https://accounts.google.com', 'aud' => 'google-client.apps', 'sub' => 'g1', 'email' => 'x@y.com', 'email_verified' => false, 'name' => 'X']);

        $profile = app(IdTokenVerifier::class)->verifyGoogle($token);
        $this->assertSame('g1', $profile['id']);
        $this->assertNull($profile['email']);
    }

    public function test_apple_token_with_string_email_verified(): void
    {
        $token = $this->sign(['iss' => 'https://appleid.apple.com', 'aud' => 'com.ridex.rider', 'sub' => 'a1', 'email' => 'p@privaterelay.appleid.com', 'email_verified' => 'true']);

        $this->assertSame('p@privaterelay.appleid.com', app(IdTokenVerifier::class)->verifyApple($token)['email']);
    }

    public function test_rotated_key_triggers_one_jwks_refresh(): void
    {
        app(IdTokenVerifier::class)->verifyGoogle($this->sign(['iss' => 'https://accounts.google.com', 'aud' => 'google-client.apps', 'sub' => 'g1']));

        // Provider rotates: new kid appears only after a refetch.
        $this->jwks['keys'][0]['kid'] = 'rotated-key';

        $profile = app(IdTokenVerifier::class)->verifyGoogle($this->sign(['iss' => 'https://accounts.google.com', 'aud' => 'google-client.apps', 'sub' => 'g2'], 'rotated-key'));
        $this->assertSame('g2', $profile['id']);
        Http::assertSentCount(2); // cached once, refreshed once
    }
}
