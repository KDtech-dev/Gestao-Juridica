<?php

namespace Tests\Feature;

use App\Jobs\SyncDjenRunJob;
use App\Models\Advogado;
use App\Models\Caso;
use App\Models\ComunicacaoDjen;
use App\Models\DjenSyncRun;
use App\Models\User;
use App\Services\DjenService;
use App\Services\DjenSyncCoordinator;
use App\Support\ProfileColors;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class DjenAdvogadoRemovidoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('The pdo_sqlite extension is required.');
        }

        parent::setUp();

        $this->seed(RolesSeeder::class);
        config(['services.djen.sync_enabled' => true]);
    }

    private function advogado(string $oab, int $cor): Advogado
    {
        $user = User::factory()->create(['cor_perfil' => ProfileColors::OPTIONS[$cor]]);
        $user->syncRoles(['advogado']);

        return Advogado::create(['user_id' => $user->id, 'oab_numero' => $oab, 'oab_uf' => 'MG']);
    }

    private function removerUsuarioSemCascata(Advogado $advogado): void
    {
        $remover = fn () => DB::table('advogados')->where('id', $advogado->id)->update(['user_id' => (string) Str::uuid()]);

        if (DB::getDriverName() === 'sqlite') {
            DB::statement('PRAGMA defer_foreign_keys = ON');
            $remover();
        } else {
            Schema::withoutForeignKeyConstraints($remover);
        }

        $this->assertFalse($advogado->fresh()->user()->exists());
    }

    public function test_deleting_a_lawyer_with_cases_is_blocked_and_keeps_cases_and_communications(): void
    {
        $admin = User::factory()->create(['cor_perfil' => ProfileColors::OPTIONS[0]]);
        $admin->syncRoles(['admin']);
        $advogado = $this->advogado('999901', 1);
        $caso = Caso::factory()->create(['advogado_id' => $advogado->user_id, 'numero_processo' => '5001234-56.2026.8.13.0024']);
        $comunicacao = ComunicacaoDjen::create(['djen_id' => 'djen-1', 'caso_id' => $caso->id, 'numero_processo' => $caso->numero_processo]);

        $this->actingAs($admin, 'sanctum')
            ->deleteJson("/api/users/{$advogado->user_id}")
            ->assertUnprocessable()
            ->assertJsonPath('error_code', 'user_has_data');

        $this->assertDatabaseHas('advogados', ['id' => $advogado->id]);
        $this->assertSame($advogado->user_id, $caso->fresh()->advogado_id);
        $this->assertSame($caso->id, $comunicacao->fresh()->caso_id);
    }

    public function test_deleting_a_lawyer_without_linked_data_removes_the_lawyer_profile(): void
    {
        $admin = User::factory()->create(['cor_perfil' => ProfileColors::OPTIONS[0]]);
        $admin->syncRoles(['admin']);
        $advogado = $this->advogado('999901', 1);

        $this->actingAs($admin, 'sanctum')->deleteJson("/api/users/{$advogado->user_id}")->assertSuccessful();

        $this->assertDatabaseMissing('advogados', ['id' => $advogado->id]);
    }

    public function test_scheduled_sync_skips_lawyers_whose_user_no_longer_exists(): void
    {
        Queue::fake();
        $ativo = $this->advogado('999901', 1);
        $orfao = $this->advogado('999902', 2);
        $this->removerUsuarioSemCascata($orfao);

        $this->artisan('djen:sincronizar')->assertSuccessful();

        $alvos = DjenSyncRun::query()->where('target_type', 'advogado')->pluck('target_id')->all();
        $this->assertSame([(string) $ativo->id], $alvos);
    }

    public function test_sync_button_rejects_a_lawyer_whose_user_no_longer_exists(): void
    {
        Queue::fake();
        $admin = User::factory()->create(['cor_perfil' => ProfileColors::OPTIONS[0]]);
        $admin->syncRoles(['admin']);
        $orfao = $this->advogado('999902', 2);
        $this->removerUsuarioSemCascata($orfao);

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/advogados/{$orfao->id}/sincronizar-djen")
            ->assertNotFound();

        $this->assertSame(0, DjenSyncRun::query()->count());
    }

    public function test_queued_run_for_a_removed_lawyer_fails_without_retrying(): void
    {
        Queue::fake();
        $advogado = $this->advogado('999901', 1);
        [$run] = app(DjenSyncCoordinator::class)->enqueue($advogado);

        $advogado->user->delete();

        $service = $this->createMock(DjenService::class);
        $service->expects($this->never())->method('sincronizarAdvogado');
        (new SyncDjenRunJob($run->id))->handle($service);

        $run->refresh();
        $this->assertSame(DjenSyncRun::STATUS_FAILED, $run->status);
        $this->assertSame('Advogado removido antes da sincronização.', $run->last_error);
    }
}
