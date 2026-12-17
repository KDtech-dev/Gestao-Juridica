<?php

namespace Tests\Feature;

use App\Helpers\NumeroCnj;
use App\Models\Caso;
use App\Models\ComunicacaoDjen;
use App\Services\DjenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class NumeroCnjTest extends TestCase
{
    use RefreshDatabase;

    public static function numeros(): array
    {
        return [
            'justiça estadual (TJMG)' => ['5001234-56.2026.8.13.0024', '50012345620268130024', 'TJMG'],
            'justiça estadual (TJSP)' => ['1000000-00.2026.8.26.0100', '10000000020268260100', 'TJSP'],
            'justiça federal (TRF1)' => ['1000000-00.2026.4.01.3800', '10000000020264013800', 'TRF1'],
            'justiça do trabalho (TRT3)' => ['0010000-00.2026.5.03.0001', '00100000020265030001', 'TRT3'],
            'tribunal estadual inexistente' => ['1000000-00.2026.8.28.0001', '10000000020268280001', null],
            'TRF fora da faixa' => ['1000000-00.2026.4.07.0001', '10000000020264070001', null],
            'TRT fora da faixa' => ['1000000-00.2026.5.25.0001', '10000000020265250001', null],
            'segmento sem sigla' => ['1000000-00.2026.1.00.0000', '10000000020261000000', null],
        ];
    }

    public static function invalidos(): array
    {
        return [
            'nulo' => [null],
            'vazio' => [''],
            'curto' => ['5001234-56.2026.8.13.002'],
            'longo' => ['5001234-56.2026.8.13.00245'],
        ];
    }

    #[DataProvider('numeros')]
    public function test_limpa_o_numero_e_identifica_o_tribunal(string $numero, string $limpo, ?string $sigla): void
    {
        $this->assertSame($limpo, NumeroCnj::limpar($numero));
        $this->assertSame($sigla, NumeroCnj::siglaTribunal($numero));
        $this->assertSame($sigla, NumeroCnj::siglaTribunal($limpo));
    }

    #[DataProvider('invalidos')]
    public function test_numero_sem_20_digitos_nao_e_aceito(?string $numero): void
    {
        $this->assertNull(NumeroCnj::limpar($numero));
        $this->assertNull(NumeroCnj::siglaTribunal($numero));
    }

    public function test_sincronizar_caso_envia_numero_e_tribunal_e_grava_o_numero_limpo(): void
    {
        Http::fake(['*' => Http::response(['items' => [[
            'id' => 'cnj-1',
            'numeroprocessocommascara' => '5001234-56.2026.8.13.0024',
            'siglaTribunal' => 'TJMG',
            'texto' => 'Intimação de teste',
            'datadisponibilizacao' => '2026-12-10',
        ]]], 200)]);

        $caso = Caso::factory()->aberto()->create(['numero_processo' => '5001234-56.2026.8.13.0024']);

        app(DjenService::class)->sincronizarCaso($caso);

        Http::assertSent(fn ($request) => $request['numeroProcesso'] === '50012345620268130024'
            && $request['siglaTribunal'] === 'TJMG');
        $this->assertSame('50012345620268130024', ComunicacaoDjen::where('djen_id', 'cnj-1')->value('numero_processo'));
        $this->assertSame($caso->id, ComunicacaoDjen::where('djen_id', 'cnj-1')->value('caso_id'));
    }
}
