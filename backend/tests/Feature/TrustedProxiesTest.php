<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TrustedProxiesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('The pdo_sqlite extension is required.');
        }

        parent::setUp();
    }

    private function pedirReset(string $remoteAddr, string $forwardedFor)
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $remoteAddr])
            ->withHeader('X-Forwarded-For', $forwardedFor)
            ->postJson('/api/auth/forgot-password', ['email' => 'ninguem@example.test']);
    }

    public function test_direct_clients_cannot_dodge_the_rate_limit_with_forwarded_headers(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->pedirReset('203.0.113.9', "198.51.100.{$i}")->assertOk();
        }

        $this->pedirReset('203.0.113.9', '198.51.100.99')->assertTooManyRequests();
    }

    public function test_local_proxy_forwards_the_real_client_ip(): void
    {
        for ($i = 1; $i <= 6; $i++) {
            $this->pedirReset('127.0.0.1', "198.51.100.{$i}")->assertOk();
        }
    }

    public function test_wildcard_keeps_trusting_every_proxy_when_configured(): void
    {
        config(['app.trusted_proxies' => '*']);

        for ($i = 1; $i <= 6; $i++) {
            $this->pedirReset('203.0.113.9', "198.51.100.{$i}")->assertOk();
        }
    }
}
