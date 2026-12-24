<?php

namespace App\Services;

use App\Models\DjenSyncRun;
use App\Models\Notificacao;
use App\Models\User;
use Closure;

class AlertasSistemaService
{
    public const TIPO_DJEN_FALHOU = 'DJEN_SINCRONIZACAO_FALHOU';

    public const TIPO_WHATSAPP_CAIU = 'WHATSAPP_CONEXAO_CAIU';

    public const TIPO_WHATSAPP_VOLTOU = 'WHATSAPP_CONEXAO_VOLTOU';

    private const MOTIVOS_WHATSAPP = [
        'unreachable' => 'o serviço do WhatsApp não respondeu',
        'disconnected' => 'o WhatsApp está desconectado',
        'logged_out' => 'a sessão do WhatsApp foi encerrada no celular',
        'qr_pending' => 'o WhatsApp está aguardando a leitura do QR Code',
    ];

    private const MOTIVOS_DJEN = [
        DjenSyncRun::ERRO_BLOQUEIO_GEOGRAFICO => 'o DJEN recusou o acesso (403); o servidor precisa estar no Brasil',
        DjenSyncRun::ERRO_HTTP => 'o DJEN respondeu com erro',
        DjenSyncRun::ERRO_INDISPONIVEL => 'não foi possível conectar ao DJEN',
        DjenSyncRun::ERRO_EXPIRADA => 'a sincronização passou do tempo máximo sem terminar; confira o worker da fila djen',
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

    public function whatsappCaiu(string $motivo): void
    {
        $descricao = self::MOTIVOS_WHATSAPP[$motivo] ?? 'erro inesperado';

        $this->notificarAdmins(
            tipo: self::TIPO_WHATSAPP_CAIU,
            chave: null,
            dados: ['motivo' => $motivo],
            titulo: 'WhatsApp fora do ar',
            mensagem: fn () => "Os lembretes por WhatsApp estão parados: {$descricao}. Verifique a tela do WhatsApp.",
        );
    }

    public function whatsappVoltou(): void
    {
        $this->notificarAdmins(
            tipo: self::TIPO_WHATSAPP_VOLTOU,
            chave: null,
            dados: [],
            titulo: 'WhatsApp conectado de novo',
            mensagem: fn () => 'A conexão do WhatsApp voltou e os lembretes voltam a ser enviados.',
        );
    }

    private function notificarAdmins(string $tipo, ?string $chave, array $dados, string $titulo, Closure $mensagem): void
    {
        User::query()->whereHas('roles', fn ($papel) => $papel->where('name', 'admin'))->ativos()->get()->each(function (User $admin) use ($tipo, $chave, $dados, $titulo, $mensagem): void {
            if ($chave === null) {
                Notificacao::create([
                    'usuario_id' => $admin->id,
                    'tipo' => $tipo,
                    'titulo' => $titulo,
                    'mensagem' => $mensagem(1),
                    'dados' => $dados,
                ]);

                return;
            }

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
