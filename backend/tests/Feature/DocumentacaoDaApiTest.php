<?php

namespace Tests\Feature;

use Tests\TestCase;

class DocumentacaoDaApiTest extends TestCase
{
    public function test_documentacao_abre_fora_de_producao(): void
    {
        $this->get('/api/docs')->assertOk();
    }

    public function test_documentacao_nao_existe_em_producao(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        $this->get('/api/docs')->assertNotFound();
    }
}
