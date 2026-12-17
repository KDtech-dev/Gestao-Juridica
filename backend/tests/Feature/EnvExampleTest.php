<?php

namespace Tests\Feature;

use Tests\TestCase;

class EnvExampleTest extends TestCase
{
    private function variaveis(): array
    {
        $variaveis = [];

        foreach (file(base_path('.env.example'), FILE_IGNORE_NEW_LINES) as $linha) {
            if (preg_match('/^([A-Z0-9_]+)=(.*)$/', $linha, $partes)) {
                $variaveis[$partes[1]] = $partes[2];
            }
        }

        return $variaveis;
    }

    public function test_env_example_usa_a_variavel_do_resend_que_a_configuracao_le(): void
    {
        $configuracao = file_get_contents(config_path('services.php'));
        $this->assertStringContainsString("env('RESEND_API_KEY')", $configuracao);

        $variaveis = $this->variaveis();
        $this->assertArrayHasKey('RESEND_API_KEY', $variaveis);
        $this->assertArrayNotHasKey('RESEND_KEY', $variaveis);
    }

    public function test_env_example_nao_traz_chave_da_aplicacao(): void
    {
        $variaveis = $this->variaveis();

        $this->assertArrayHasKey('APP_KEY', $variaveis);
        $this->assertSame('', $variaveis['APP_KEY']);
    }
}
