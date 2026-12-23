<?php

namespace Tests\Feature;

use Tests\TestCase;

class CorsConfigTest extends TestCase
{
    public function test_allowed_origins_come_from_config_even_when_cached(): void
    {
        config([
            'app.frontend_allowed_origins' => 'https://app.example.test',
            'app.url' => 'https://api.example.test',
        ]);

        $this->withHeader('Origin', 'https://app.example.test')
            ->getJson('/api/categorias')
            ->assertHeader('Access-Control-Allow-Origin', 'https://app.example.test')
            ->assertHeader('Access-Control-Allow-Credentials', 'true');

        $this->withHeader('Origin', 'https://intruso.devtunnels.ms')
            ->getJson('/api/categorias')
            ->assertHeaderMissing('Access-Control-Allow-Origin')
            ->assertHeaderMissing('Access-Control-Allow-Credentials');
    }

    public function test_wildcard_origins_still_work(): void
    {
        config(['app.frontend_allowed_origins' => 'https://*.example.test']);

        $this->call('OPTIONS', '/api/categorias', server: ['HTTP_ORIGIN' => 'https://painel.example.test'])
            ->assertOk()
            ->assertHeader('Access-Control-Allow-Origin', 'https://painel.example.test');
    }

    public function test_empty_list_rejects_every_cross_origin(): void
    {
        config(['app.frontend_allowed_origins' => '']);

        foreach (['http://localhost:3000', 'https://qualquer.devtunnels.ms'] as $origin) {
            $this->call('OPTIONS', '/api/categorias', server: ['HTTP_ORIGIN' => $origin])
                ->assertHeaderMissing('Access-Control-Allow-Origin')
                ->assertHeaderMissing('Access-Control-Allow-Credentials');
        }
    }

    public function test_default_has_no_tunnel_wildcard_and_fails_closed_outside_local(): void
    {
        $config = file_get_contents(config_path('app.php'));

        $this->assertStringNotContainsString('devtunnels', $config);

        $default = fn (string $env) => (function () use ($env) {
            $previous = $_ENV['APP_ENV'] ?? null;
            $previousOrigins = $_ENV['FRONTEND_ALLOWED_ORIGINS'] ?? null;
            unset($_ENV['FRONTEND_ALLOWED_ORIGINS'], $_SERVER['FRONTEND_ALLOWED_ORIGINS']);
            putenv('FRONTEND_ALLOWED_ORIGINS');
            $_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = $env;
            putenv("APP_ENV={$env}");

            try {
                return (require config_path('app.php'))['frontend_allowed_origins'];
            } finally {
                $_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = $previous;
                putenv('APP_ENV'.($previous === null ? '' : "={$previous}"));
                if ($previousOrigins !== null) {
                    $_ENV['FRONTEND_ALLOWED_ORIGINS'] = $_SERVER['FRONTEND_ALLOWED_ORIGINS'] = $previousOrigins;
                    putenv("FRONTEND_ALLOWED_ORIGINS={$previousOrigins}");
                }
            }
        })();

        $this->assertSame('', $default('production'));
        $this->assertSame('', $default('staging'));
        $this->assertSame('http://localhost:3000,http://127.0.0.1:3000', $default('local'));

        config(['app.frontend_allowed_origins' => $default('local')]);

        foreach (['http://localhost:3000', 'http://127.0.0.1:3000'] as $origin) {
            $this->call('OPTIONS', '/api/categorias', server: ['HTTP_ORIGIN' => $origin])
                ->assertHeader('Access-Control-Allow-Origin', $origin)
                ->assertHeader('Access-Control-Allow-Credentials', 'true');
        }

        config(['app.frontend_allowed_origins' => $default('production')]);

        $this->call('OPTIONS', '/api/categorias', server: ['HTTP_ORIGIN' => 'http://127.0.0.1:3000'])
            ->assertHeaderMissing('Access-Control-Allow-Origin');
    }
}
