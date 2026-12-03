<?php

namespace App\Console\Commands;

use App\Modulos\AgendaAtencion\Models\Cita;
use App\Modulos\AgendaAtencion\Models\Recordatorio;
use App\Modulos\AgendaAtencion\Services\NotificacionInternaRecordatorio;
use App\Modulos\InventarioProductos\Models\Producto;
use Carbon\Carbon;
use Illuminate\Console\Command;

class RutinaClinicaDiaria extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'veterinaria:rutina-diaria {--dry-run : Ejecutar en modo simulado sin guardar cambios}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Procesa recordatorios y verifica alertas de inventario.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $isDryRun = (bool) $this->option('dry-run');

        $this->components->info('Iniciando rutina clínica diaria de La Petdiatría'.($isDryRun ? ' [MODO SIMULACIÓN --dry-run]' : ''));

        $this->procesarRecordatorios($isDryRun);
        $this->verificarStockMinimo();

        $this->components->info('Rutina clínica diaria finalizada con éxito.');

        return Command::SUCCESS;
    }

    /**
     * Procesa los recordatorios preventivos y citas programadas para hoy o fechas anteriores.
     */
    protected function procesarRecordatorios(bool $isDryRun): void
    {
        $ahora = Carbon::now();

        $recordatoriosPendientes = Recordatorio::query()
            ->where('fecha_hora_programada', '<=', $ahora)
            ->whereIn('estado', ['PENDIENTE', 'PROGRAMADO'])
            ->get();

        $total = $recordatoriosPendientes->count();

        if ($total === 0) {
            $this->line('  <fg=gray>• Recordatorios:</> No hay recordatorios pendientes para despachar.');

            return;
        }

        if ($isDryRun) {
            $this->components->warn("[SIMULACIÓN] Se procesarían {$total} recordatorios para envío.");

            return;
        }

        $enviadosPorCorreo = 0;

        foreach ($recordatoriosPendientes as $rec) {
            if (app(NotificacionInternaRecordatorio::class)->enviar($rec)) {
                $enviadosPorCorreo++;
            }
        }

        $this->components->info("• Recordatorios: {$enviadosPorCorreo} correos internos enviados; ".($total - $enviadosPorCorreo).' pendientes de reintento.');
    }

    /**
     * Inspecciona productos activos y reporta aquellos con stock por debajo del mínimo.
     */
    protected function verificarStockMinimo(): void
    {
        $productosCriticos = Producto::query()
            ->where('estado', 'ACTIVO')
            ->whereNotNull('stock_minimo')
            ->withSum('movimientoInventarios as stock_calculado', 'cantidad')
            ->get()
            ->each(function ($p) {
                $p->stock_actual = (float) ($p->stock_calculado ?? 0);
            })
            ->filter(function ($p) {
                return $p->stock_actual <= (float) $p->stock_minimo;
            });

        $total = $productosCriticos->count();

        if ($total === 0) {
            $this->line('  <fg=gray>• Inventario:</> Todos los productos cuentan con niveles de stock adecuados.');

            return;
        }

        $this->components->warn("• Inventario: {$total} productos con stock crítico (en o por debajo del mínimo):");

        $rows = $productosCriticos->take(5)->map(function ($p) {
            return [
                'ID' => $p->id_producto,
                'Producto' => $p->nombre,
                'Stock Actual' => (float) $p->stock_actual,
                'Mínimo' => (float) $p->stock_minimo,
            ];
        })->toArray();

        $this->table(['ID', 'Producto', 'Stock Actual', 'Mínimo'], $rows);

        if ($total > 5) {
            $restantes = $total - 5;
            $this->line("    <fg=gray>(...y {$restantes} productos adicionales en stock crítico)</>");
        }
    }
}
