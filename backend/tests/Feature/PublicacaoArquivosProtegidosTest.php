<?php

namespace Tests\Feature;

use App\Models\Anexo;
use App\Models\Categoria;
use App\Models\Publicacao;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class PublicacaoArquivosProtegidosTest extends TestCase
{
    use CriaUsuariosComPapel;
    use RefreshDatabase;

    private function preparar(): User
    {
        Storage::fake('public');
        Storage::fake('local');

        return $this->entrarComo('advogado');
    }

    private function criar(string $status, array $extra = []): Publicacao
    {
        $id = $this->post('/api/publicacoes', [
            'titulo' => 'Titulo',
            'autor' => 'Autor',
            'status' => $status,
            'categoria_id' => Categoria::factory()->create()->id,
            'anexos' => [UploadedFile::fake()->create('peca.pdf', 10, 'application/pdf')],
        ] + $extra)->assertCreated()->json('data.id');

        return Publicacao::findOrFail($id);
    }

    public function test_imagem_de_outra_pessoa_nao_pode_ser_apagada(): void
    {
        $this->preparar();
        $foto = 'avatars/outra-pessoa.jpg';
        Storage::disk('public')->put($foto, 'foto');

        $publicacao = $this->criar('rascunho', ['imagem_caminho' => $foto]);
        $this->assertNull($publicacao->imagem_caminho);

        $publicacao->forceFill(['imagem_caminho' => $foto])->save();
        $this->post("/api/publicacoes/{$publicacao->id}", ['_method' => 'PUT', 'imagem' => UploadedFile::fake()->image('nova.jpg', 40, 40)])->assertOk();
        Storage::disk('public')->assertExists($foto);

        $publicacao->forceFill(['imagem_caminho' => $foto])->save();
        $this->deleteJson("/api/publicacoes/{$publicacao->id}");
        Storage::disk('public')->assertExists($foto);
    }

    public function test_anexo_de_rascunho_so_abre_com_permissao(): void
    {
        $this->preparar();
        $publicacao = $this->criar('rascunho');
        $anexo = $publicacao->anexos()->firstOrFail();

        Storage::disk('public')->assertMissing($anexo->arquivo);
        $this->get("/api/anexos/{$anexo->uuid}/visualizar")->assertOk();
        $this->get("/api/posts/{$publicacao->id}/anexos/{$anexo->uuid}")->assertNotFound();

        $this->entrarComo(null);
        $this->get("/api/anexos/{$anexo->uuid}/visualizar")->assertForbidden();
    }

    public function test_anexo_publicado_abre_no_site_sem_expor_o_caminho(): void
    {
        $this->preparar();
        $publicacao = $this->criar('publicado');
        $anexo = $publicacao->anexos()->firstOrFail();

        $this->get("/api/posts/{$publicacao->id}/anexos/{$anexo->uuid}")->assertOk();
        $this->get("/api/posts/{$publicacao->id}/anexos/{$anexo->uuid}/download")->assertOk();
        $this->assertStringNotContainsString('peca.pdf', $anexo->arquivo);
        $this->assertArrayNotHasKey('arquivo', $this->getJson("/api/posts/{$publicacao->id}")->assertOk()->json('data.anexos.0'));
    }

    public function test_anexo_antigo_no_disco_publico_continua_abrindo_e_pode_ser_movido(): void
    {
        $this->preparar();
        $publicacao = $this->criar('publicado');
        $anexo = $publicacao->anexos()->firstOrFail();
        Storage::disk('public')->put($anexo->arquivo, Storage::disk('local')->get($anexo->arquivo));
        Storage::disk('local')->delete($anexo->arquivo);

        $this->get("/api/posts/{$publicacao->id}/anexos/{$anexo->uuid}")->assertOk();
        $this->artisan('anexos:privatizar')->assertSuccessful();
        Storage::disk('public')->assertExists($anexo->arquivo);

        $this->artisan('anexos:privatizar --apply')->assertSuccessful();
        Storage::disk('public')->assertMissing($anexo->arquivo);
        $this->get("/api/posts/{$publicacao->id}/anexos/{$anexo->uuid}")->assertOk();
    }

    public function test_excluir_a_publicacao_apaga_anexos_e_registros(): void
    {
        $this->preparar();
        $publicacao = $this->criar('publicado');
        $anexo = $publicacao->anexos()->firstOrFail();
        Storage::disk('public')->put("publicacoes/{$publicacao->id}/anexos/antigo.pdf", 'x');

        $this->entrarComo('admin');
        $this->deleteJson("/api/publicacoes/{$publicacao->id}")->assertOk();

        $this->assertSame(0, Anexo::withTrashed()->count());
        Storage::disk('local')->assertMissing($anexo->arquivo);
        Storage::disk('public')->assertMissing("publicacoes/{$publicacao->id}/anexos/antigo.pdf");
        $this->get("/api/posts/{$publicacao->id}/anexos/{$anexo->uuid}")->assertNotFound();
    }

    public function test_limpeza_de_orfaos_simula_por_padrao(): void
    {
        $this->preparar();
        $publicacao = $this->criar('publicado');
        $viva = $publicacao->anexos()->firstOrFail()->arquivo;
        $orfao = 'publicacoes/'.Str::uuid().'/anexos/velho.pdf';
        Storage::disk('public')->put($orfao, 'x');
        Storage::disk('public')->put('publicacoes/default-publication.png', 'x');
        Anexo::create(['descricao' => 'x', 'arquivo' => $orfao, 'nome_arquivo' => 'velho.pdf']);

        $this->artisan('anexos:limpar-orfaos')->assertSuccessful();
        Storage::disk('public')->assertExists($orfao);
        $this->assertSame(2, Anexo::count());

        $this->artisan('anexos:limpar-orfaos --apply')->assertSuccessful();
        Storage::disk('public')->assertMissing($orfao);
        Storage::disk('public')->assertExists('publicacoes/default-publication.png');
        Storage::disk('local')->assertExists($viva);
        $this->assertSame(1, Anexo::count());
    }
}
