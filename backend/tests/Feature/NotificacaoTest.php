<?php

namespace Tests\Feature;

use App\Models\Compromisso;
use App\Models\Notificacao;
use App\Models\User;
use App\Services\NotificacaoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class NotificacaoTest extends TestCase
{
    use CriaUsuariosComPapel;
    use RefreshDatabase;

    private function notificacao(User $user, array $atributos = []): Notificacao
    {
        return Notificacao::create(array_merge([
            'usuario_id' => $user->id,
            'tipo' => 'AVISO',
            'titulo' => 'Aviso',
            'mensagem' => 'Mensagem de teste',
            'dados' => [],
        ], $atributos));
    }

    public function test_sem_autenticacao_recebe_401(): void
    {
        $this->getJson('/api/notificacoes')->assertUnauthorized();
        $this->patchJson('/api/notificacoes/lidas')->assertUnauthorized();
    }

    public function test_lista_so_as_notificacoes_do_usuario_e_ignora_compromisso_criado(): void
    {
        $user = $this->entrarComo('funcionario');
        $outro = $this->usuarioComPapel('advogado');
        $minha = $this->notificacao($user);
        $this->notificacao($user, ['tipo' => 'COMPROMISSO_CRIADO']);
        $this->notificacao($outro);

        $ids = collect($this->getJson('/api/notificacoes')->assertOk()->json('data'))->pluck('id');

        $this->assertSame([$minha->id], $ids->all());
    }

    public function test_compromisso_de_hoje_gera_lembrete_para_o_responsavel(): void
    {
        $user = $this->entrarComo('advogado');
        $compromisso = Compromisso::factory()->create([
            'user_id' => $user->id,
            'data' => now()->toDateString(),
            'hora' => '23:59',
            'status' => 'PENDENTE',
        ]);
        Compromisso::factory()->create([
            'user_id' => $this->usuarioComPapel('funcionario')->id,
            'data' => now()->toDateString(),
            'status' => 'PENDENTE',
        ]);

        app(NotificacaoService::class)->sincronizarLembretesCompromissos($user);

        $this->getJson('/api/notificacoes')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.tipo', 'COMPROMISSO_HOJE')
            ->assertJsonPath('data.0.compromisso_id', $compromisso->id);

        $this->getJson('/api/notificacoes')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_marca_a_propria_notificacao_como_lida(): void
    {
        $user = $this->entrarComo('funcionario');
        $notificacao = $this->notificacao($user);

        $this->patchJson("/api/notificacoes/{$notificacao->id}/lida")
            ->assertOk()
            ->assertJsonPath('data.id', $notificacao->id);

        $this->assertNotNull($notificacao->fresh()->lida_em);
    }

    public function test_nao_marca_notificacao_de_outro_usuario(): void
    {
        $this->entrarComo('funcionario');
        $alheia = $this->notificacao($this->usuarioComPapel('advogado'));

        $this->patchJson("/api/notificacoes/{$alheia->id}/lida")->assertForbidden();

        $this->assertNull($alheia->fresh()->lida_em);
    }

    public function test_marcar_todas_como_lidas_afeta_so_o_usuario(): void
    {
        $user = $this->entrarComo('funcionario');
        $minhas = [$this->notificacao($user), $this->notificacao($user)];
        $alheia = $this->notificacao($this->usuarioComPapel('advogado'));

        $this->patchJson('/api/notificacoes/lidas')->assertOk();

        foreach ($minhas as $notificacao) {
            $this->assertNotNull($notificacao->fresh()->lida_em);
        }
        $this->assertNull($alheia->fresh()->lida_em);
    }

    public function test_limpar_por_ids_nao_afeta_notificacao_de_outro_usuario(): void
    {
        $user = $this->entrarComo('funcionario');
        $minha = $this->notificacao($user);
        $mantida = $this->notificacao($user);
        $alheia = $this->notificacao($this->usuarioComPapel('advogado'));

        $this->deleteJson('/api/notificacoes', ['ids' => [$minha->id, $alheia->id]])->assertOk();

        $this->getJson('/api/notificacoes')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $mantida->id);
        $this->assertNotNull($minha->fresh()->descartada_em);
        $this->assertNull($mantida->fresh()->descartada_em);
        $this->assertNull($alheia->fresh()->descartada_em);
    }

    public function test_limpar_sem_ids_limpa_todas_do_usuario(): void
    {
        $user = $this->entrarComo('funcionario');
        $this->notificacao($user);
        $this->notificacao($user);
        $alheia = $this->notificacao($this->usuarioComPapel('advogado'));

        $this->deleteJson('/api/notificacoes')->assertOk();

        $this->getJson('/api/notificacoes')->assertOk()->assertJsonCount(0, 'data');
        $this->assertSame(0, Notificacao::where('usuario_id', $user->id)->whereNull('descartada_em')->count());
        $this->assertNull($alheia->fresh()->descartada_em);
    }

    public function test_notificacao_inexistente_retorna_404(): void
    {
        $this->entrarComo('funcionario');

        $this->patchJson('/api/notificacoes/01a00000-0000-7000-8000-000000000000/lida')->assertNotFound();
    }
}
