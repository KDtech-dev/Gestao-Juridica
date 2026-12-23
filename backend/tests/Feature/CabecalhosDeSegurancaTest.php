<?php

namespace Tests\Feature;

use Tests\TestCase;

class CabecalhosDeSegurancaTest extends TestCase
{
    public function test_api_envia_os_cabecalhos(): void
    {
        $this->getJson('/api/profile')
            ->assertUnauthorized()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeaderMissing('Strict-Transport-Security');

        $this->getJson('https://localhost/api/profile')
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000');
    }

    public function test_rota_antiga_de_anexo_nao_gera_erro_interno(): void
    {
        $this->get('/posts/anexos/qualquer')->assertNotFound();
    }
}
