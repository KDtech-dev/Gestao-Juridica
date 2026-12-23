<?php

use App\Helpers\HorariosDiarios;
use App\Services\SaudeSistemaService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::call(fn () => app(SaudeSistemaService::class)->registrarAgendador())
    ->name('operacao:agendador')
    ->everyMinute();

Schedule::command('compromissos:sincronizar-lembretes')
    ->everyMinute()
    ->timezone(config('app.timezone'))
    ->withoutOverlapping();

Schedule::command('compromissos:sincronizar-lembretes --sem-whatsapp')
    ->dailyAt('00:05')
    ->timezone(config('app.timezone'))
    ->withoutOverlapping();

Schedule::command('auditoria:limpar')
    ->dailyAt('04:00')
    ->timezone(config('app.timezone'))
    ->withoutOverlapping();

foreach (HorariosDiarios::de(config('services.djen.sync_times'), ['07:00', '13:00']) as $horario) {
    Schedule::command('djen:sincronizar')
        ->dailyAt($horario)
        ->timezone('America/Sao_Paulo')
        ->withoutOverlapping();
}

Schedule::command('whatsapp:verificar-conexao')
    ->everyFiveMinutes()
    ->withoutOverlapping();

Schedule::command('whatsapp:limpar-historico')
    ->dailyAt('03:30')
    ->timezone(config('app.timezone'))
    ->withoutOverlapping();

Schedule::command('sanctum:prune-expired --hours=24')
    ->dailyAt('03:45')
    ->timezone(config('app.timezone'))
    ->withoutOverlapping();
