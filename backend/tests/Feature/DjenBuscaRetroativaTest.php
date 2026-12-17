<?php

namespace Tests\Feature;

use App\Models\Advogado;
use App\Models\Caso;
use App\Models\DjenSyncRun;
use App\Services\DjenSyncCoordinator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class DjenBuscaRetroativaTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    private const NUMERO = '5001234-56.2026.8.13.0024';

    private const NUMERO_LIMPO = '50012345620268130024';

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Carbon::setTestNow('2026-12-17 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function caso(string $numero = self::NUMERO): Caso
    {
        return Caso::factory()->aberto()->create(['numero_processo' => $numero]);
    }

    private function advogado(string $oab = '123456', string $uf = 'MG'): Advogado
    {
        $user = $this->usuarioComPapel('advogado');

        return Advogado::create(['user_id' => $user->id, 'oab_numero' => $oab, 'oab_uf' => $uf]);
    }

    private function concluida(string $tipo, string $id, ?string $chave, string $checkpoint = '2026-12-16 08:00:00'): DjenSyncRun
    {
        return DjenSyncRun::query()->create([
            'target_type' => $tipo,
            'target_id' => $id,
            'target_key' => $chave,
            'status' => DjenSyncRun::STATUS_COMPLETED,
            'from_date' => '2026-12-10',
            'checkpoint_at' => $checkpoint,
            'completed_at' => $checkpoint,
        ]);
    }

    private function enfileirar($alvo): DjenSyncRun
    {
        [$run] = app(DjenSyncCoordinator::class)->enqueue($alvo);

        return $run;
    }

    public function test_primeira_sincronizacao_de_caso_busca_os_dias_retroativos(): void
    {
        $run = $this->enfileirar($this->caso());

        $this->assertSame('2026-10-18', $run->from_date->toDateString());
        $this->assertSame(self::NUMERO_LIMPO, $run->target_key);
    }

    public function test_dias_retroativos_seguem_a_configuracao(): void
    {
        config(['services.djen.backfill_days' => 30]);

        $this->assertSame('2026-11-17', $this->enfileirar($this->caso())->from_date->toDateString());
    }

    public function test_sincronizacao_seguinte_do_mesmo_numero_e_incremental(): void
    {
        $caso = $this->caso();
        $this->concluida('caso', $caso->id, self::NUMERO_LIMPO);

        $this->assertSame('2026-12-13', $this->enfileirar($caso)->from_date->toDateString());
    }

    public function test_sincronizacao_antiga_sem_chave_continua_valendo_como_ponto_de_partida(): void
    {
        $caso = $this->caso();
        $this->concluida('caso', $caso->id, null);

        $this->assertSame('2026-12-13', $this->enfileirar($caso)->from_date->toDateString());
    }

    public function test_trocar_o_numero_do_processo_volta_a_busca_retroativa(): void
    {
        $caso = $this->caso();
        $this->concluida('caso', $caso->id, self::NUMERO_LIMPO);

        $caso->update(['numero_processo' => '5009999-99.2026.8.13.0024']);

        $run = $this->enfileirar($caso);
        $this->assertSame('2026-10-18', $run->from_date->toDateString());
        $this->assertSame('50099999920268130024', $run->target_key);
    }

    public function test_trocar_o_numero_depois_de_sincronizacao_antiga_sem_chave_volta_a_busca_retroativa(): void
    {
        $caso = $this->caso();
        $antiga = $this->concluida('caso', $caso->id, null);

        $caso->update(['numero_processo' => '5009999-99.2026.8.13.0024']);

        $this->assertSame(self::NUMERO_LIMPO, $antiga->fresh()->target_key);
        $this->assertSame('2026-10-18', $this->enfileirar($caso)->from_date->toDateString());
    }

    public function test_primeira_sincronizacao_de_advogado_e_troca_de_oab_buscam_os_dias_retroativos(): void
    {
        $advogado = $this->advogado();

        $primeira = $this->enfileirar($advogado);
        $this->assertSame('2026-10-18', $primeira->from_date->toDateString());
        $this->assertSame('123456/MG', $primeira->target_key);

        $primeira->forceFill([
            'status' => DjenSyncRun::STATUS_COMPLETED,
            'checkpoint_at' => '2026-12-16 08:00:00',
            'completed_at' => '2026-12-16 08:00:00',
        ])->save();
        $this->assertSame('2026-12-13', $this->enfileirar($advogado)->from_date->toDateString());

        DjenSyncRun::query()->where('status', DjenSyncRun::STATUS_QUEUED)->update(['status' => DjenSyncRun::STATUS_COMPLETED, 'checkpoint_at' => '2026-12-16 08:00:00']);
        $advogado->update(['oab_uf' => 'SP']);

        $run = $this->enfileirar($advogado);
        $this->assertSame('2026-10-18', $run->from_date->toDateString());
        $this->assertSame('123456/SP', $run->target_key);
    }

    public function test_troca_de_oab_depois_de_sincronizacao_antiga_sem_chave_volta_a_busca_retroativa(): void
    {
        $advogado = $this->advogado();
        $antiga = $this->concluida('advogado', $advogado->id, null);

        $advogado->update(['oab_numero' => '654321']);

        $this->assertSame('123456/MG', $antiga->fresh()->target_key);
        $this->assertSame('2026-10-18', $this->enfileirar($advogado)->from_date->toDateString());
    }

    public function test_comando_retroativo_ignora_o_ponto_de_partida_uma_vez(): void
    {
        config(['services.djen.sync_enabled' => true]);
        $caso = $this->caso();
        $advogado = $this->advogado();
        $this->concluida('caso', $caso->id, self::NUMERO_LIMPO);
        $this->concluida('advogado', $advogado->id, '123456/MG');

        $this->artisan('djen:sincronizar', ['--retroativo' => true])->assertSuccessful();

        $novas = DjenSyncRun::query()->where('status', DjenSyncRun::STATUS_QUEUED)->get();
        $this->assertCount(2, $novas);
        $this->assertSame(['2026-10-18'], $novas->map(fn (DjenSyncRun $run) => $run->from_date->toDateString())->unique()->values()->all());

        DjenSyncRun::query()->where('status', DjenSyncRun::STATUS_QUEUED)->delete();
        $this->artisan('djen:sincronizar')->assertSuccessful();

        $this->assertSame(['2026-12-13'], DjenSyncRun::query()->where('status', DjenSyncRun::STATUS_QUEUED)->get()
            ->map(fn (DjenSyncRun $run) => $run->from_date->toDateString())->unique()->values()->all());
    }
}
