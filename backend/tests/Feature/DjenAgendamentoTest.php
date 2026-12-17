<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Schedule as AgendaFacade;
use Tests\TestCase;

class DjenAgendamentoTest extends TestCase
{
    private function agendaDoDjen(?string $horarios): array
    {
        config(['services.djen.sync_times' => $horarios]);
        $agenda = new Schedule;
        AgendaFacade::swap($agenda);

        require base_path('routes/console.php');

        return collect($agenda->events())
            ->filter(fn (Event $evento) => str_contains((string) $evento->command, 'djen:sincronizar'))
            ->map(fn (Event $evento) => [$evento->expression, $evento->timezone])
            ->values()
            ->all();
    }

    public function test_padrao_sincroniza_as_sete_e_as_treze_no_horario_de_brasilia(): void
    {
        $this->assertSame(
            [['0 7 * * *', 'America/Sao_Paulo'], ['0 13 * * *', 'America/Sao_Paulo']],
            $this->agendaDoDjen('07:00,13:00'),
        );
    }

    public function test_horarios_vem_da_configuracao(): void
    {
        $this->assertSame(
            [['30 6 * * *', 'America/Sao_Paulo'], ['0 12 * * *', 'America/Sao_Paulo'], ['45 18 * * *', 'America/Sao_Paulo']],
            $this->agendaDoDjen(' 18:45, 06:30 ,12:00'),
        );
    }

    public function test_horarios_invalidos_e_repetidos_sao_ignorados(): void
    {
        $this->assertSame(
            [['15 8 * * *', 'America/Sao_Paulo']],
            $this->agendaDoDjen('25:00,abc,8:15,08:15,08:15'),
        );
    }

    public function test_sem_horario_valido_usa_o_padrao(): void
    {
        $this->assertSame(
            [['0 7 * * *', 'America/Sao_Paulo'], ['0 13 * * *', 'America/Sao_Paulo']],
            $this->agendaDoDjen('sete horas'),
        );
        $this->assertSame(
            [['0 7 * * *', 'America/Sao_Paulo'], ['0 13 * * *', 'America/Sao_Paulo']],
            $this->agendaDoDjen(null),
        );
    }
}
