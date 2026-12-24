<?php

namespace Tests\Feature;

use App\Models\Caso;
use App\Models\Compromisso;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class EntradasValidadasTest extends TestCase
{
    use CriaUsuariosComPapel;
    use RefreshDatabase;

    private function compromisso(array $dados)
    {
        return $this->postJson('/api/compromissos', ['titulo' => 'Reunião', 'tipo' => 'REUNIAO'] + $dados);
    }

    #[DataProvider('horasInvalidas')]
    public function test_hora_invalida_e_recusada(mixed $hora): void
    {
        $this->entrarComo('admin');

        $this->compromisso(['data' => now()->addDay()->toDateString(), 'hora' => $hora])->assertUnprocessable()->assertJsonValidationErrors('hora');
        $this->assertSame(0, Compromisso::count());
    }

    public static function horasInvalidas(): array
    {
        return ['fora da faixa' => ['99:99'], 'texto' => ['banana'], 'lista' => [['10:00']]];
    }

    public function test_starts_at_invalido_responde_422(): void
    {
        $this->entrarComo('admin');

        $this->compromisso(['starts_at' => 'lixo'])->assertUnprocessable()->assertJsonValidationErrors('starts_at');
        $this->compromisso(['starts_at' => ['x']])->assertUnprocessable();
    }

    public function test_starts_at_com_fuso_e_convertido(): void
    {
        $this->entrarComo('admin');
        $dia = now()->addDays(3);

        $this->compromisso(['starts_at' => $dia->toDateString().'T01:30:00Z'])->assertSuccessful();

        $salvo = Compromisso::firstOrFail();
        $this->assertSame($dia->copy()->subDay()->toDateString(), $salvo->data->toDateString());
        $this->assertStringStartsWith('22:30', $salvo->hora);
    }

    public function test_numero_de_processo_exige_digito_correto(): void
    {
        $this->entrarComo('admin');
        $dados = fn (string $numero) => ['titulo' => 'Caso', 'data_abertura' => '2026-01-10', 'numero_processo' => $numero];

        foreach (['123', '0001234-57.2026.8.13.0001'] as $numero) {
            $this->postJson('/api/casos', $dados($numero))->assertUnprocessable()->assertJsonValidationErrors(['numero_processo' => 'validation.numero_processo.invalid']);
        }
        $this->postJson('/api/casos', $dados('0710802-55.2018.8.02.0001'))->assertCreated();
    }

    public function test_numero_antigo_fora_do_padrao_pode_ser_mantido_na_edicao(): void
    {
        $this->entrarComo('admin');
        $caso = Caso::factory()->create(['numero_processo' => '123']);

        $this->putJson("/api/casos/{$caso->id}", ['titulo' => 'Outro', 'numero_processo' => '123'])->assertOk();
        $this->putJson("/api/casos/{$caso->id}", ['numero_processo' => '124'])->assertUnprocessable();
    }

    public function test_imagem_grande_demais_e_recusada(): void
    {
        $this->entrarComo('admin');
        $arquivo = UploadedFile::fake()->image('faixa.png', 5001, 2);

        $this->post('/api/clientes', ['name' => 'X', 'cpf_cnpj' => '11144477735', 'email' => 'x@example.test', 'foto_perfil' => $arquivo], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors(['foto_perfil' => 'validation.imagem.dimensions']);
    }
}
