<?php

namespace Tests\Feature;

use App\Models\Notificacao;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schedule as AgendaFacade;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class WhatsAppVerificarConexaoTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    private const URL = 'http://baileys.teste:3100';

    private User $admin;

    private User $outroAdmin;

    private array $respostas = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesSeeder::class);
        config(['services.baileys.url' => self::URL, 'services.baileys.token' => 'token-de-teste']);
        $this->admin = $this->usuarioComPapel('admin');
        $this->outroAdmin = $this->usuarioComPapel('admin');
        $this->usuarioComPapel('admin', ['desativado_em' => now()]);
        $this->usuarioComPapel('advogado');

        Http::fake(function () {
            $resposta = array_shift($this->respostas);

            if ($resposta instanceof ConnectionException) {
                throw $resposta;
            }

            return $resposta;
        });
    }

    private function estado(string $status, bool $qrPendente = false)
    {
        return Http::response(['success' => true, 'status' => $status, 'phone' => null, 'last_error' => null, 'qr_pending' => $qrPendente], 200);
    }

    private function verificar(...$respostas): void
    {
        foreach ($respostas as $resposta) {
            $this->respostas[] = $resposta;
            $this->artisan('whatsapp:verificar-conexao')->assertSuccessful();
        }
    }

    private function avisos(string $tipo, ?User $usuario = null)
    {
        return Notificacao::query()
            ->where('tipo', $tipo)
            ->when($usuario, fn ($query) => $query->where('usuario_id', $usuario->id))
            ->get();
    }

    public function test_servico_nao_configurado_nao_e_verificado(): void
    {
        config(['services.baileys.token' => '']);

        $this->artisan('whatsapp:verificar-conexao')->assertSuccessful();
        $this->artisan('whatsapp:verificar-conexao')->assertSuccessful();

        Http::assertNothingSent();
        $this->assertCount(0, Notificacao::all());
    }

    public function test_consulta_o_status_com_o_token(): void
    {
        $this->verificar($this->estado('connected'));

        Http::assertSent(fn ($request) => $request->url() === self::URL.'/status'
            && $request->hasHeader('Authorization', 'Bearer token-de-teste'));
        $this->assertCount(0, Notificacao::all());
    }

    public function test_uma_verificacao_ruim_sozinha_nao_avisa(): void
    {
        $this->verificar($this->estado('disconnected'), $this->estado('connected'), $this->estado('disconnected'));

        $this->assertCount(0, Notificacao::all());
    }

    public function test_duas_verificacoes_ruins_seguidas_avisam_os_admins_ativos_uma_vez(): void
    {
        $this->verificar($this->estado('disconnected'), $this->estado('disconnected'), $this->estado('logged_out'), $this->estado('disconnected'));

        $this->assertCount(2, $this->avisos('WHATSAPP_CONEXAO_CAIU'));
        $this->assertCount(1, $this->avisos('WHATSAPP_CONEXAO_CAIU', $this->admin));
        $this->assertCount(1, $this->avisos('WHATSAPP_CONEXAO_CAIU', $this->outroAdmin));
        $this->assertSame('disconnected', $this->avisos('WHATSAPP_CONEXAO_CAIU', $this->admin)->first()->dados['motivo']);
        $this->assertNull($this->avisos('WHATSAPP_CONEXAO_CAIU', $this->admin)->first()->compromisso_id);
    }

    public function test_avisa_uma_vez_quando_a_conexao_volta(): void
    {
        $this->verificar($this->estado('logged_out'), $this->estado('logged_out'), $this->estado('connected'), $this->estado('connected'));

        $this->assertCount(1, $this->avisos('WHATSAPP_CONEXAO_CAIU', $this->admin));
        $this->assertCount(1, $this->avisos('WHATSAPP_CONEXAO_VOLTOU', $this->admin));
        $this->assertCount(2, $this->avisos('WHATSAPP_CONEXAO_VOLTOU'));

        $this->verificar($this->estado('disconnected'), $this->estado('disconnected'));

        $this->assertCount(2, $this->avisos('WHATSAPP_CONEXAO_CAIU', $this->admin));
    }

    public function test_sem_queda_avisada_a_volta_nao_gera_aviso(): void
    {
        $this->verificar($this->estado('disconnected'), $this->estado('connected'));

        $this->assertCount(0, Notificacao::all());
    }

    public static function estadosRuins(): array
    {
        return [
            'serviço fora do ar' => ['sem-conexao', 'unreachable'],
            'erro HTTP do serviço' => ['http-500', 'unreachable'],
            'token recusado' => ['http-401', 'unreachable'],
            'desconectado' => ['disconnected', 'disconnected'],
            'sessão encerrada' => ['logged_out', 'logged_out'],
            'aguardando QR' => ['connecting-qr', 'qr_pending'],
        ];
    }

    #[DataProvider('estadosRuins')]
    public function test_estados_ruins_e_motivo(string $situacao, string $motivo): void
    {
        $resposta = fn () => match ($situacao) {
            'sem-conexao' => new ConnectionException('Connection refused'),
            'http-500' => Http::response(['success' => false], 500),
            'http-401' => Http::response(['success' => false], 401),
            'connecting-qr' => $this->estado('connecting', true),
            default => $this->estado($situacao),
        };

        $this->verificar($resposta(), $resposta());

        $this->assertSame($motivo, $this->avisos('WHATSAPP_CONEXAO_CAIU', $this->admin)->sole()->dados['motivo']);
    }

    public function test_conectando_sem_qr_nao_e_queda(): void
    {
        $this->verificar($this->estado('connecting'), $this->estado('starting'), $this->estado('connecting'));

        $this->assertCount(0, Notificacao::all());
    }

    public function test_agendado_a_cada_cinco_minutos(): void
    {
        $agenda = new Schedule;
        AgendaFacade::swap($agenda);

        require base_path('routes/console.php');

        $eventos = collect($agenda->events())
            ->filter(fn (Event $evento) => str_contains((string) $evento->command, 'whatsapp:verificar-conexao'));

        $this->assertCount(1, $eventos);
        $this->assertSame('*/5 * * * *', $eventos->first()->expression);
    }
}
