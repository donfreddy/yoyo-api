<?php

namespace Tests\Feature;

use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class TrustedProxiesTest extends TestCase
{
    protected function tearDown(): void
    {
        $this->setTrustedProxies(null);
        TrustProxies::flushState();
        parent::tearDown();
    }

    public function test_the_forwarded_client_ip_is_used_only_behind_a_configured_proxy(): void
    {
        $this->setTrustedProxies('10.0.0.0/8');
        $this->refreshApplication(); // the proxy list is read while the app boots
        Route::get('_client-ip', fn (Request $request) => $request->ip());

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.5'])->withHeader('X-Forwarded-For', '203.0.113.9')
            ->get('/_client-ip')->assertSeeText('203.0.113.9');
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])->withHeader('X-Forwarded-For', '203.0.113.9')
            ->get('/_client-ip')->assertSeeText('198.51.100.7');
    }

    /** Sets or clears TRUSTED_PROXIES everywhere env() looks: a value from .env sits in $_SERVER and $_ENV, ahead of putenv(). */
    private function setTrustedProxies(?string $proxies): void
    {
        if ($proxies === null) {
            unset($_SERVER['TRUSTED_PROXIES'], $_ENV['TRUSTED_PROXIES']);
            putenv('TRUSTED_PROXIES');
        } else {
            $_SERVER['TRUSTED_PROXIES'] = $_ENV['TRUSTED_PROXIES'] = $proxies;
            putenv("TRUSTED_PROXIES={$proxies}");
        }

        // Drops the cached env repository: it remembers loading TRUSTED_PROXIES from .env and would load it again on boot.
        Env::enablePutenv();
    }
}
