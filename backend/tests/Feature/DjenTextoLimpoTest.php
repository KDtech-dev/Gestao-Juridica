<?php

namespace Tests\Feature;

use App\Models\Caso;
use App\Models\ComunicacaoDjen;
use App\Services\Djen\LimpadorTextoDjen;
use App\Services\DjenService;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class DjenTextoLimpoTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    private const DOCUMENTO_COMPLETO = <<<'HTML'
<!DOCTYPE html><html><head><meta charset="utf-8"><title>Intimação</title><style>p { margin: 0; } .x{color:red}</style><script>var a = 1;</script></head>
<body><article><section>
<table><tr><td><b>Processo:</b></td><td>5001234-56.2026.8.13.0024</td></tr>
<tr><td><b>Classe:</b></td><td>Procedimento&nbsp;Comum&nbsp;Cível</td></tr></table>
<p align="justify">Fica a parte <strong>intimada</strong> da decis&atilde;o, nos termos do art.&nbsp;1.003 do C&oacute;digo de Processo Civil.</p>
<p></p><p></p><p></p>
<p>Prazo:    <span>15   dias</span>.</p>
</section></article></body></html>
HTML;

    public static function amostras(): array
    {
        return [
            'documento completo com tabela' => [
                self::DOCUMENTO_COMPLETO,
                "Processo: | 5001234-56.2026.8.13.0024\nClasse: | Procedimento Comum Cível\nFica a parte intimada da decisão, nos termos do art. 1.003 do Código de Processo Civil.\n\nPrazo: 15 dias.",
            ],
            'quebras com br' => [
                'Intimação da parte autora.<br>Prazo de 5 dias.<br><br><br><br>Rio de Janeiro, 17 de dezembro de 2026.<BR/>Secretaria',
                "Intimação da parte autora.\nPrazo de 5 dias.\n\nRio de Janeiro, 17 de dezembro de 2026.\nSecretaria",
            ],
            'texto sem tags fica como veio' => [
                "Intimação   da parte ré.  Valor < 10 & prazo > 5 &atilde;\nSem alteração.",
                "Intimação   da parte ré.  Valor < 10 & prazo > 5 &atilde;\nSem alteração.",
            ],
            'paragrafos seguidos e blocos aninhados' => [
                '<div><section><p>Primeiro parágrafo.</p><p>Segundo parágrafo.</p></section></div><div><div>Assinatura</div></div>',
                "Primeiro parágrafo.\n\nSegundo parágrafo.\n\nAssinatura",
            ],
            'lista e titulos' => [
                '<h2>Decisão</h2><ul><li>Item um</li><li>Item <em>dois</em></li></ul><div>Fim&#160;do texto</div>',
                "Decisão\n\nItem um\nItem dois\nFim do texto",
            ],
            'so marcacao sem texto' => [
                '<p>&nbsp;</p><br><div> </div>',
                '',
            ],
        ];
    }

    #[DataProvider('amostras')]
    public function test_converte_o_texto_do_djen(string $original, string $esperado): void
    {
        $this->assertSame($esperado, app(LimpadorTextoDjen::class)->limpar($original));
    }

    public function test_texto_nulo_continua_nulo(): void
    {
        $this->assertNull(app(LimpadorTextoDjen::class)->limpar(null));
    }

    public function test_sincronizacao_grava_o_original_e_a_versao_limpa(): void
    {
        $this->seed(RolesSeeder::class);
        config(['services.djen.page_delay_us' => 0, 'services.djen.retry_attempts' => 1]);
        $caso = Caso::factory()->aberto()->create(['numero_processo' => '5001234-56.2026.8.13.0024']);
        Http::fake(['*' => Http::response(['count' => 1, 'items' => [[
            'id' => 9001,
            'numero_processo' => '50012345620268130024',
            'texto' => self::DOCUMENTO_COMPLETO,
        ]]], 200)]);

        app(DjenService::class)->sincronizarCaso($caso);

        $comunicacao = ComunicacaoDjen::query()->firstOrFail();
        $this->assertSame(self::DOCUMENTO_COMPLETO, $comunicacao->texto);
        $this->assertSame(self::DOCUMENTO_COMPLETO, $comunicacao->payload['texto']);
        $this->assertStringStartsWith('Processo: | 5001234-56.2026.8.13.0024', $comunicacao->texto_limpo);

        $this->entrarComo('admin');
        $this->getJson("/api/comunicacoes-djen/{$comunicacao->id}")
            ->assertOk()
            ->assertJsonPath('data.texto', self::DOCUMENTO_COMPLETO)
            ->assertJsonPath('data.texto_limpo', $comunicacao->texto_limpo);
    }

    private function comunicacaoAntiga(string $djenId, ?string $texto, ?string $textoLimpo = null): ComunicacaoDjen
    {
        $comunicacao = ComunicacaoDjen::query()->create([
            'djen_id' => $djenId,
            'texto' => $texto,
            'payload' => ['id' => $djenId, 'texto' => $texto],
        ]);
        $comunicacao->forceFill(['texto_limpo' => $textoLimpo])->saveQuietly();

        return $comunicacao->fresh();
    }

    public function test_comando_preenche_so_o_texto_limpo_das_comunicacoes_gravadas(): void
    {
        $antiga = $this->comunicacaoAntiga('1', 'Linha um<br>Linha dois');
        $semTexto = $this->comunicacaoAntiga('2', null);
        $jaLimpa = $this->comunicacaoAntiga('3', 'Outro<br>texto', 'Já preenchido');
        $atualizadaEm = $antiga->updated_at->toISOString();

        $this->artisan('djen:limpar-textos')
            ->expectsOutputToContain('1 comunicação(ões) atualizada(s)')
            ->assertSuccessful();

        $antiga->refresh();
        $this->assertSame('Linha um<br>Linha dois', $antiga->texto);
        $this->assertSame('Linha um<br>Linha dois', $antiga->payload['texto']);
        $this->assertSame("Linha um\nLinha dois", $antiga->texto_limpo);
        $this->assertSame($atualizadaEm, $antiga->updated_at->toISOString());
        $this->assertNull($semTexto->fresh()->texto_limpo);
        $this->assertSame('Já preenchido', $jaLimpa->fresh()->texto_limpo);
    }

    public function test_dry_run_nao_grava_nada(): void
    {
        $antiga = $this->comunicacaoAntiga('1', 'Linha um<br>Linha dois');

        $this->artisan('djen:limpar-textos', ['--dry-run' => true])
            ->expectsOutputToContain('1 comunicação(ões) seriam atualizada(s)')
            ->assertSuccessful();

        $this->assertNull($antiga->fresh()->texto_limpo);
    }
}
