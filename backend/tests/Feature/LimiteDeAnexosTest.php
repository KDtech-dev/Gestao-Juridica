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
    public function test_dez_anexos_no_tamanho_maximo_sao_aceitos(string $tipo, bool $edicao): void
    {
        $this->enviar($tipo, $edicao, 10)->assertSuccessful();

        $this->assertDatabaseCount('anexos', 10);
    }

    #[DataProvider('envios')]
    public function test_onze_anexos_sao_recusados_sem_gravar_nenhum(string $tipo, bool $edicao): void
    {
        $this->enviar($tipo, $edicao, 11)
            ->assertUnprocessable()
            ->assertJsonPath('errors.anexos.0', 'validation.anexos.max');

        $this->assertDatabaseCount('anexos', 0);
    }

    private function enviar(string $tipo, bool $edicao, int $quantidade)
    {
        $dados = $tipo === 'caso'
            ? ['titulo' => 'Caso', 'data_abertura' => '2026-01-10']
            : ['titulo' => 'Publicação', 'autor' => 'Autor', 'status' => 'rascunho'];
        $rota = $tipo === 'caso' ? '/api/casos' : '/api/publicacoes';

        if ($edicao) {
            $registro = $tipo === 'caso'
                ? Caso::factory()->create(['numero_processo' => null])
                : Publicacao::factory()->create();
            $rota .= '/'.$registro->getKey();
            $dados['_method'] = 'PUT';
        }

        return $this->post($rota, $dados + [
            'anexos' => array_map(
                fn (int $numero) => UploadedFile::fake()->create("anexo-{$numero}.pdf", 10240, 'application/pdf'),
                range(1, $quantidade),
            ),
        ], ['Accept' => 'application/json']);
    }
}
