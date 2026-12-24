<?php

namespace Tests\Feature;

use App\Exceptions\WhatsAppEnvioFalhouException;
use App\Jobs\EnviarNotificacaoWhatsAppJob;
use App\Models\Compromisso;
use App\Models\Funcionario;
use App\Models\Notificacao;
use App\Models\User;
use App\Services\ConfiguracaoSistemaService;
use App\Services\WhatsAppService;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class WhatsAppEnvioTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    private const URL = 'http://baileys.teste:3100';

    private const TOKEN = 'token-de-teste';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesSeeder::class);
        config(['services.baileys.url' => self::URL, 'services.baileys.token' => self::TOKEN]);
    }

    private function responsavel(?string $celular = '(38) 99999-8888', array $atributos = []): User
    {
        $user = $this->usuarioComPapel('funcionario', $atributos);
        Funcionario::create(['user_id' => $user->id, 'celular' => $celular]);

        return $user;
    }

    private function lembrete(User $user, array $atributos = []): Notificacao
    {
        $compromisso = Compromisso::factory()->create([
            'user_id' => $user->id,
            'data' => now()->toDateString(),
            'hora' => '23:59',
            'status' => 'PENDENTE',
        ]);
        Notificacao::query()->where('compromisso_id', $compromisso->id)->delete();

        return Notificacao::create(array_merge([
            'usuario_id' => $user->id,
            'compromisso_id' => $compromisso->id,
            'tipo' => 'COMPROMISSO_HOJE',
            'titulo' => 'Compromisso hoje',
            'mensagem' => 'Lembrete: audiência às 23:59.',
            'dados' => [],
            'whatsapp_status' => 'queued',
            'whatsapp_enfileirado_em' => now(),
        ], $atributos));
    }

    private function processar(Notificacao $notificacao): EnviarNotificacaoWhatsAppJob
    {
        $job = (new EnviarNotificacaoWhatsAppJob($notificacao->id))->withFakeQueueInteractions();
        $job->handle(app(WhatsAppService::class), app(ConfiguracaoSistemaService::class));

        return $job;
    }

    public function test_job_envia_e_registra_o_id_da_mensagem(): void
    {
        Http::fake([self::URL.'/messages' => Http::response(['success' => true, 'message_id' => 'MSG-1'], 200)]);
        $notificacao = $this->lembrete($this->responsavel());

        $this->processar($notificacao)->assertNotFailed();

        $notificacao->refresh();
        $this->assertSame('sent', $notificacao->whatsapp_status);
        $this->assertSame('MSG-1', $notificacao->whatsapp_message_id);
        $this->assertNotNull($notificacao->whatsapp_enviado_em);
        $this->assertNull($notificacao->whatsapp_enfileirado_em);
        $this->assertNull($notificacao->whatsapp_erro);
        Http::assertSent(fn (Request $request) => $request->url() === self::URL.'/messages'
            && $request->hasHeader('Authorization', 'Bearer '.self::TOKEN)
            && $request['phone'] === '5538999998888'
            && $request['idempotency_key'] === $notificacao->id
            && $request['message'] === 'Lembrete: audiência às 23:59.');
    }

    public function test_job_tem_quatro_tentativas_com_espera_progressiva_na_fila_whatsapp(): void
    {
        $job = new EnviarNotificacaoWhatsAppJob('qualquer');

        $this->assertSame(4, $job->tries);
        $this->assertSame([15, 60, 180], $job->backoff());
        $this->assertSame('whatsapp', $job->queue);
    }

    public function test_erro_temporario_e_relancado_para_nova_tentativa_e_falha_no_fim(): void
    {
        Http::fake([self::URL.'/messages' => Http::response(['error' => 'indisponível'], 503)]);
        $notificacao = $this->lembrete($this->responsavel());
        $job = (new EnviarNotificacaoWhatsAppJob($notificacao->id))->withFakeQueueInteractions();

        try {
            $job->handle(app(WhatsAppService::class), app(ConfiguracaoSistemaService::class));
            $this->fail('O erro 503 deveria ser relançado.');
        } catch (WhatsAppEnvioFalhouException $erro) {
            $this->assertTrue($erro->retryable);
            $this->assertSame('queued', $notificacao->fresh()->whatsapp_status);
            $job->failed($erro);
        }

        $notificacao->refresh();
        $this->assertSame('failed', $notificacao->whatsapp_status);
        $this->assertStringContainsString('HTTP 503', $notificacao->whatsapp_erro);
        $this->assertNull($notificacao->whatsapp_enfileirado_em);
    }

    public function test_servico_fora_do_ar_e_relancado_para_nova_tentativa(): void
    {
        Http::fake(fn () => throw new ConnectionException('Connection refused'));
        $notificacao = $this->lembrete($this->responsavel());

        $this->expectException(ConnectionException::class);

        $this->processar($notificacao);
    }

    public function test_erro_definitivo_falha_sem_novas_tentativas(): void
    {
        Http::fake([self::URL.'/messages' => Http::response(['error' => 'número inválido'], 400)]);
        $notificacao = $this->lembrete($this->responsavel());

        $this->processar($notificacao)->assertFailedWith(WhatsAppEnvioFalhouException::class);
    }

    public function test_responsavel_sem_celular_falha_sem_novas_tentativas(): void
    {
        Http::fake();
        $notificacao = $this->lembrete($this->responsavel(null));

        $this->processar($notificacao)->assertFailedWith(WhatsAppEnvioFalhouException::class);

        Http::assertNothingSent();
    }

    public function test_responsavel_sem_celular_fica_com_o_motivo_registrado(): void
    {
        Http::fake();
        $notificacao = $this->lembrete($this->responsavel(null));

        EnviarNotificacaoWhatsAppJob::dispatch($notificacao->id);

        $notificacao->refresh();
        $this->assertSame('failed', $notificacao->whatsapp_status);
        $this->assertStringContainsString('não tem celular cadastrado', $notificacao->whatsapp_erro);
        $this->assertNull($notificacao->whatsapp_enfileirado_em);
    }

    public function test_lembretes_pausados_nao_enviam(): void
    {
        Http::fake();
        app(ConfiguracaoSistemaService::class)->atualizarLembretesWhatsappAtivos(false);
        $notificacao = $this->lembrete($this->responsavel());

        $this->processar($notificacao);

        $this->assertSame('paused', $notificacao->fresh()->whatsapp_status);
        $this->assertNull($notificacao->fresh()->whatsapp_enfileirado_em);
        Http::assertNothingSent();
    }

    public function test_mensagem_ja_enviada_nao_e_reenviada(): void
    {
        Http::fake();
        $notificacao = $this->lembrete($this->responsavel(), ['whatsapp_status' => 'sent', 'whatsapp_enviado_em' => now()]);

        $this->processar($notificacao);

        Http::assertNothingSent();
    }

    public function test_responsavel_desativado_nao_recebe(): void
    {
        Http::fake();
        $notificacao = $this->lembrete($this->responsavel(atributos: ['desativado_em' => now()]));

        $this->processar($notificacao);

        $this->assertSame('failed', $notificacao->fresh()->whatsapp_status);
        Http::assertNothingSent();
    }

    public static function telefones(): array
    {
        return [
            'celular com DDD' => ['(38) 99999-8888', '5538999998888'],
            'fixo com DDD' => ['38 3221-0000', '553832210000'],
            'celular com DDD 55' => ['(55) 99999-8888', '5555999998888'],
            'fixo com DDD 55' => ['(55) 3221-0000', '555532210000'],
            'celular com DDD 11' => ['(11) 98765-4321', '5511987654321'],
            'com +55' => ['+55 (38) 99999-8888', '5538999998888'],
            'com +55 e DDD 55' => ['+55 (55) 99999-8888', '5555999998888'],
            'com 55 sem +' => ['5538999998888', '5538999998888'],
            'com 55 e DDD 55 sem +' => ['55 55 99999-8888', '5555999998888'],
            'com 0 de longa distância e DDD 55' => ['0 55 99999-8888', '5555999998888'],
            'com 0 de longa distância e DDD 11' => ['011 98765-4321', '5511987654321'],
            'estrangeiro com +' => ['+351 912 345 678', '351912345678'],
            'estrangeiro com + dos Estados Unidos' => ['+1 202 555 0100', '12025550100'],
        ];
    }

    public static function telefonesInvalidos(): array
    {
        return [
            'doze dígitos sem 55 e sem +' => ['351912345678'],
            'treze dígitos sem 55 e sem +' => ['4915112345678'],
            'sem DDD' => ['99999-8888'],
            'longo demais' => ['55389999988881'],
            'vazio' => ['---'],
            'só o +' => ['+'],
        ];
    }

    #[DataProvider('telefonesInvalidos')]
    public function test_servico_recusa_numero_invalido_sem_chamar_o_baileys(string $telefone): void
    {
        Http::fake();

        try {
            app(WhatsAppService::class)->enviar($telefone, 'Olá');
            $this->fail('Deveria recusar o número.');
        } catch (WhatsAppEnvioFalhouException $erro) {
            $this->assertFalse($erro->retryable);
            $this->assertStringContainsString('Número de celular inválido', $erro->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_job_com_numero_invalido_falha_sem_novas_tentativas(): void
    {
        Http::fake();
        $notificacao = $this->lembrete($this->responsavel('351912345678'));

        $this->processar($notificacao)->assertFailedWith(WhatsAppEnvioFalhouException::class);

        Http::assertNothingSent();
    }

    #[DataProvider('telefones')]
    public function test_servico_formata_o_numero(string $telefone, string $esperado): void
    {
        Http::fake([self::URL.'/messages' => Http::response(['message_id' => 'X'], 200)]);

        $this->assertSame('X', app(WhatsAppService::class)->enviar($telefone, 'Olá'));

        Http::assertSent(fn (Request $request) => $request['phone'] === $esperado);
    }

    public static function respostasDeErro(): array
    {
        return [
            '408' => [408, true],
            '425' => [425, true],
            '429' => [429, true],
            '500' => [500, true],
            '503' => [503, true],
            '400' => [400, false],
            '401' => [401, false],
            '404' => [404, false],
            '422' => [422, false],
        ];
    }

    #[DataProvider('respostasDeErro')]
    public function test_servico_classifica_erros_temporarios_e_definitivos(int $status, bool $temporario): void
    {
        Http::fake([self::URL.'/messages' => Http::response([], $status)]);

        try {
            app(WhatsAppService::class)->enviar('38999998888', 'Olá');
            $this->fail('Deveria lançar exceção.');
        } catch (WhatsAppEnvioFalhouException $erro) {
            $this->assertSame($temporario, $erro->retryable);
            $this->assertSame($status, $erro->httpStatus);
        }
    }

    public function test_servico_sem_configuracao_falha_sem_chamar_o_baileys(): void
    {
        Http::fake();
        config(['services.baileys.token' => '']);

        try {
            app(WhatsAppService::class)->enviar('38999998888', 'Olá');
            $this->fail('Deveria lançar exceção.');
        } catch (WhatsAppEnvioFalhouException $erro) {
            $this->assertFalse($erro->retryable);
        }

        Http::assertNothingSent();
    }

    public function test_mensagem_de_teste_usa_a_mesma_regra_de_numero(): void
    {
        Http::fake([
            self::URL.'/status' => Http::response(['success' => true, 'status' => 'connected'], 200),
            self::URL.'/messages' => Http::response(['message_id' => 'T'], 200),
        ]);
        $this->entrarComo('admin');

        $this->postJson('/api/admin/whatsapp/test-message', ['phone' => '351912345678', 'message' => 'Teste'])
            ->assertUnprocessable();
        Http::assertNothingSent();

        $this->postJson('/api/admin/whatsapp/test-message', ['phone' => '(55) 99999-8888', 'message' => 'Teste'])
            ->assertOk();
        Http::assertSent(fn (Request $request) => $request->url() === self::URL.'/messages' && $request['phone'] === '5555999998888');
    }

    private function recibo(array $dados, ?string $token = self::TOKEN)
    {
        return $this->withHeaders($token === null ? [] : ['Authorization' => "Bearer {$token}"])
            ->postJson('/api/internal/whatsapp/delivery', $dados);
    }

    public function test_recibo_exige_o_token_do_servico(): void
    {
        $notificacao = $this->lembrete($this->responsavel(), ['whatsapp_status' => 'sent', 'whatsapp_message_id' => 'MSG-1']);

        $this->recibo(['message_id' => 'MSG-1', 'status' => 2], null)->assertUnauthorized();
        $this->recibo(['message_id' => 'MSG-1', 'status' => 2], 'token-errado')->assertUnauthorized();

        config(['services.baileys.token' => '']);
        $this->recibo(['message_id' => 'MSG-1', 'status' => 2], '')->assertUnauthorized();

        $this->assertSame('sent', $notificacao->fresh()->whatsapp_status);
    }

    public function test_recibo_de_mensagem_desconhecida_responde_404(): void
    {
        $this->recibo(['message_id' => 'NAO-EXISTE', 'status' => 2])->assertNotFound();
    }

    public function test_recibo_valida_os_campos(): void
    {
        $this->recibo(['status' => 2])->assertUnprocessable();
        $this->recibo(['message_id' => 'MSG-1', 'status' => 'lido'])->assertUnprocessable();
    }

    public function test_recibo_nunca_faz_o_status_voltar(): void
    {
        $entregueEm = now()->subMinutes(10)->startOfSecond();
        $lidoEm = now()->subMinutes(5)->startOfSecond();
        $notificacao = $this->lembrete($this->responsavel(), [
            'whatsapp_status' => 'read',
            'whatsapp_message_id' => 'MSG-1',
            'whatsapp_enviado_em' => now()->subMinutes(15),
            'whatsapp_entregue_em' => $entregueEm,
            'whatsapp_lido_em' => $lidoEm,
        ]);

        $this->recibo(['message_id' => 'MSG-1', 'status' => 2])->assertOk();
        $this->recibo(['message_id' => 'MSG-1', 'status' => 1])->assertOk();

        $notificacao->refresh();
        $this->assertSame('read', $notificacao->whatsapp_status);
        $this->assertTrue($entregueEm->equalTo($notificacao->whatsapp_entregue_em));
        $this->assertTrue($lidoEm->equalTo($notificacao->whatsapp_lido_em));
    }

    public function test_admin_reenvia_mensagem_com_falha(): void
    {
        Queue::fake();
        $notificacao = $this->lembrete($this->responsavel(), [
            'whatsapp_status' => 'failed',
            'whatsapp_enfileirado_em' => null,
            'whatsapp_erro' => 'Serviço Baileys retornou HTTP 503.',
        ]);
        $this->entrarComo('admin');

        $this->postJson("/api/admin/whatsapp/messages/{$notificacao->id}/retry")->assertStatus(202);

        $notificacao->refresh();
        $this->assertSame('queued', $notificacao->whatsapp_status);
        $this->assertNull($notificacao->whatsapp_erro);
        Queue::assertPushedOn('whatsapp', EnviarNotificacaoWhatsAppJob::class, fn ($job) => $job->notificacaoId === $notificacao->id);
    }

    public function test_reenvio_recusa_mensagem_que_nao_falhou_ou_com_lembretes_pausados(): void
    {
        Queue::fake();
        $enviada = $this->lembrete($this->responsavel(), ['whatsapp_status' => 'sent', 'whatsapp_enviado_em' => now()]);
        $falhou = $this->lembrete($this->responsavel(), ['whatsapp_status' => 'failed', 'whatsapp_enfileirado_em' => null]);
        $desativado = $this->lembrete($this->responsavel(atributos: ['desativado_em' => now()]), ['whatsapp_status' => 'failed', 'whatsapp_enfileirado_em' => null]);
        $this->entrarComo('admin');

        $this->postJson("/api/admin/whatsapp/messages/{$enviada->id}/retry")->assertStatus(409);
        $this->postJson("/api/admin/whatsapp/messages/{$desativado->id}/retry")->assertStatus(409);

        app(ConfiguracaoSistemaService::class)->atualizarLembretesWhatsappAtivos(false);
        $this->postJson("/api/admin/whatsapp/messages/{$falhou->id}/retry")->assertStatus(409);

        Queue::assertNothingPushed();
    }

    public function test_reenvio_e_so_para_admin(): void
    {
        $notificacao = $this->lembrete($this->responsavel(), ['whatsapp_status' => 'failed', 'whatsapp_enfileirado_em' => null]);
        $this->entrarComo('advogado');

        $this->postJson("/api/admin/whatsapp/messages/{$notificacao->id}/retry")->assertForbidden();
    }
}
