<?php

namespace Tests\Feature;

use App\Jobs\EnviarNotificacaoWhatsAppJob;
use App\Models\Compromisso;
use App\Models\Funcionario;
use App\Models\Notificacao;
use App\Models\User;
use App\Services\ConfiguracaoSistemaService;
use App\Services\WhatsAppService;
use App\Support\ProfileColors;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification as NotificacoesDeEmail;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class CelularAdminTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesSeeder::class);
        NotificacoesDeEmail::fake();
        config([
            'services.baileys.url' => 'http://baileys.teste:3100',
            'services.baileys.token' => 'token-de-teste',
            'services.baileys.send_interval_ms' => 0,
        ]);
    }

    private function payload(array $extra = []): array
    {
        return array_merge([
            'name' => 'Pessoa Administradora',
            'email' => 'pessoa.admin@example.test',
            'cpf' => '111.444.777-35',
            'role' => 'admin',
            'cor_perfil' => ProfileColors::OPTIONS[2],
        ], $extra);
    }

    public function test_admin_cadastra_o_celular_de_outro_admin(): void
    {
        $this->entrarComo('admin');

        $id = $this->postJson('/api/users', $this->payload(['celular' => '(38) 99999-8888']))
            ->assertSuccessful()
            ->assertJsonPath('data.celular', '38999998888')
            ->json('data.id');

        $this->assertSame('38999998888', User::findOrFail($id)->celular);
    }

    public function test_celular_do_usuario_so_vale_para_o_papel_admin(): void
    {
        $this->entrarComo('admin');
        $funcionario = $this->usuarioComPapel('funcionario');

        $this->postJson('/api/users', $this->payload(['role' => 'funcionario', 'celular' => '38999998888']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['celular']);

        $this->putJson("/api/users/{$funcionario->id}", ['celular' => '38999998888'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['celular']);

        $this->assertNull($funcionario->fresh()->celular);
    }

    public function test_admin_edita_e_limpa_o_celular_de_um_admin(): void
    {
        $this->entrarComo('admin');
        $outro = $this->usuarioComPapel('admin');

        $this->putJson("/api/users/{$outro->id}", ['celular' => '(11) 98765-4321'])->assertOk();
        $this->assertSame('11987654321', $outro->fresh()->celular);

        $this->putJson("/api/users/{$outro->id}", ['name' => 'Outro nome'])->assertOk();
        $this->assertSame('11987654321', $outro->fresh()->celular);

        $this->putJson("/api/users/{$outro->id}", ['celular' => null])->assertOk();
        $this->assertNull($outro->fresh()->celular);
    }

    public function test_admin_altera_o_proprio_celular_no_perfil(): void
    {
        $admin = $this->entrarComo('admin');

        $this->putJson('/api/profile', ['celular' => '(38) 3221-0000'])
            ->assertOk();

        $this->assertSame('3832210000', $admin->fresh()->celular);
        $this->getJson('/api/profile')->assertOk()->assertJsonPath('data.user.celular', '3832210000');
    }

    public function test_quem_nao_e_admin_nao_usa_o_celular_do_usuario_no_perfil(): void
    {
        $funcionario = $this->entrarComo('funcionario');

        $this->putJson('/api/profile', ['celular' => '38999998888'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['celular']);

        $this->assertNull($funcionario->fresh()->celular);
    }

    private function lembreteDe(User $user): Notificacao
    {
        $compromisso = Compromisso::factory()->create([
            'user_id' => $user->id,
            'data' => now()->toDateString(),
            'hora' => '23:59',
            'status' => 'PENDENTE',
        ]);
        Notificacao::query()->where('compromisso_id', $compromisso->id)->delete();

        return Notificacao::create([
            'usuario_id' => $user->id,
            'compromisso_id' => $compromisso->id,
            'tipo' => 'COMPROMISSO_HOJE',
            'titulo' => 'Compromisso hoje',
            'mensagem' => 'Lembrete',
            'dados' => [],
            'whatsapp_status' => 'queued',
            'whatsapp_enfileirado_em' => now(),
        ]);
    }

    private function enviar(Notificacao $notificacao): void
    {
        (new EnviarNotificacaoWhatsAppJob($notificacao->id))
            ->withFakeQueueInteractions()
            ->handle(app(WhatsAppService::class), app(ConfiguracaoSistemaService::class));
    }

    public function test_lembrete_de_admin_usa_o_celular_do_usuario(): void
    {
        Http::fake(['*' => Http::response(['message_id' => 'A'], 200)]);
        $admin = $this->usuarioComPapel('admin', ['celular' => '38999998888']);

        $this->enviar($this->lembreteDe($admin));

        Http::assertSent(fn (Request $request) => $request['phone'] === '5538999998888');
    }

    public function test_celular_do_perfil_tem_prioridade_e_o_do_usuario_e_reserva(): void
    {
        Http::fake(['*' => Http::response(['message_id' => 'A'], 200)]);
        $comPerfil = $this->usuarioComPapel('funcionario', ['celular' => '11911112222']);
        Funcionario::create(['user_id' => $comPerfil->id, 'celular' => '38999998888']);
        $perfilVazio = $this->usuarioComPapel('funcionario', ['celular' => '11933334444']);
        Funcionario::create(['user_id' => $perfilVazio->id, 'celular' => '']);

        $this->enviar($this->lembreteDe($comPerfil));
        $this->enviar($this->lembreteDe($perfilVazio));

        Http::assertSent(fn (Request $request) => $request['phone'] === '5538999998888');
        Http::assertSent(fn (Request $request) => $request['phone'] === '5511933334444');
        Http::assertSentCount(2);
    }

    public function test_painel_e_reenvio_reconhecem_o_celular_do_admin(): void
    {
        $admin = $this->usuarioComPapel('admin', ['celular' => '38999998888']);
        $notificacao = $this->lembreteDe($admin);
        $notificacao->update(['whatsapp_status' => 'failed', 'whatsapp_enfileirado_em' => null, 'whatsapp_erro' => 'Serviço Baileys retornou HTTP 503.']);
        $this->entrarComo('admin');

        $item = collect($this->getJson('/api/admin/whatsapp/messages')->assertOk()->json('data'))
            ->firstWhere('id', $notificacao->id);

        $this->assertTrue($item['pode_reenviar']);
        $this->assertSame('send_failed', $item['erro_codigo']);
    }
}
