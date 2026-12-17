<?php

namespace Tests\Feature;

use App\Jobs\SyncDjenRunJob;
use App\Models\Caso;
use App\Models\DjenSyncRun;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class DjenSincronizarCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('The pdo_sqlite extension is required.');
        }

        parent::setUp();

        Queue::fake();
        Caso::factory()->create(['numero_processo' => '5001234-56.2026.8.13.0024', 'status' => 'aberto']);
    }

    public function test_disabled_sync_enqueues_nothing(): void
    {
        config(['services.djen.sync_enabled' => false]);

        $this->artisan('djen:sincronizar')
            ->expectsOutputToContain('DJEN_SYNC_ENABLED=false')
            ->assertSuccessful();

        Queue::assertNothingPushed();
        $this->assertSame(0, DjenSyncRun::query()->count());
    }

    public function test_enabled_sync_enqueues_open_cases(): void
    {
        config(['services.djen.sync_enabled' => true]);

        $this->artisan('djen:sincronizar')->assertSuccessful();

        Queue::assertPushed(SyncDjenRunJob::class);
        $this->assertSame(1, DjenSyncRun::query()->where('target_type', 'caso')->count());
    }

    public function test_sincroniza_casos_que_nao_estao_encerrados_nem_arquivados(): void
    {
        config(['services.djen.sync_enabled' => true]);
        $andamento = Caso::factory()->create(['numero_processo' => '5002222-56.2026.8.13.0024', 'status' => 'em_andamento']);
        Caso::factory()->create(['numero_processo' => '5003333-56.2026.8.13.0024', 'status' => 'encerrado']);
        Caso::factory()->create(['numero_processo' => '5004444-56.2026.8.13.0024', 'status' => 'arquivado']);
        Caso::factory()->create(['numero_processo' => null, 'status' => 'em_andamento']);

        $this->artisan('djen:sincronizar')->assertSuccessful();

        $sincronizados = DjenSyncRun::query()->where('target_type', 'caso')->pluck('target_id');
        $this->assertCount(2, $sincronizados);
        $this->assertContains($andamento->id, $sincronizados);
        $this->assertEqualsCanonicalizing(
            ['aberto', 'em_andamento'],
            Caso::query()->whereIn('id', $sincronizados)->pluck('status')->all(),
        );
    }
}
