<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('compromissos:sincronizar-lembretes')
    ->everyMinute()
    ->timezone(config('app.timezone'))
    ->withoutOverlapping();


Schedule::command('djen:sincronizar')
    ->dailyAt('07:00')
    ->timezone('America/Sao_Paulo')
    ->withoutOverlapping();

Schedule::command('whatsapp:limpar-historico')
    ->dailyAt('03:30')
    ->timezone(config('app.timezone'))
    ->withoutOverlapping();

Schedule::command('sanctum:prune-expired --hours=24')
    ->dailyAt('03:45')
    ->timezone(config('app.timezone'))
    ->withoutOverlapping();
