<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Caso;
use App\Models\Compromisso;
use App\Models\ComunicacaoDjen;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class AuditoriaEventosSensiveisTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    public function test_login_recusado_e_registrado_sem_o_que_foi_digitado(): void
    {
        $user = $this->usuarioComPapel('funcionario');

        $this->postJson('/api/auth/login', ['identifier' => $user->email, 'password' => 'errada-123'])->assertUnprocessable();
        $this->postJson('/api/auth/login', ['identifier' => 'ninguem@example.test', 'password' => 'errada-123'])->assertUnprocessable();

        $logs = ActivityLog::where('event', 'sign_in_failed')->orderBy('id')->get();
        $this->assertSame([$user->id, null], $logs->pluck('subject_id')->all());
        $this->assertSame([null, null], $logs->pluck('actor_id')->all());
        $this->assertStringNotContainsString('errada-123', $logs->toJson());
        $this->assertStringNotContainsString('ninguem@example.test', $logs->toJson());

        $this->entrarComo('admin');
        $this->getJson('/api/activity-logs?event=sign_in_failed')->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_acesso_a_anexos_e_registrado(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('compromissos/b.pdf', 'b');
        $admin = $this->entrarComo('admin');
        $caso = Caso::factory()->create();
        $caminho = "casos/{$caso->id}/anexos/a.pdf";
        Storage::disk('local')->put($caminho, 'a');
        $anexo = $caso->anexos()->create(['nome_arquivo' => 'a.pdf', 'arquivo' => $caminho]);
        $compromisso = Compromisso::factory()->create(['user_id' => $admin->id, 'anexo' => 'compromissos/b.pdf']);

        $this->get("/api/casos/{$caso->id}/anexos/{$anexo->uuid}")->assertOk();
        $this->get("/api/anexos/{$anexo->uuid}/download")->assertOk();
        $this->get("/api/compromissos/{$compromisso->id}/anexo/download")->assertOk();

        $this->assertSame(
            [['attachment_viewed', 'cases'], ['attachment_downloaded', 'cases'], ['attachment_downloaded', 'appointments']],
            ActivityLog::where('event', 'like', 'attachment_%')->orderBy('id')->get()
                ->map(fn ($log) => [$log->event, $log->module])->all(),
        );
    }

    public function test_vinculo_do_djen_e_registrado(): void
    {
        $this->entrarComo('admin');
        $caso = Caso::factory()->create();
        $comunicacao = ComunicacaoDjen::create(['djen_id' => '1', 'numero_processo' => '50000015620268130024']);

        $this->postJson("/api/comunicacoes-djen/{$comunicacao->id}/vincular", ['caso_id' => $caso->id])->assertOk();

        $this->assertSame($caso->id, ActivityLog::where('event', 'djen_linked')->sole()->details['caso_id']);
    }

    public function test_retencao_so_apaga_com_prazo_definido(): void
    {
        $this->travel(-400)->days();
        $this->entrarComo('admin');
        Caso::factory()->create();
        $this->travelBack();
        $antes = ActivityLog::count();
        $this->assertGreaterThan(0, $antes);

        config(['auditoria.retencao_dias' => null]);
        $this->artisan('auditoria:limpar')->assertSuccessful();
        $this->assertSame($antes, ActivityLog::count());

        config(['auditoria.retencao_dias' => 365]);
        $this->artisan('auditoria:limpar')->assertSuccessful();
        $this->assertSame(0, ActivityLog::count());
    }
}
