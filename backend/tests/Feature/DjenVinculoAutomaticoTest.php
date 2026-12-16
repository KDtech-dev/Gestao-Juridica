<?php

namespace Tests\Feature;

use App\Models\Advogado;
use App\Models\Caso;
use App\Models\ComunicacaoDjen;
use App\Models\User;
use App\Services\DjenService;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DjenVinculoAutomaticoTest extends TestCase
{
    use RefreshDatabase;

    private const NUMERO = '50012345620268130024';

    private const NUMERO_FORMATADO = '5001234-56.2026.8.13.0024';

    private User $usuario;

    protected function setUp(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('The pdo_sqlite extension is required.');
        }

        parent::setUp();

        $this->seed(RolesSeeder::class);
        $this->usuario = User::factory()->create();
        $this->usuario->syncRoles(['advogado']);
        $this->actingAs($this->usuario, 'sanctum');
    }

    private function comunicacaoSolta(string $djenId, string $numero = self::NUMERO): ComunicacaoDjen
    {
        return ComunicacaoDjen::query()->create([
            'djen_id' => $djenId,
            'numero_processo' => $numero,
            'sigla_tribunal' => 'TJMG',
            'texto' => 'Intimação de teste',
            'data_disponibilizacao' => '2026-12-10',
        ]);
    }

    public function test_creating_a_case_links_communications_that_arrived_before_it(): void
    {
        $antes = $this->comunicacaoSolta('antes-1');
        $lixeira = $this->comunicacaoSolta('antes-lixeira');
        $lixeira->delete();
        $outroNumero = $this->comunicacaoSolta('outro', '50099999920268130024');

        $casoId = $this->postJson('/api/casos', [
            'titulo' => 'Caso novo',
            'numero_processo' => self::NUMERO_FORMATADO,
            'data_abertura' => '2026-12-01',
        ])->assertSuccessful()->json('data.id');

        $this->assertNotNull($casoId);
        $this->assertSame($casoId, $antes->fresh()->caso_id);
        $this->assertSame($casoId, ComunicacaoDjen::withTrashed()->find($lixeira->id)->caso_id);
        $this->assertNull($outroNumero->fresh()->caso_id);
    }

    public function test_correcting_the_case_number_links_communications_with_the_new_number(): void
    {
        $caso = Caso::factory()->create(['numero_processo' => '5009999-99.2026.8.13.0024', 'status' => 'aberto']);
        $comunicacao = $this->comunicacaoSolta('corrigido-1');

        $this->putJson("/api/casos/{$caso->id}", [
            'titulo' => $caso->titulo,
            'numero_processo' => self::NUMERO_FORMATADO,
            'data_abertura' => '2026-12-01',
        ])->assertSuccessful();

        $this->assertSame(self::NUMERO, $caso->fresh()->numero_processo_limpo);
        $this->assertSame($caso->id, $comunicacao->fresh()->caso_id);
    }

    public function test_communication_already_linked_to_another_case_is_not_taken(): void
    {
        $outroCaso = Caso::factory()->create(['numero_processo' => null]);
        $comunicacao = $this->comunicacaoSolta('manual-1');
        $comunicacao->update(['caso_id' => $outroCaso->id]);

        $this->postJson('/api/casos', [
            'titulo' => 'Caso novo',
            'numero_processo' => self::NUMERO_FORMATADO,
            'data_abertura' => '2026-12-01',
        ])->assertSuccessful();

        $this->assertSame($outroCaso->id, $comunicacao->fresh()->caso_id);
    }

    public function test_lawyer_sync_links_to_existing_case_and_keeps_manual_links(): void
    {
        config(['services.djen.per_page' => 50, 'services.djen.page_delay_us' => 0]);
        $caso = Caso::factory()->create(['numero_processo' => self::NUMERO_FORMATADO]);
        $casoManual = Caso::factory()->create(['numero_processo' => null]);
        $manual = $this->comunicacaoSolta('sem-caso-1', '50077777720268130024');
        $manual->update(['caso_id' => $casoManual->id]);

        $advogado = Advogado::query()->where('user_id', $this->usuario->id)->first()
            ?? Advogado::query()->create(['user_id' => $this->usuario->id, 'oab_numero' => '999999', 'oab_uf' => 'MG']);
        $advogado->forceFill(['oab_numero' => '999999', 'oab_uf' => 'MG'])->save();

        Http::fake(['*' => Http::response(['items' => [
            ['id' => 'com-caso', 'numero_processo' => self::NUMERO_FORMATADO, 'siglaTribunal' => 'TJMG', 'texto' => 'A'],
            ['id' => 'sem-caso-1', 'numero_processo' => '5007777-77.2026.8.13.0024', 'siglaTribunal' => 'TJMG', 'texto' => 'B'],
        ]], 200)]);

        app(DjenService::class)->sincronizarAdvogado($advogado);

        $this->assertSame($caso->id, ComunicacaoDjen::where('djen_id', 'com-caso')->value('caso_id'));
        $this->assertSame($casoManual->id, $manual->fresh()->caso_id);
    }
}
