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

    private function caso(?string $encerramento = null): Caso
    {
        $this->entrarComo('advogado');

        return Caso::factory()->create([
            'numero_processo' => null,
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
}
