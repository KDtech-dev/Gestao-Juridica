<?php

namespace Tests\Feature;

use App\Models\Caso;
use App\Models\Permission;
use App\Models\Publicacao;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LimiteDeAnexosTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');

        $user = User::factory()->create();
        foreach (['casos.criar', 'casos.editar', 'publicacoes.criar', 'publicacoes.editar'] as $permissao) {
            $user->givePermissionTo(Permission::findOrCreate($permissao, 'api'));
        }
        $this->actingAs($user, 'sanctum');
    }

    public static function envios(): array
    {
        return [
            'novo caso' => ['caso', false],
            'edição de caso' => ['caso', true],
            'nova publicação' => ['publicacao', false],
            'edição de publicação' => ['publicacao', true],
        ];
    }

    #[DataProvider('envios')]
    public function test_dez_anexos_dentro_do_total_sao_aceitos(string $tipo, bool $edicao): void
    {
        $this->enviar($tipo, $edicao, [...array_fill(0, 9, 10240), 613])->assertSuccessful();

        $this->assertDatabaseCount('anexos', 10);
    }

    #[DataProvider('envios')]
    public function test_envio_acima_de_95_mb_e_recusado_sem_gravar_nenhum(string $tipo, bool $edicao): void
    {
        $this->enviar($tipo, $edicao, [...array_fill(0, 9, 10240), 614])
            ->assertUnprocessable()
            ->assertJsonPath('errors.anexos.0', 'validation.anexos.tamanho_total');

        $this->assertDatabaseCount('anexos', 0);
    }

    #[DataProvider('edicoes')]
    public function test_imagem_da_publicacao_entra_no_total(bool $edicao): void
    {
        $imagem = UploadedFile::fake()->image('capa.jpg')->size(614);

        $this->enviar('publicacao', $edicao, array_fill(0, 9, 10240), ['imagem' => $imagem])
            ->assertUnprocessable()
            ->assertJsonPath('errors.anexos.0', 'validation.anexos.tamanho_total');

        $this->assertDatabaseCount('anexos', 0);
    }

    public static function edicoes(): array
    {
        return ['nova publicação' => [false], 'edição de publicação' => [true]];
    }

    #[DataProvider('envios')]
    public function test_onze_anexos_sao_recusados_sem_gravar_nenhum(string $tipo, bool $edicao): void
    {
        $this->enviar($tipo, $edicao, array_fill(0, 11, 100))
            ->assertUnprocessable()
            ->assertJsonPath('errors.anexos.0', 'validation.anexos.max');

        $this->assertDatabaseCount('anexos', 0);
    }

    private function enviar(string $tipo, bool $edicao, array $tamanhosEmKb, array $extras = [])
    {
        $dados = $tipo === 'caso'
            ? ['titulo' => 'Caso', 'data_abertura' => '2026-01-10']
            : ['titulo' => 'Publicação', 'autor' => 'Autor', 'status' => 'rascunho'];
        $rota = $tipo === 'caso' ? '/api/casos' : '/api/publicacoes';

        if ($edicao) {
            $registro = $tipo === 'caso'
                ? Caso::factory()->aberto()->create(['numero_processo' => null])
                : Publicacao::factory()->create();
            $rota .= '/'.$registro->getKey();
            $dados['_method'] = 'PUT';
        }

        return $this->post($rota, $dados + $extras + [
            'anexos' => array_map(
                fn (int $numero, int $tamanho) => UploadedFile::fake()->create("anexo-{$numero}.pdf", $tamanho, 'application/pdf'),
                array_keys($tamanhosEmKb),
                $tamanhosEmKb,
            ),
        ], ['Accept' => 'application/json']);
    }
}
