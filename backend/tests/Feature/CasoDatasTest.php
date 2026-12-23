<?php

namespace Tests\Feature;

use App\Models\Caso;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class CasoDatasTest extends TestCase
{
    use CriaUsuariosComPapel;
    use RefreshDatabase;

    private function caso(?string $encerramento = null, string $status = 'em_andamento'): Caso
    {
        $this->entrarComo('advogado');

        return Caso::factory()->create([
            'numero_processo' => null,
            'status' => $status,
            'data_abertura' => '2026-01-10',
            'data_encerramento' => $encerramento,
        ]);
    }

    public function test_encerrar_informando_so_a_data_de_encerramento(): void
    {
        $caso = $this->caso();

        $this->putJson("/api/casos/{$caso->id}", ['data_encerramento' => '2026-02-10'])
            ->assertOk()
            ->assertJsonPath('data_encerramento', '2026-02-10');
    }

    public function test_encerramento_anterior_a_abertura_salva_e_recusado(): void
    {
        $caso = $this->caso();

        $this->putJson("/api/casos/{$caso->id}", ['data_encerramento' => '2026-01-01'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['data_encerramento' => 'validation.data_encerramento.after_or_equal']);

        $this->assertNull($caso->fresh()->data_encerramento);
    }

    public function test_abertura_posterior_ao_encerramento_salvo_e_recusada(): void
    {
        $caso = $this->caso('2026-02-10');

        $this->putJson("/api/casos/{$caso->id}", ['data_abertura' => '2026-03-01'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['data_encerramento']);

        $this->assertSame('2026-01-10', $caso->fresh()->data_abertura->format('Y-m-d'));
    }

    public function test_reabrir_caso_limpando_o_encerramento_continua_possivel(): void
    {
        $caso = $this->caso('2026-02-10');

        $this->putJson("/api/casos/{$caso->id}", ['data_encerramento' => null, 'data_abertura' => '2026-03-01'])
            ->assertOk()
            ->assertJsonPath('data_encerramento', null);
    }

    public function test_mesmo_dia_de_abertura_e_encerramento_e_aceito(): void
    {
        $caso = $this->caso();

        $this->putJson("/api/casos/{$caso->id}", ['data_encerramento' => '2026-01-10'])->assertOk();
    }

    public function test_criar_caso_encerrado_sem_data_e_recusado(): void
    {
        $this->entrarComo('advogado');
        $dados = ['titulo' => 'Caso antigo', 'data_abertura' => '2026-01-10', 'status' => 'encerrado'];

        $this->postJson('/api/casos', $dados)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['data_encerramento' => 'validation.data_encerramento.required']);

        $this->postJson('/api/casos', [...$dados, 'data_encerramento' => '2026-02-10'])->assertCreated();
    }

    public function test_criar_caso_em_outro_status_nao_exige_data(): void
    {
        $this->entrarComo('advogado');

        foreach (['aberto', 'em_andamento', 'arquivado'] as $status) {
            $this->postJson('/api/casos', [
                'titulo' => "Caso {$status}",
                'data_abertura' => '2026-01-10',
                'data_encerramento' => null,
                'status' => $status,
            ])->assertCreated();
        }
    }

    public function test_encerrar_caso_sem_data_e_recusado(): void
    {
        $caso = $this->caso();

        foreach ([['status' => 'encerrado'], ['status' => 'encerrado', 'data_encerramento' => null]] as $dados) {
            $this->putJson("/api/casos/{$caso->id}", $dados)
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['data_encerramento' => 'validation.data_encerramento.required']);
        }

        $this->assertSame('em_andamento', $caso->fresh()->status);
    }

    public function test_encerrar_caso_com_data_enviada_ou_ja_salva_e_aceito(): void
    {
        $semData = $this->caso();
        $this->putJson("/api/casos/{$semData->id}", ['status' => 'encerrado', 'data_encerramento' => '2026-02-10'])
            ->assertOk()
            ->assertJsonPath('data_encerramento', '2026-02-10');

        $comData = $this->caso('2026-02-10');
        $this->putJson("/api/casos/{$comData->id}", ['status' => 'encerrado'])->assertOk();
    }

    public function test_limpar_a_data_de_caso_encerrado_e_recusado_mas_reabrir_e_aceito(): void
    {
        $caso = $this->caso('2026-02-10', 'encerrado');

        $this->putJson("/api/casos/{$caso->id}", ['data_encerramento' => null])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['data_encerramento' => 'validation.data_encerramento.required']);

        $this->putJson("/api/casos/{$caso->id}", ['status' => 'aberto', 'data_encerramento' => null])
            ->assertOk()
            ->assertJsonPath('data_encerramento', null);
    }

    public function test_caso_antigo_encerrado_sem_data_continua_editavel(): void
    {
        $caso = $this->caso(null, 'encerrado');

        $this->putJson("/api/casos/{$caso->id}", [
            'titulo' => 'Título corrigido',
            'status' => 'encerrado',
            'data_encerramento' => null,
        ])->assertOk()->assertJsonPath('titulo', 'Título corrigido');
    }
}
