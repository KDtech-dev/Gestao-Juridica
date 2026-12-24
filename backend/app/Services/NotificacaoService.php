<?php

namespace App\Services;

use App\Jobs\EnviarNotificacaoWhatsAppJob;
use App\Models\Compromisso;
use App\Models\Notificacao;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class NotificacaoService
{
    private const TIPOS_LEMBRETE_COMPROMISSO = [
        'COMPROMISSO_HOJE',
        'COMPROMISSO_SEMANA',
    ];

    private ?array $opcoesMensagem = null;

    public function registrarCompromissoCriado(Compromisso $compromisso): void
    {
        Notificacao::query()
            ->where('usuario_id', $compromisso->user_id)
            ->where('compromisso_id', $compromisso->id)
            ->where('tipo', 'COMPROMISSO_CRIADO')
            ->delete();

        $this->sincronizarCompromissoAtualizado($compromisso);
    }

    public function listar(User $usuario, int $limite = 30): Collection
    {
        $hoje = CarbonImmutable::today()->toDateString();

        return Notificacao::query()
            ->where('usuario_id', $usuario->id)
            ->where('tipo', '!=', 'COMPROMISSO_CRIADO')
            ->whereNull('descartada_em')
            ->where(fn ($query) => $query
                ->whereNotIn('tipo', self::TIPOS_LEMBRETE_COMPROMISSO)
                ->orWhereHas('compromisso', fn ($compromisso) => $compromisso
                    ->where('user_id', $usuario->id)
                    ->where('status', 'PENDENTE')
                    ->whereDate('data', '>=', $hoje)))
            ->latest()
            ->limit($limite)
            ->get();
    }

    public function descartar(User $usuario, array $ids = []): void
    {
        Notificacao::query()
            ->where('usuario_id', $usuario->id)
            ->whereNull('descartada_em')
            ->when($ids !== [], fn ($query) => $query->whereIn('id', $ids))
            ->update(['descartada_em' => now()]);
    }

    public function sincronizarLembretesCompromissos(User $usuario, bool $enviarWhatsApp = false): void
    {
        if ($usuario->estaDesativado()) {
            return;
        }

        $this->opcoesMensagem = null;
        $hoje = CarbonImmutable::today();
        $fimDaSemana = $hoje->endOfWeek();

        $existentes = $this->removerLembretesInvalidos($usuario, $hoje, $fimDaSemana)
            ->keyBy(fn (Notificacao $notificacao) => $notificacao->compromisso_id.'|'.$notificacao->tipo);

        Compromisso::query()
            ->where('user_id', $usuario->id)
            ->where('status', 'PENDENTE')
            ->whereBetween('data', [$hoje->toDateString(), $fimDaSemana->toDateString()])
            ->with('criador.roles', 'criador.funcionario', 'criador.advogado')
            ->orderBy('data')
            ->orderBy('hora')
            ->get()
            ->each(function (Compromisso $compromisso) use ($hoje, $enviarWhatsApp, $existentes) {
                $ehHoje = CarbonImmutable::parse($compromisso->data)->isSameDay($hoje);
                $tipo = $ehHoje ? 'COMPROMISSO_HOJE' : 'COMPROMISSO_SEMANA';

                $this->gravarLembrete($compromisso, $ehHoje, $enviarWhatsApp, $existentes->get("{$compromisso->id}|{$tipo}"));
            });
    }

    public function sincronizarCompromissoAtualizado(Compromisso $compromisso): void
    {
        $compromisso->refresh();

        $hoje = CarbonImmutable::today();
        $fimDaSemana = $hoje->endOfWeek();
        $data = CarbonImmutable::parse($compromisso->data);

        if (
            $compromisso->status !== 'PENDENTE'
            || $compromisso->criador?->estaDesativado()
            || $data->lt($hoje)
            || $data->gt($fimDaSemana)
        ) {
            $this->removerLembretesDoCompromisso($compromisso);

            return;
        }

        $ehHoje = $data->isSameDay($hoje);
        $tipo = $ehHoje ? 'COMPROMISSO_HOJE' : 'COMPROMISSO_SEMANA';
        $lembretes = $this->notificacoesDoCompromisso($compromisso)
            ->whereIn('tipo', self::TIPOS_LEMBRETE_COMPROMISSO);
        $atual = $lembretes->first(fn (Notificacao $notificacao) => $notificacao->tipo === $tipo
            && $notificacao->usuario_id === $compromisso->user_id);

        $lembretes
            ->reject(fn (Notificacao $notificacao) => $notificacao->is($atual))
            ->each(fn (Notificacao $notificacao) => $notificacao->delete());

        $configuracoes = app(ConfiguracaoSistemaService::class);
        $this->opcoesMensagem = null;

        $this->gravarLembrete(
            $compromisso,
            $ehHoje,
            $ehHoje
                && $configuracoes->lembretesWhatsappAtivos()
                && $configuracoes->horarioDoLembretePassou(),
            $atual,
        );
    }

    public function removerNotificacoesDoCompromisso(Compromisso $compromisso): void
    {
        $this->notificacoesDoCompromisso($compromisso)
            ->each(fn (Notificacao $notificacao) => $notificacao->delete());
    }

    private function gravarLembrete(
        Compromisso $compromisso,
        bool $ehHoje,
        bool $enviarWhatsApp,
        ?Notificacao $existente,
    ): void {
        $conteudo = [
            'titulo' => $ehHoje ? 'Compromisso para hoje' : 'Compromisso nesta semana',
            'mensagem' => $this->formatarMensagemCompromisso($compromisso, $ehHoje ? 'hoje' : 'nesta semana'),
            'dados' => $this->dadosCompromisso($compromisso, $ehHoje ? 'hoje' : 'semana'),
        ];

        if ($existente) {
            $antes = $existente->dados ?? [];
            $remarcado = ($antes['data'] ?? null) !== $conteudo['dados']['data']
                || ($antes['hora'] ?? null) !== $conteudo['dados']['hora'];

            if ($antes == $conteudo['dados']) {
                unset($conteudo['dados']);
            }

            $existente->update($conteudo + [
                'compromisso_id' => $compromisso->id,
                'descartada_em' => $remarcado ? null : $existente->descartada_em,
            ]);
            $notificacao = $existente;
        } else {
            $notificacao = Notificacao::query()->createOrFirst([
                'usuario_id' => $compromisso->user_id,
                'compromisso_id' => $compromisso->id,
                'tipo' => $ehHoje ? 'COMPROMISSO_HOJE' : 'COMPROMISSO_SEMANA',
            ], $conteudo);
        }

        if ($enviarWhatsApp && $ehHoje && $this->aguardaPrimeiroEnvio($notificacao)) {
            $this->enviarWhatsAppSeNecessario($notificacao, $compromisso);
        }
    }

    private function aguardaPrimeiroEnvio(Notificacao $notificacao): bool
    {
        return in_array($notificacao->whatsapp_status, [null, 'paused'], true);
    }

    private function enviarWhatsAppSeNecessario(
        Notificacao $notificacao,
        Compromisso $compromisso
    ): void {
        $telefone = $compromisso->criador?->celularWhatsApp();

        if (! $telefone) {
            $notificacao->update([
                'whatsapp_status' => 'failed',
                'whatsapp_erro' => 'O responsável pelo compromisso não tem celular cadastrado.',
            ]);

            return;
        }

        if (! config('services.baileys.token')) {
            $notificacao->update([
                'whatsapp_status' => 'failed',
                'whatsapp_erro' => 'O serviço WhatsApp não está configurado.',
            ]);

            return;
        }

        $claimed = Notificacao::query()
            ->whereKey($notificacao->id)
            ->whereNull('whatsapp_enviado_em')
            ->whereNull('whatsapp_enfileirado_em')
            ->update([
                'whatsapp_enfileirado_em' => now(),
                'whatsapp_erro' => null,
                'whatsapp_status' => 'queued',
                'whatsapp_message_id' => null,
                'whatsapp_entregue_em' => null,
                'whatsapp_lido_em' => null,
            ]);

        if (! $claimed) {
            return;
        }

        DB::afterCommit(fn () => $this->enfileirarWhatsApp($notificacao));
    }

    private function enfileirarWhatsApp(Notificacao $notificacao): void
    {
        try {
            EnviarNotificacaoWhatsAppJob::dispatch($notificacao->id);
        } catch (Throwable $exception) {
            $notificacao->update([
                'whatsapp_enfileirado_em' => null,
                'whatsapp_erro' => mb_substr($exception->getMessage(), 0, 4000),
                'whatsapp_status' => 'failed',
            ]);

            Log::warning('Não foi possível colocar o WhatsApp na fila', [
                'notificacao_id' => $notificacao->id,
                'erro' => $exception->getMessage(),
            ]);
        }
    }

    public function listarEnviosWhatsApp(int $limite = 30): array
    {
        $lembretesAtivos = app(ConfiguracaoSistemaService::class)->lembretesWhatsappAtivos();

        return Notificacao::query()
            ->where('tipo', 'COMPROMISSO_HOJE')
            ->where(function ($query): void {
                $query->whereNotNull('whatsapp_status')
                    ->orWhereNotNull('whatsapp_erro')
                    ->orWhereNotNull('whatsapp_enviado_em')
                    ->orWhereNotNull('whatsapp_enfileirado_em');
            })
            ->with(['usuario.funcionario', 'usuario.advogado', 'compromisso'])
            ->latest()
            ->limit($limite)
            ->get()
            ->map(function (Notificacao $notificacao) use ($lembretesAtivos): array {
                $telefone = $notificacao->usuario?->celularWhatsApp();
                $status = $notificacao->whatsapp_status
                    ?? ($telefone ? 'pending' : 'failed');
                $desativado = (bool) $notificacao->usuario?->estaDesativado();
                $erroCodigo = null;
                if ($status === 'failed') {
                    $erroCodigo = match (true) {
                        $desativado => 'user_inactive',
                        ! $telefone => 'missing_phone',
                        $notificacao->whatsapp_erro === 'O serviço WhatsApp não está configurado.' => 'not_configured',
                        default => 'send_failed',
                    };
                }

                return [
                    'id' => $notificacao->id,
                    'titulo' => $notificacao->compromisso?->titulo ?? $notificacao->titulo,
                    'responsavel' => $notificacao->usuario?->name,
                    'pode_reenviar' => $lembretesAtivos
                        && $status === 'failed'
                        && (bool) $telefone
                        && ! $desativado,
                    'status' => $status,
                    'erro_codigo' => $erroCodigo,
                    'criada_em' => $notificacao->created_at?->toISOString(),
                    'enfileirada_em' => $notificacao->whatsapp_enfileirado_em?->toISOString(),
                    'enviada_em' => $notificacao->whatsapp_enviado_em?->toISOString(),
                    'entregue_em' => $notificacao->whatsapp_entregue_em?->toISOString(),
                    'lida_em' => $notificacao->whatsapp_lido_em?->toISOString(),
                ];
            })
            ->values()
            ->all();
    }

    public function reenviarWhatsApp(Notificacao $notificacao): bool
    {
        if (
            ! app(ConfiguracaoSistemaService::class)->lembretesWhatsappAtivos()
            || $notificacao->tipo !== 'COMPROMISSO_HOJE'
            || $notificacao->whatsapp_status !== 'failed'
        ) {
            return false;
        }

        $compromisso = $notificacao->compromisso()
            ->with('criador.funcionario', 'criador.advogado')
            ->first();

        if (! $compromisso) {
            $notificacao->update([
                'whatsapp_erro' => 'O compromisso relacionado não existe mais.',
            ]);

            return false;
        }

        if ($compromisso->criador?->estaDesativado()) {
            return false;
        }

        $notificacao->setRelation('usuario', $compromisso->criador);
        $this->enviarWhatsAppSeNecessario($notificacao, $compromisso);

        return $notificacao->fresh()->whatsapp_status === 'queued';
    }

    private function dadosCompromisso(Compromisso $compromisso, string $janela): array
    {
        return [
            'compromisso_id' => $compromisso->id,
            'janela' => $janela,
            'data' => $compromisso->data?->format('Y-m-d'),
            'hora' => $compromisso->hora,
            'tipo_compromisso' => $compromisso->tipo,
        ];
    }

    public function removerLembretesDoCompromisso(Compromisso $compromisso): void
    {
        $this->notificacoesDoCompromisso($compromisso)
            ->whereIn('tipo', self::TIPOS_LEMBRETE_COMPROMISSO)
            ->each(fn (Notificacao $notificacao) => $notificacao->delete());
    }

    private function removerLembretesInvalidos(
        User $usuario,
        CarbonImmutable $hoje,
        CarbonImmutable $fimDaSemana
    ): Collection {
        return Notificacao::query()
            ->where('usuario_id', $usuario->id)
            ->whereIn('tipo', self::TIPOS_LEMBRETE_COMPROMISSO)
            ->with('compromisso')
            ->get()
            ->filter(function (Notificacao $notificacao) use ($usuario, $hoje, $fimDaSemana) {
                $compromisso = $notificacao->compromisso;
                $data = $compromisso ? CarbonImmutable::parse($compromisso->data) : null;

                $valida = $compromisso
                    && $compromisso->user_id === $usuario->id
                    && $compromisso->status === 'PENDENTE'
                    && $data->betweenIncluded($hoje, $fimDaSemana)
                    && $notificacao->tipo === ($data->isSameDay($hoje) ? 'COMPROMISSO_HOJE' : 'COMPROMISSO_SEMANA');

                if (! $valida) {
                    $notificacao->delete();
                }

                return $valida;
            });
    }

    private function notificacoesDoCompromisso(Compromisso $compromisso): Collection
    {
        return Notificacao::query()
            ->where(fn ($query) => $query
                ->where('compromisso_id', $compromisso->id)
                ->orWhere(fn ($legado) => $legado
                    ->whereNull('compromisso_id')
                    ->where('usuario_id', $compromisso->user_id)))
            ->get()
            ->filter(fn (Notificacao $notificacao) => (string) ($notificacao->compromisso_id
                ?? ($notificacao->dados ?? [])['compromisso_id'] ?? '') === (string) $compromisso->id);
    }

    private function formatarMensagemCompromisso(Compromisso $compromisso, string $periodo): string
    {
        $opcoesMensagem = $this->opcoesMensagem ??= app(ConfiguracaoSistemaService::class)->opcoesMensagemWhatsapp();
        $nome = trim((string) $compromisso->criador?->name);
        $primeiroNome = $opcoesMensagem['incluir_nome'] && $nome !== ''
            ? explode(' ', $nome)[0]
            : null;
        $data = CarbonImmutable::parse($compromisso->data)->format('d/m/Y');
        $hora = $opcoesMensagem['incluir_hora'] && $compromisso->hora
            ? ', às '.substr((string) $compromisso->hora, 0, 5)
            : '';
        $tipo = match ($compromisso->tipo) {
            'LEMBRETE' => 'um lembrete',
            'AUDIENCIA' => 'uma audiência',
            'PRAZO' => 'um prazo',
            'REUNIAO' => 'uma reunião',
            default => 'um compromisso',
        };
        if (! $opcoesMensagem['incluir_tipo']) {
            $tipo = 'um compromisso';
        }
        $dataTexto = $opcoesMensagem['incluir_data'] ? ", {$data}" : '';
        $saudacao = $primeiroNome ? "Olá, {$primeiroNome}! " : '';

        return "{$saudacao}Lembrete: você tem {$tipo} {$periodo}{$dataTexto}{$hora}. Compromisso: {$compromisso->titulo}.";
    }
}
