<?php

namespace Tests\Feature;

use App\Jobs\SyncDjenRunJob;
use App\Models\Caso;
use App\Models\ComunicacaoDjen;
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

    public function test_valores_longos_nao_derrubam_a_sincronizacao(): void
    {
        config(['services.djen.page_delay_us' => 0]);
        $caso = Caso::factory()->aberto()->create(['numero_processo' => '5000001-56.2026.8.13.0024']);
        $link = 'https://exemplo.test/'.str_repeat('a', 600);
        Http::fake(['*' => Http::response(['count' => 2, 'items' => [
            [
                'id' => 1,
                'numero_processo' => $caso->numero_processo_limpo,
                'siglaTribunal' => str_repeat('T', 40),
                'nomeOrgao' => str_repeat('ó', 400),
                'tipoComunicacao' => str_repeat('c', 400),
                'status' => 'CANCELADA',
                'motivo_cancelamento' => str_repeat('m', 700),
                'link' => $link,
                'texto' => 'Primeira',
            ],
            ['id' => 2, 'numero_processo' => $caso->numero_processo_limpo, 'status' => 'P', 'texto' => 'Segunda'],
        ]])]);

        $this->assertSame(2, app(DjenService::class)->sincronizarCaso($caso));

        $longa = ComunicacaoDjen::where('djen_id', '1')->sole();
        $this->assertSame('CANCELADA', $longa->status_djen);
        $this->assertSame($link, $longa->link);
        $this->assertSame(700, mb_strlen($longa->motivo_cancelamento));
        $this->assertSame(255, mb_strlen($longa->nome_orgao));
    }
}
