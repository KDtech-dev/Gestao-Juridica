<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class VerificarSegredosTest extends TestCase
{
    private string $pasta;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pasta = sys_get_temp_dir().'/segredos-'.Str::random(12);
        File::makeDirectory($this->pasta);
        Process::path($this->pasta)->run(['git', 'init', '-q'])->throw();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->pasta);

        parent::tearDown();
    }

    private function verificar(string $arquivo, string $conteudo): int
    {
        File::put("{$this->pasta}/{$arquivo}", $conteudo);
        Process::path($this->pasta)->run(['git', 'add', '-f', '.'])->throw();

        return Process::run([base_path('scripts/verificar-segredos.sh'), $this->pasta])->exitCode();
    }

    #[DataProvider('segredos')]
    public function test_segredo_e_barrado(string $arquivo, string $conteudo): void
    {
        $this->assertSame(1, $this->verificar($arquivo, $conteudo));
    }

    public static function segredos(): array
    {
        return [
            'chave ssh' => ['chave', '-----BEGIN OPENSSH '.'PRIVATE KEY-----'],
            'app key' => ['exemplo.txt', 'APP_KEY='.'base64:'.str_repeat('A', 43).'='],
            'resend' => ['a.php', "'re_".'abcdefgh_'.str_repeat('b', 20)."'"],
            'env' => ['.env.tunnel', 'A=1'],
        ];
    }

    public function test_arquivo_comum_passa(): void
    {
        $this->assertSame(0, $this->verificar('.env.example', "APP_KEY=\nRESEND_API_KEY=\n"));
    }
}
