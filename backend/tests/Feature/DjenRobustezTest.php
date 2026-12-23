<?php

namespace Tests\Feature;

use App\Jobs\SyncDjenRunJob;
use App\Models\Caso;
use App\Models\DjenSyncRun;
use App\Models\Notificacao;
use App\Services\DjenService;
use App\Services\DjenSyncCoordinator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class DjenRobustezTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    private function enfileirar(Caso $caso): array
    {
        return app(DjenSyncCoordinator::class)->enqueue($caso);
    }

    public static function presas(): array
    {
        return [
            'executando há 3 horas' => [DjenSyncRun::STATUS_RUNNING, 3, true],
            'executando há 1 hora' => [DjenSyncRun::STATUS_RUNNING, 1, false],
            'na fila há 25 horas' => [DjenSyncRun::STATUS_QUEUED, 25, true],
            'na fila há 3 horas' => [DjenSyncRun::STATUS_QUEUED, 3, false],
        ];
    }

    #[DataProvider('presas')]
    public function test_sincronizacao_presa_expira_e_avisa(string $status, int $horas, bool $expira): void
    {
        Queue::fake();
        Http::fake();
        $this->usuarioComPapel('admin');
        $caso = Caso::factory()->aberto()->create(['numero_processo' => '5000001-56.2026.8.13.0024']);
        [$antiga] = $this->enfileirar($caso);
        $antiga->timestamps = false;
        $antiga->forceFill(['status' => $status, 'updated_at' => now()->subHours($horas)])->save();

        [$atual, $criada] = $this->enfileirar($caso);

        $this->assertSame($expira, $criada);
        $this->assertSame($expira, $atual->id !== $antiga->id);
        $this->assertSame($expira ? 'expired' : null, $antiga->fresh()->error_code);
        $this->assertSame($expira ? 1 : 0, Notificacao::where('tipo', 'DJEN_SINCRONIZACAO_FALHOU')->count());

        if ($expira) {
            (new SyncDjenRunJob($antiga->id))->handle(app(DjenService::class));
            Http::assertNothingSent();
            $this->assertSame(DjenSyncRun::STATUS_FAILED, $antiga->fresh()->status);
        }
    }
}
