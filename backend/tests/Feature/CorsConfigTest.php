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
            ->assertHeader('Access-Control-Allow-Origin', 'https://api.example.test');
    }

    public function test_wildcard_origins_still_work(): void
    {
        config(['app.frontend_allowed_origins' => 'https://*.example.test']);

        $this->call('OPTIONS', '/api/categorias', server: ['HTTP_ORIGIN' => 'https://painel.example.test'])
            ->assertOk()
            ->assertHeader('Access-Control-Allow-Origin', 'https://painel.example.test');
    }
}
