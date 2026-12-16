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
}
