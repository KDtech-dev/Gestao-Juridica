<?php

namespace Tests\Feature;

use App\Exceptions\DjenPageLimitReachedException;
use App\Jobs\SyncDjenRunJob;
use App\Models\Advogado;
use App\Models\Caso;
use App\Models\ComunicacaoDjen;
use App\Models\DjenSyncRun;
use App\Services\DjenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class DjenLimitePaginasTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    private const NUMERO = '5001234-56.2026.8.13.0024';

    private array $consultas = [];

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-17 10:00:00');
        config([
            'services.djen.per_page' => 2,
            'services.djen.max_pages' => 2,
            'services.djen.page_delay_us' => 0,
            'services.djen.retry_attempts' => 1,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function simularDjen(array $porDia, bool $informaTotal = true): void
    {
        Http::fake(function (Request $request) use ($porDia, $informaTotal) {
            $consulta = $request->data();
            $this->consultas[] = $consulta;
            $inicio = (string) ($consulta['dataDisponibilizacaoInicio'] ?? '0000-00-00');
            $fim = (string) ($consulta['dataDisponibilizacaoFim'] ?? '9999-12-31');
            $porPagina = (int) $consulta['itensPorPagina'];
            $pagina = (int) $consulta['pagina'];

            $itens = collect($porDia)
                ->filter(fn (int $quantidade, string $dia) => $dia >= $inicio && $dia <= $fim)
                ->flatMap(fn (int $quantidade, string $dia) => collect(range(1, $quantidade))->map(fn (int $n) => [
                    'id' => "{$dia}-{$n}",
                    'numero_processo' => self::NUMERO,
                    'siglaTribunal' => 'TJMG',
                    'data_disponibilizacao' => $dia,
                    'texto' => "Comunicação {$dia}-{$n}",
                ]))
                ->values();

            $corpo = ['items' => $itens->slice(($pagina - 1) * $porPagina, $porPagina)->values()->all()];
            if ($informaTotal) {
                $corpo['count'] = $itens->count();
            }

            return Http::response($corpo);
        });
    }

    private function periodoGrande(): array
    {
        return [
            '2026-12-10' => 2,
            '2026-12-11' => 1,
            '2026-12-12' => 2,
            '2026-12-14' => 1,
            '2026-12-15' => 2,
            '2026-12-16' => 1,
            '2026-12-17' => 1,
        ];
    }

    private function rodar(DjenSyncRun $run): DjenSyncRun
    {
        (new SyncDjenRunJob($run->id))->handle(app(DjenService::class));

        return $run->fresh();
    }

    private function execucao(string $tipo, string $alvoId): DjenSyncRun
    {
        return DjenSyncRun::query()->create([
            'target_type' => $tipo,
            'target_id' => $alvoId,
            'status' => DjenSyncRun::STATUS_QUEUED,
            'from_date' => '2026-12-10',
        ]);
    }

    public function test_periodo_acima_do_limite_e_dividido_e_importa_tudo(): void
    {
        $this->simularDjen($this->periodoGrande());
        $caso = Caso::factory()->aberto()->create(['numero_processo' => self::NUMERO]);

        $run = $this->rodar($this->execucao('caso', $caso->id));

        $this->assertSame(DjenSyncRun::STATUS_COMPLETED, $run->status);
        $this->assertSame(10, ComunicacaoDjen::query()->count());
        $this->assertSame(10, $run->items_created);
        $this->assertSame(10, $run->items_processed);
        $this->assertSame(0, $run->items_updated);
        $this->assertTrue(collect($this->consultas)->every(fn (array $c) => (int) $c['pagina'] <= 2));
        $this->assertTrue(collect($this->consultas)->every(fn (array $c) => $c['dataDisponibilizacaoFim'] <= '2026-12-17'));
        $this->assertTrue(collect($this->consultas)->contains(fn (array $c) => $c['dataDisponibilizacaoInicio'] !== '2026-12-10' || $c['dataDisponibilizacaoFim'] !== '2026-12-17'));
    }

    public function test_sem_total_na_resposta_divide_ao_atingir_o_limite(): void
    {
        $this->simularDjen($this->periodoGrande(), informaTotal: false);
        $caso = Caso::factory()->aberto()->create(['numero_processo' => self::NUMERO]);

        $run = $this->rodar($this->execucao('caso', $caso->id));

        $this->assertSame(DjenSyncRun::STATUS_COMPLETED, $run->status);
        $this->assertSame(10, ComunicacaoDjen::query()->count());
        $this->assertSame(10, $run->items_processed);
        $this->assertSame(10, $run->items_created);
    }

    public function test_periodo_dentro_do_limite_nao_divide(): void
    {
        $this->simularDjen(['2026-12-11' => 1, '2026-12-16' => 2]);
        $caso = Caso::factory()->aberto()->create(['numero_processo' => self::NUMERO]);

        $run = $this->rodar($this->execucao('caso', $caso->id));

        $this->assertSame(DjenSyncRun::STATUS_COMPLETED, $run->status);
        $this->assertSame(3, ComunicacaoDjen::query()->count());
        $this->assertSame([['2026-12-10', '2026-12-17']], collect($this->consultas)
            ->map(fn (array $c) => [$c['dataDisponibilizacaoInicio'], $c['dataDisponibilizacaoFim']])->unique()->values()->all());
    }

    public function test_um_unico_dia_acima_do_limite_falha(): void
    {
        $this->simularDjen(['2026-12-12' => 5, '2026-12-15' => 1]);
        $caso = Caso::factory()->aberto()->create(['numero_processo' => self::NUMERO]);

        $run = $this->rodar($this->execucao('caso', $caso->id));

        $this->assertSame(DjenSyncRun::STATUS_FAILED, $run->status);
        $this->assertNull($run->checkpoint_at);
        $this->assertStringContainsString('2026-12-12', $run->last_error);
        $this->assertStringContainsString('DJEN_MAX_PAGES', $run->last_error);
    }

    public function test_um_unico_dia_acima_do_limite_lanca_excecao_no_servico(): void
    {
        $this->simularDjen(['2026-12-17' => 5]);
        $caso = Caso::factory()->aberto()->create(['numero_processo' => self::NUMERO]);

        $this->expectException(DjenPageLimitReachedException::class);

        app(DjenService::class)->sincronizarCaso($caso, Carbon::parse('2026-12-17'));
    }

    public function test_sincronizacao_de_advogado_tambem_divide_o_periodo(): void
    {
        $this->simularDjen($this->periodoGrande());
        $user = $this->usuarioComPapel('advogado');
        $advogado = Advogado::create(['user_id' => $user->id, 'oab_numero' => '123456', 'oab_uf' => 'MG']);

        $run = $this->rodar($this->execucao('advogado', $advogado->id));

        $this->assertSame(DjenSyncRun::STATUS_COMPLETED, $run->status);
        $this->assertSame(10, ComunicacaoDjen::query()->count());
        $this->assertSame(10, $run->items_created);
        $this->assertSame(10, $run->items_processed);
    }
}
