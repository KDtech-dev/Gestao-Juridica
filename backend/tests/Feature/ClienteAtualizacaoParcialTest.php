<?php

namespace Tests\Feature;

use App\Models\Cliente;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class ClienteAtualizacaoParcialTest extends TestCase
{
    use CriaUsuariosComPapel;
    use RefreshDatabase;

    private function cliente(): Cliente
    {
        return Cliente::factory()->create([
            'cpf_cnpj' => '52998224725',
            'email' => 'parcial@example.test',
            'data_nascimento' => '1985-03-20',
        ]);
    }

    public function test_editar_so_o_nome_mantem_documento_e_data_de_nascimento(): void
    {
        $cliente = $this->cliente();
        $this->entrarComo('advogado');

        $this->putJson("/api/clientes/{$cliente->id}", ['name' => 'Nome Novo'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Nome Novo');

        $cliente->refresh();
        $this->assertSame('52998224725', $cliente->cpf_cnpj);
        $this->assertSame('1985-03-20', $cliente->data_nascimento?->format('Y-m-d'));
    }

    public function test_limpar_data_de_nascimento_continua_possivel(): void
    {
        $cliente = $this->cliente();
        $this->entrarComo('advogado');

        $this->putJson("/api/clientes/{$cliente->id}", ['data_nascimento' => ''])
            ->assertOk();

        $this->assertNull($cliente->fresh()->data_nascimento);
    }

    public function test_documento_enviado_vazio_continua_sendo_recusado(): void
    {
        $cliente = $this->cliente();
        $this->entrarComo('advogado');

        $this->putJson("/api/clientes/{$cliente->id}", ['cpf_cnpj' => ''])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['cpf_cnpj']);

        $this->assertSame('52998224725', $cliente->fresh()->cpf_cnpj);
    }
}
