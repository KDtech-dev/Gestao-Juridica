<?php

namespace Tests\Feature;

use App\Http\Middleware\NormalizeApiResponse;
use App\Models\Caso;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class NormalizeApiResponseStatusTest extends TestCase
{
    use CriaUsuariosComPapel;
    use RefreshDatabase;

    private function normalizar(array $payload, int $codigo = 200): array
    {
        $response = (new NormalizeApiResponse)->handle(
            Request::create('/api/teste'),
            fn () => new JsonResponse($payload, $codigo),
        );

        return json_decode($response->getContent(), true);
    }

    public function test_status_textual_do_recurso_e_preservado(): void
    {
        $saida = $this->normalizar(['id' => 'abc', 'status' => 'encerrado']);

        $this->assertTrue($saida['success']);
        $this->assertSame('encerrado', $saida['status']);
        $this->assertSame('encerrado', $saida['data']['status']);
    }

    public function test_status_booleano_continua_valendo_como_sucesso(): void
    {
        $saida = $this->normalizar(['status' => false, 'message' => 'Falhou.']);

        $this->assertFalse($saida['success']);
        $this->assertArrayNotHasKey('status', $saida);
        $this->assertSame('Falhou.', $saida['message']);
    }

    public function test_detalhe_do_caso_devolve_o_status(): void
    {
        $caso = Caso::factory()->create(['status' => 'encerrado', 'numero_processo' => null]);
        $this->entrarComo('advogado');

        $this->getJson("/api/casos/{$caso->id}")
            ->assertOk()
            ->assertJsonPath('status', 'encerrado')
            ->assertJsonPath('data.status', 'encerrado');
    }

    public function test_editar_o_caso_devolve_o_status_novo(): void
    {
        $caso = Caso::factory()->create(['status' => 'aberto', 'numero_processo' => null]);
        $this->entrarComo('advogado');

        $this->putJson("/api/casos/{$caso->id}", ['status' => 'arquivado'])
            ->assertOk()
            ->assertJsonPath('status', 'arquivado');
    }
}
