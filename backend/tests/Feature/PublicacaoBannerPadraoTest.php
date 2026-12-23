<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\Permission;
use App\Models\Publicacao;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PublicacaoBannerPadraoTest extends TestCase
{
    use RefreshDatabase;

    private const LEGADO = 'publicacoes/default-publication.png';

    protected function setUp(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('The pdo_sqlite extension is required.');
        }

        parent::setUp();
    }

    public function test_banner_padrao_vem_versionado_no_backend(): void
    {
        $this->assertFileExists(public_path('images/publicacao-default.jpg'));
    }

    public function test_publicacao_sem_imagem_usa_banner_padrao(): void
    {
        $publicacao = $this->criarPublicacao(['imagem_caminho' => null]);

        $this->assertSame(asset('images/publicacao-default.jpg'), $publicacao->imagem_url);
    }

    public function test_caminho_legado_usa_banner_padrao_mesmo_sem_copia_no_storage(): void
    {
        Storage::fake('public');

        $publicacao = $this->criarPublicacao(['imagem_caminho' => self::LEGADO]);

        $this->assertSame(asset('images/publicacao-default.jpg'), $publicacao->imagem_url);
    }

    public function test_trocar_banner_nao_apaga_a_copia_compartilhada_do_banner_legado(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put(self::LEGADO, 'banner compartilhado');

        [$user, $publicacao] = $this->editorComPublicacao(self::LEGADO);

        $this->actingAs($user, 'sanctum')
            ->post("/api/publicacoes/{$publicacao->id}/banner", [
                'imagem' => UploadedFile::fake()->image('novo.jpg', 800, 400),
            ])
            ->assertOk();

        Storage::disk('public')->assertExists(self::LEGADO);
        $this->assertNotSame(self::LEGADO, $publicacao->fresh()->imagem_caminho);
    }

    public function test_excluir_publicacao_nao_apaga_a_copia_compartilhada_do_banner_legado(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put(self::LEGADO, 'banner compartilhado');

        $user = User::factory()->create();
        $user->givePermissionTo(Permission::findOrCreate('publicacoes.excluir', 'api'));
        $publicacao = $this->criarPublicacao(['imagem_caminho' => self::LEGADO, 'user_id' => $user->id]);

        $this->actingAs($user, 'sanctum')
            ->deleteJson("/api/publicacoes/{$publicacao->id}")
            ->assertSuccessful();

        Storage::disk('public')->assertExists(self::LEGADO);
    }

    public function test_trocar_banner_proprio_continua_apagando_o_arquivo_antigo(): void
    {
        Storage::fake('public');
        [$user, $publicacao] = $this->editorComPublicacao(self::LEGADO);
        $antigo = "publicacoes/{$publicacao->id}/banner/antigo.jpg";
        Storage::disk('public')->put($antigo, 'banner antigo');
        $publicacao->update(['imagem_caminho' => $antigo]);

        $this->actingAs($user, 'sanctum')
            ->post("/api/publicacoes/{$publicacao->id}/banner", [
                'imagem' => UploadedFile::fake()->image('novo.jpg', 800, 400),
            ])
            ->assertOk();

        Storage::disk('public')->assertMissing($antigo);
    }

    private function editorComPublicacao(string $caminho): array
    {
        $user = User::factory()->create();
        $user->givePermissionTo(Permission::findOrCreate('publicacoes.editar', 'api'));

        return [$user, $this->criarPublicacao(['imagem_caminho' => $caminho, 'user_id' => $user->id])];
    }

    private function criarPublicacao(array $atributos): Publicacao
    {
        $categoria = Categoria::factory()->create();

        return Publicacao::factory()->create(array_merge([
            'user_id' => User::factory()->create()->id,
            'categoria_id' => $categoria->id,
        ], $atributos));
    }
}
