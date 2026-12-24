<?php

namespace Tests\Feature;

use App\Models\Anexo;
use App\Models\Caso;
use App\Models\Compromisso;
use App\Models\Publicacao;
use App\Models\User;
use App\Services\CasoService;
use App\Services\CompromissoService;
use App\Services\NotificacaoService;
use App\Services\PublicacaoService;
use App\Services\UserService;
use App\Support\TransacaoComArquivos;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class ArquivosETransacaoTest extends TestCase
{
    use CriaUsuariosComPapel {
        setUp as prepararPapeis;
    }
    use RefreshDatabase;

    protected function setUp(): void
    {
        $this->prepararPapeis();
        Storage::fake('local');
        Storage::fake('public');
    }

    private function falhar(Closure $operacao): void
    {
        try {
            $operacao();
        } catch (RuntimeException $exception) {
            $this->assertSame('falha simulada', $exception->getMessage());

            return;
        }

        $this->fail('A operação deveria ter falhado.');
    }

    private function erro(): Closure
    {
        return fn () => throw new RuntimeException('falha simulada');
    }

    private function compromissoComAnexo(): Compromisso
    {
        $user = $this->entrarComo('funcionario');
        Storage::disk('local')->put('compromissos/antigo.pdf', 'antigo');

        return Compromisso::factory()->create(['user_id' => $user->id, 'anexo' => 'compromissos/antigo.pdf']);
    }

    private function notificacoesComFalha(): void
    {
        $this->mock(NotificacaoService::class, fn ($mock) => $mock
            ->shouldReceive('registrarCompromissoCriado', 'sincronizarCompromissoAtualizado')
            ->andThrow(new RuntimeException('falha simulada')));
    }

    public function test_compromisso_que_falha_ao_salvar_preserva_o_anexo_e_nao_deixa_o_novo(): void
    {
        $compromisso = $this->compromissoComAnexo();
        $this->notificacoesComFalha();

        $this->falhar(fn () => app(CompromissoService::class)->atualizar($compromisso, [
            'titulo' => 'Alterado',
            'anexo' => UploadedFile::fake()->create('novo.pdf', 1),
        ]));

        $this->assertSame(['compromissos/antigo.pdf'], Storage::disk('local')->allFiles());
        $this->assertSame('compromissos/antigo.pdf', $compromisso->fresh()->anexo);
        $this->assertNotSame('Alterado', $compromisso->fresh()->titulo);
    }

    public function test_compromisso_que_falha_ao_criar_nao_deixa_registro_nem_arquivo(): void
    {
        $this->entrarComo('funcionario');
        $this->notificacoesComFalha();

        $this->falhar(fn () => app(CompromissoService::class)->criar([
            'anexo' => UploadedFile::fake()->create('novo.pdf', 1),
        ] + Compromisso::factory()->raw()));

        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame(0, Compromisso::count());
    }

    public function test_compromisso_que_falha_ao_excluir_preserva_o_anexo(): void
    {
        $compromisso = $this->compromissoComAnexo();
        Compromisso::deleting($this->erro());

        $this->falhar(fn () => app(CompromissoService::class)->deletar($compromisso));

        Storage::disk('local')->assertExists('compromissos/antigo.pdf');
        $this->assertModelExists($compromisso);
    }

    public function test_troca_de_anexo_com_sucesso_apaga_o_antigo(): void
    {
        $compromisso = $this->compromissoComAnexo();

        $novo = app(CompromissoService::class)->atualizar($compromisso, [
            'anexo' => UploadedFile::fake()->create('novo.pdf', 1),
        ])->anexo;

        $this->assertSame([$novo], Storage::disk('local')->allFiles());
    }

    public function test_caso_que_falha_preserva_o_anexo_removido_e_nao_deixa_o_novo(): void
    {
        $this->entrarComo('admin');
        $caso = Caso::factory()->create();
        Storage::disk('local')->put('casos/antigo.pdf', 'antigo');
        $anexo = $caso->anexos()->create(['nome_arquivo' => 'antigo.pdf', 'arquivo' => 'casos/antigo.pdf']);
        Anexo::deleted($this->erro());

        $this->falhar(fn () => app(CasoService::class)->updateCaso($caso, [
            'anexos' => [UploadedFile::fake()->create('novo.pdf', 1)],
            'anexos_remover' => [$anexo->uuid],
        ]));

        $this->assertSame(['casos/antigo.pdf'], Storage::disk('local')->allFiles());
        $this->assertSame(1, $caso->anexos()->count());
    }

    public function test_publicacao_que_falha_preserva_o_banner_e_o_texto(): void
    {
        $user = $this->entrarComo('admin');
        $publicacao = Publicacao::factory()->create(['user_id' => $user->id, 'titulo' => 'Original']);
        $antigo = "publicacoes/{$publicacao->id}/banner/antigo.jpg";
        Storage::disk('public')->put($antigo, 'antigo');
        $publicacao->update(['imagem_caminho' => $antigo]);
        Anexo::created($this->erro());

        $this->falhar(fn () => app(PublicacaoService::class)->updatePublicacao($publicacao->id, [
            'titulo' => 'Alterado',
            'imagem' => UploadedFile::fake()->image('novo.jpg', 20, 20),
            'anexos' => [UploadedFile::fake()->create('novo.pdf', 1)],
        ]));

        $this->assertSame([$antigo], Storage::disk('public')->allFiles());
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame('Original', $publicacao->fresh()->titulo);
    }

    public function test_foto_que_falha_preserva_a_anterior(): void
    {
        $user = $this->entrarComo('funcionario', ['foto_perfil' => 'usuarios/antiga.jpg']);
        Storage::disk('public')->put('usuarios/antiga.jpg', 'antiga');
        User::updating($this->erro());

        $this->falhar(fn () => app(UserService::class)->atualizarFotoPerfil($user, UploadedFile::fake()->image('nova.jpg', 20, 20)));
        $this->falhar(fn () => app(UserService::class)->removerFotoPerfil($user->fresh()));

        $this->assertSame(['usuarios/antiga.jpg'], Storage::disk('public')->allFiles());
    }

    public function test_erro_depois_de_confirmar_nao_apaga_o_arquivo_gravado(): void
    {
        $this->falhar(fn () => TransacaoComArquivos::executar(function (TransacaoComArquivos $arquivos): void {
            $arquivos->guardar(UploadedFile::fake()->create('novo.pdf', 1), 'casos', 'local');
            DB::afterCommit($this->erro());
        }));

        $this->assertCount(1, Storage::disk('local')->allFiles());
    }
}
