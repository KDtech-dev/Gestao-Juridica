<?php

namespace App\Services;

use App\Models\DjenSyncRun;
use App\Models\Notificacao;
use App\Models\User;
use Closure;

class AlertasSistemaService
{
    public const TIPO_DJEN_FALHOU = 'DJEN_SINCRONIZACAO_FALHOU';

    private const MOTIVOS_DJEN = [
        DjenSyncRun::ERRO_BLOQUEIO_GEOGRAFICO => 'o DJEN recusou o acesso (403); o servidor precisa estar no Brasil',
        DjenSyncRun::ERRO_HTTP => 'o DJEN respondeu com erro',
        DjenSyncRun::ERRO_INDISPONIVEL => 'não foi possível conectar ao DJEN',
        DjenSyncRun::ERRO_LIMITE_PAGINAS => 'um único dia passou do limite de páginas (DJEN_MAX_PAGES)',
    ];

    public function falhaDjen(DjenSyncRun $run): void
    {
        $motivo = $run->error_code ?? DjenSyncRun::ERRO_DESCONHECIDO;
        $dia = now()->toDateString();
        $descricao = self::MOTIVOS_DJEN[$motivo] ?? 'erro inesperado';

        $this->notificarAdmins(
            tipo: self::TIPO_DJEN_FALHOU,
            chave: "{$motivo}:{$dia}",
            dados: ['motivo' => $motivo, 'dia' => $dia],
            titulo: 'Falha na sincronização do DJEN',
            mensagem: fn (int $quantidade) => "A sincronização do DJEN falhou {$quantidade} vez(es) hoje: {$descricao}.",
        );
    }

    private function notificarAdmins(string $tipo, string $chave, array $dados, string $titulo, Closure $mensagem): void
    {
        User::query()->whereHas('roles', fn ($papel) => $papel->where('name', 'admin'))->ativos()->get()->each(function (User $admin) use ($tipo, $chave, $dados, $titulo, $mensagem): void {
            $existente = Notificacao::query()
                ->where('usuario_id', $admin->id)
                ->where('tipo', $tipo)
                ->latest()
                ->get()
                ->first(fn (Notificacao $notificacao) => ($notificacao->dados['chave'] ?? null) === $chave);

            $quantidade = $existente ? (int) ($existente->dados['quantidade'] ?? 1) + 1 : 1;
            $valores = [
                'titulo' => $titulo,
                'mensagem' => $mensagem($quantidade),
                'dados' => [...$dados, 'chave' => $chave, 'quantidade' => $quantidade],
            ];

            if ($existente) {
                $existente->update($valores);

                return;
            }

            Notificacao::create(['usuario_id' => $admin->id, 'tipo' => $tipo, ...$valores]);
        });
    }
}
