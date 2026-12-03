<?php

namespace App\Modulos\Reportes\Jobs;

use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\Reportes\Services\GeneradorReportesService;
use App\Modulos\Reportes\Services\ParametrosReporte;
use App\Support\Descargas;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

class ExportarReporte implements ShouldQueue, ShouldBeEncrypted
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(
        public readonly string $id,
        public readonly int $usuarioId,
        public readonly array $configuracion,
        public readonly string $formato,
        public readonly int $limite,
        public readonly string $fecha,
    ) {}

    public function handle(GeneradorReportesService $reportes): void
    {
        $usuario = Usuario::find($this->usuarioId);
        if (! $usuario || $usuario->estado !== 'ACTIVO' || ! $usuario->canAccessModule('reportes')) {
            $this->actualizar('error', ['mensaje' => 'La cuenta ya no tiene acceso a los reportes.']);

            return;
        }
        $formato = ParametrosReporte::formatoDinamico(['formato' => $this->formato]);
        [$consulta, $columnas, $titulo, $criterios] = $reportes->consultar($usuario, $this->configuracion);
        $filas = $consulta->limit($this->limite + 1)->get()->map(fn ($fila) => array_values((array) $fila))->all();
        if (count($filas) > $this->limite) {
            $this->actualizar('error', ['mensaje' => "El archivo supera {$this->limite} filas. Acota los filtros."]);

            return;
        }
        $archivo = Descargas::reporte(Str::slug($titulo).'-'.$this->fecha, $titulo, $columnas, $filas, $formato, $criterios);
        if (strlen($archivo->getContent()) > 12 * 1024 * 1024) {
            $this->actualizar('error', ['mensaje' => 'El archivo supera 12 MB. Acota los filtros.']);

            return;
        }
        $this->actualizar('listo', [
            'contenido' => Crypt::encryptString($archivo->getContent()),
            'tipo' => $archivo->headers->get('Content-Type'),
            'disposicion' => $archivo->headers->get('Content-Disposition'),
        ]);
    }

    public function failed(): void
    {
        $this->actualizar('error', ['mensaje' => 'No se pudo generar el reporte. Intenta con un rango más corto.']);
    }

    public function actualizar(string $estado, array $datos = []): void
    {
        Cache::store('database')->put('reportes:exportacion:'.$this->id, $datos + [
            'usuario' => $this->usuarioId, 'estado' => $estado,
            'configuracion' => Crypt::encryptString(json_encode($this->configuracion, JSON_THROW_ON_ERROR)),
        ], now()->addMinutes(30));
    }
}
