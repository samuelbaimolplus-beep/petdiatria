<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CloseIdleSessions extends Command
{
    protected $signature = 'sessions:close-idle';

    protected $description = 'Cierra registros y elimina sesiones sin actividad durante el tiempo configurado';

    public function handle(): int
    {
        $cutoff = now()->subMinutes(max(1, (int) config('session.lifetime', 30)));
        $closed = DB::table('registro_accesos')
            ->where('estado', 'ACTIVA')
            ->whereNotNull('last_activity_at')
            ->where('last_activity_at', '<=', $cutoff)
            ->update(['estado' => 'CERRADA', 'fecha_hora_cierre' => now()]);

        if (config('session.driver') === 'database' && DB::getSchemaBuilder()->hasTable(config('session.table', 'sessions'))) {
            DB::connection(config('session.connection') ?: config('database.default'))
                ->table(config('session.table', 'sessions'))
                ->where('last_activity', '<=', $cutoff->getTimestamp())
                ->delete();
        }

        $this->info("Sesiones cerradas por inactividad: {$closed}");
        return self::SUCCESS;
    }
}
