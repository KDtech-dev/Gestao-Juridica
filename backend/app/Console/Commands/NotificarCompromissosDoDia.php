<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\ConfiguracaoSistemaService;
use App\Services\NotificacaoService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class NotificarCompromissosDoDia extends Command
{
    protected $signature = 'compromissos:sincronizar-lembretes {--sem-whatsapp : Atualiza os lembretes do sistema agora, sem WhatsApp}';

    protected $description = 'Sincroniza lembretes de compromissos (hoje/semana) e envia WhatsApp para os de hoje';

    public function handle(NotificacaoService $service, ConfiguracaoSistemaService $configuracoes): int
    {
        $agora = CarbonImmutable::now();
        $hoje = $agora->toDateString();

        $somenteSistema = (bool) $this->option('sem-whatsapp');

        if (
            ! $somenteSistema
            && (! $configuracoes->horarioDoLembretePassou($agora)
            || $configuracoes->ultimaRodadaLembretes() === $hoje)
        ) {
            return self::SUCCESS;
        }

        $enviarWhatsApp = ! $somenteSistema && $configuracoes->lembretesWhatsappAtivos();

        $fimDaSemana = CarbonImmutable::today()->endOfWeek();

        User::query()
            ->ativos()
            ->whereHas('compromissos', function ($query) use ($fimDaSemana) {
                $query->where('status', 'PENDENTE')
                    ->whereDate('data', '<=', $fimDaSemana->toDateString());
            })
            ->each(fn (User $usuario) => $service->sincronizarLembretesCompromissos(
                $usuario,
                enviarWhatsApp: $enviarWhatsApp,
            ));

        if ($somenteSistema) {
            $this->info('Lembretes do sistema atualizados.');

            return self::SUCCESS;
        }

        $configuracoes->registrarRodadaLembretes($hoje);

        $this->info($enviarWhatsApp
            ? 'Lembretes sincronizados e envios WhatsApp enfileirados.'
            : 'Lembretes sincronizados; envios WhatsApp estão pausados.');

        return self::SUCCESS;
    }
}
