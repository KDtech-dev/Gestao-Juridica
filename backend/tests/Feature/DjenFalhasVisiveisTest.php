<?php

namespace Tests\Feature;

use App\Exceptions\DjenIndisponivelException;
use App\Jobs\SyncDjenRunJob;
use App\Models\Advogado;
use App\Models\Caso;
use App\Models\DjenSyncRun;
use App\Models\Notificacao;
use App\Models\Permission;
use App\Models\User;
use App\Services\DjenService;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;
use Throwable;

class DjenFalhasVisiveisTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    private User $admin;

    private User $outroAdmin;

    private int $processos = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesSeeder::class);
        Carbon::setTestNow('2026-12-17 10:00:00');
        config([
            'services.djen.per_page' => 50,
            'services.djen.page_delay_us' => 0,
            'services.djen.retry_attempts' => 1,
            'services.djen.retry_delay_ms' => 0,
        ]);

        $this->admin = $this->usuarioComPapel('admin');
        $this->outroAdmin = $this->usuarioComPapel('admin');
        $this->usuarioComPapel('admin', ['desativado_em' => now()]);
        $this->usuarioComPapel('advogado');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function execucaoDeCaso(): DjenSyncRun
    {
        $this->processos++;
        $caso = Caso::factory()->aberto()->create(['numero_processo' => sprintf('50%05d-56.2026.8.13.0024', $this->processos)]);

        return DjenSyncRun::query()->create([
            'target_type' => 'caso',
            'target_id' => $caso->id,
            'status' => DjenSyncRun::STATUS_QUEUED,
            'from_date' => '2026-12-14',
        ]);
    }

    private function processar(DjenSyncRun $run): ?Throwable
    {
        $job = new SyncDjenRunJob($run->id);

        try {
            $job->handle(app(DjenService::class));
        } catch (Throwable $erro) {
            $job->failed($erro);

            return $erro;
        }

        return null;
    }

    private function alertas(?User $usuario = null)
    {
        return Notificacao::query()
            ->where('tipo', 'DJEN_SINCRONIZACAO_FALHOU')
            ->when($usuario, fn ($query) => $query->where('usuario_id', $usuario->id))
            ->get();
    }

    public function test_bloqueio_geografico_falha_na_hora_e_avisa_os_admins_ativos(): void
    {
        Http::fake(['*' => Http::response([], 403)]);
        $run = $this->execucaoDeCaso();

        $this->assertNull($this->processar($run));

        $run->refresh();
        $this->assertSame(DjenSyncRun::STATUS_FAILED, $run->status);
        $this->assertSame('geo_block', $run->error_code);
        $this->assertCount(2, $this->alertas());
        $this->assertCount(1, $this->alertas($this->admin));
        $this->assertCount(1, $this->alertas($this->outroAdmin));
        $alerta = $this->alertas($this->admin)->first();
        $this->assertSame('geo_block', $alerta->dados['motivo']);
        $this->assertSame(1, $alerta->dados['quantidade']);
        $this->assertNull($alerta->compromisso_id);
    }

    public function test_falhas_do_mesmo_motivo_no_mesmo_dia_viram_uma_notificacao_com_contagem(): void
    {
        Http::fake(['*' => Http::response([], 403)]);

        $this->processar($this->execucaoDeCaso());
        $this->processar($this->execucaoDeCaso());

        $this->assertCount(1, $this->alertas($this->admin));
        $this->assertSame(2, $this->alertas($this->admin)->first()->dados['quantidade']);

        Carbon::setTestNow('2026-12-18 09:00:00');
        $this->processar($this->execucaoDeCaso());

        $this->assertCount(2, $this->alertas($this->admin));
    }

    public function test_erro_do_servidor_tenta_de_novo_e_so_avisa_na_falha_final(): void
    {
        Http::fake(['*' => Http::response([], 500)]);
        $run = $this->execucaoDeCaso();
        $job = new SyncDjenRunJob($run->id);

        try {
            $job->handle(app(DjenService::class));
            $this->fail('O erro 500 deveria ser relançado para nova tentativa.');
        } catch (DjenIndisponivelException $erro) {
            $this->assertSame(DjenSyncRun::STATUS_RUNNING, $run->fresh()->status);
            $this->assertCount(0, $this->alertas());

            $job->failed($erro);
        }

        $run->refresh();
        $this->assertSame(DjenSyncRun::STATUS_FAILED, $run->status);
        $this->assertSame('http_error', $run->error_code);
        $this->assertSame('http_error', $this->alertas($this->admin)->first()->dados['motivo']);
    }

    public function test_api_fora_do_ar_vira_motivo_indisponivel(): void
    {
        Http::fake(fn () => throw new ConnectionException('Connection refused'));
        $run = $this->execucaoDeCaso();

        $this->assertInstanceOf(ConnectionException::class, $this->processar($run));

        $this->assertSame('unavailable', $run->fresh()->error_code);
        $this->assertSame('unavailable', $this->alertas($this->admin)->first()->dados['motivo']);
    }

    public function test_erro_de_requisicao_nao_e_repetido(): void
    {
        Http::fake(['*' => Http::response([], 400)]);
        $run = $this->execucaoDeCaso();

        $this->assertNull($this->processar($run));

        $this->assertSame('http_error', $run->fresh()->error_code);
        $this->assertCount(1, $this->alertas($this->admin));
    }

    public function test_limite_de_paginas_em_um_dia_avisa_os_admins(): void
    {
        config(['services.djen.per_page' => 1, 'services.djen.max_pages' => 1]);
        Http::fake(['*' => Http::response(['items' => [['id' => 'x', 'numero_processo' => '50012345620268130024', 'texto' => 'a']]], 200)]);
        $run = $this->execucaoDeCaso();

        $this->assertNull($this->processar($run));

        $this->assertSame('page_limit', $run->fresh()->error_code);
        $this->assertSame('page_limit', $this->alertas($this->admin)->first()->dados['motivo']);
    }

    public function test_advogado_removido_registra_o_motivo_sem_avisar(): void
    {
        $user = $this->usuarioComPapel('advogado', ['desativado_em' => now()]);
        $advogado = Advogado::create(['user_id' => $user->id, 'oab_numero' => '123456', 'oab_uf' => 'MG']);
        $run = DjenSyncRun::query()->create([
            'target_type' => 'advogado',
            'target_id' => $advogado->id,
            'status' => DjenSyncRun::STATUS_QUEUED,
            'from_date' => '2026-12-14',
        ]);

        $this->processar($run);

        $this->assertSame('lawyer_removed', $run->fresh()->error_code);
        $this->assertCount(0, $this->alertas());
    }

    public function test_resumo_mostra_a_ultima_concluida_e_as_falhas_recentes(): void
    {
        $caso = Caso::factory()->aberto()->create(['numero_processo' => '5001234-56.2026.8.13.0024']);
        $user = $this->usuarioComPapel('advogado', ['name' => 'Advogada Resumo']);
        $advogado = Advogado::create(['user_id' => $user->id, 'oab_numero' => '123456', 'oab_uf' => 'MG']);
        $base = ['target_type' => 'caso', 'target_id' => $caso->id, 'from_date' => '2026-12-01'];
        DjenSyncRun::query()->create($base + ['status' => DjenSyncRun::STATUS_COMPLETED, 'completed_at' => '2026-12-15 07:05:00', 'checkpoint_at' => '2026-12-15 07:05:00', 'items_created' => 3]);
        DjenSyncRun::query()->create($base + ['status' => DjenSyncRun::STATUS_COMPLETED, 'completed_at' => '2026-12-16 07:05:00', 'checkpoint_at' => '2026-12-16 07:05:00', 'items_created' => 2]);
        DjenSyncRun::query()->create($base + ['status' => DjenSyncRun::STATUS_FAILED, 'completed_at' => '2026-12-17 07:01:00', 'error_code' => 'geo_block']);
        DjenSyncRun::query()->create(['target_type' => 'advogado', 'target_id' => $advogado->id, 'from_date' => '2026-12-01', 'status' => DjenSyncRun::STATUS_FAILED, 'completed_at' => '2026-12-16 13:01:00', 'error_code' => 'http_error']);
        DjenSyncRun::query()->create($base + ['status' => DjenSyncRun::STATUS_FAILED, 'completed_at' => '2026-12-09 07:01:00', 'error_code' => 'unavailable']);
        DjenSyncRun::query()->create($base + ['status' => DjenSyncRun::STATUS_QUEUED]);

        $resposta = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/djen-sync-runs/resumo')
            ->assertOk()
            ->assertJsonPath('data.ultima_concluida.alvo', '5001234-56.2026.8.13.0024')
            ->assertJsonPath('data.ultima_concluida.caso_id', $caso->id)
            ->assertJsonPath('data.ultima_concluida.itens_criados', 2)
            ->assertJsonPath('data.em_andamento', 1)
            ->assertJsonCount(2, 'data.falhas')
            ->assertJsonPath('data.falhas.0.codigo', 'geo_block')
            ->assertJsonPath('data.falhas.1.codigo', 'http_error')
            ->assertJsonPath('data.falhas.1.alvo_tipo', 'advogado')
            ->assertJsonPath('data.falhas.1.alvo', 'Advogada Resumo')
            ->assertJsonPath('data.falhas.1.alvo_detalhe', '123456/MG');

        $this->assertSame(
            Carbon::parse('2026-12-16 07:05:00')->toISOString(),
            $resposta->json('data.ultima_concluida.concluida_em'),
        );
    }

    public function test_resumo_exige_permissao_de_sincronizar(): void
    {
        $semPermissao = $this->usuarioComPapel('funcionario');
        $this->actingAs($semPermissao, 'sanctum')->getJson('/api/djen-sync-runs/resumo')->assertForbidden();

        $comPermissao = $this->usuarioComPapel(null);
        $comPermissao->givePermissionTo(Permission::findOrCreate('djen.sincronizar', 'api'));
        $this->actingAs($comPermissao, 'sanctum')
            ->getJson('/api/djen-sync-runs/resumo')
            ->assertOk()
            ->assertJsonPath('data.ultima_concluida', null)
            ->assertJsonPath('data.falhas', []);
    }

    public function test_notificacao_aparece_na_lista_do_admin(): void
    {
        Http::fake(['*' => Http::response([], 403)]);
        $this->processar($this->execucaoDeCaso());

        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/notificacoes')
            ->assertOk()
            ->assertJsonPath('data.0.tipo', 'DJEN_SINCRONIZACAO_FALHOU')
            ->assertJsonPath('data.0.dados.motivo', 'geo_block');
    }
}
