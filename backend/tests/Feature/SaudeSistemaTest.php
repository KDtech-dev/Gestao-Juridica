<?php

namespace Tests\Feature;

use App\Services\SaudeSistemaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SaudeSistemaTest extends TestCase
{
    use RefreshDatabase;

    private string $pasta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pasta = sys_get_temp_dir().'/saude-'.uniqid();
        config(['operacao.backup_dir' => $this->pasta, 'operacao.disco_min_percentual' => 0]);
        $this->backup(now()->utc()->subHour()->format('Y-m-d_His'));
        app(SaudeSistemaService::class)->registrarAgendador();
        Http::fake(['*' => Http::response('ok')]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->pasta);
        parent::tearDown();
    }

    public function test_termina_sem_erro_quando_tudo_funciona(): void
    {
        $this->artisan('sistema:verificar-saude')->expectsOutput('Tudo certo.')->assertSuccessful();
    }

    public function test_acusa_agendador_parado(): void
    {
        $this->travel(10)->minutes();

        $this->artisan('sistema:verificar-saude')->expectsOutput('agendador: parado há 10 minutos')->assertFailed();
    }

    public function test_acusa_fila_sem_worker_e_jobs_com_falha(): void
    {
        DB::table('jobs')->insert([
            'queue' => 'whatsapp', 'payload' => '{}', 'attempts' => 0, 'reserved_at' => null,
            'available_at' => now()->subMinutes(20)->timestamp, 'created_at' => now()->subMinutes(20)->timestamp,
        ]);
        DB::table('failed_jobs')->insert([
            'uuid' => 'f1', 'connection' => 'database', 'queue' => 'djen', 'payload' => '{}', 'exception' => 'erro', 'failed_at' => now()->subHour(),
        ]);

        $problemas = app(SaudeSistemaService::class)->verificar();

        $this->assertSame('whatsapp com job esperando há 20 minutos', $problemas['filas']);
        $this->assertSame('1 job(s) com falha nas últimas 24 horas', $problemas['falhas']);
    }

    public function test_ignora_backup_incompleto_e_acusa_o_antigo(): void
    {
        File::deleteDirectory($this->pasta);
        $this->backup(now()->utc()->subHours(30)->format('Y-m-d_His'));
        File::ensureDirectoryExists($this->pasta.'/'.now()->utc()->format('Y-m-d_His'));

        $this->assertSame('o último backup tem 30 horas', app(SaudeSistemaService::class)->verificar()['backup']);
    }

    public function test_acusa_api_e_site_fora_do_ar_sem_derrubar_o_comando(): void
    {
        Http::swap(new Factory);
        Http::fake(['*/up' => Http::response('', 503), '*/login' => Http::failedConnection()]);

        $problemas = app(SaudeSistemaService::class)->verificar();

        $this->assertSame('respondeu 503', $problemas['api']);
        $this->assertSame('não foi possível verificar (ConnectionException)', $problemas['site']);
    }

    private function backup(string $nome): void
    {
        File::ensureDirectoryExists("{$this->pasta}/{$nome}");
        File::put("{$this->pasta}/{$nome}/SHA256SUMS", 'x');
    }
}
