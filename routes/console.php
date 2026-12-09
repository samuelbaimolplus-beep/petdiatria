<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

if (config('agenda.rutina_clinica_activa')) {
    Schedule::command('veterinaria:rutina-diaria')->dailyAt('06:00');
}
Schedule::command('suscripciones:preparar-renovaciones')->dailyAt('06:15')->timezone('America/La_Paz')->onOneServer()->withoutOverlapping();
Schedule::command('sessions:close-idle')->everyMinute()->onOneServer()->withoutOverlapping();
if (config('queue.default') !== 'sync') {
    Schedule::command('queue:work --queue=reportes --stop-when-empty --max-time=60 --timeout=60')
        ->everyMinute()->onOneServer()->withoutOverlapping(5)->runInBackground();
    Schedule::call(function () {
        $prefijo = Cache::store('database')->getPrefix().'reportes:exportacion:';
        DB::connection(config('cache.stores.database.connection'))
            ->table(config('cache.stores.database.table'))
            ->where('expiration', '<=', now()->timestamp)
            ->whereRaw('substr("key", 1, ?) = ?', [strlen($prefijo), $prefijo])
            ->delete();
    })->name('limpiar-exportaciones-vencidas')->hourly()->onOneServer();
}
