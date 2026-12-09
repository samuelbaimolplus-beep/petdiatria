<?php

namespace App\Modulos\ServiciosEspeciales\Services;

use App\Modulos\AgendaAtencion\Models\Atencion;
use App\Modulos\ServiciosEspeciales\Models\Suscripcion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ConsumoSuscripcion
{
    public function detalle(Suscripcion $suscripcion): array
    {
        $hoy = now('America/La_Paz')->toDateString();
        if ($suscripcion->arquitectura_imp01 && Schema::hasTable('sesiones_suscripcion')) {
            $sesiones = DB::table('sesiones_suscripcion as sesion')
                ->leftJoin('citas as cita', 'cita.id_cita', '=', 'sesion.id_cita')
                ->leftJoin('servicios as servicio', 'servicio.id_servicio', '=', 'sesion.id_servicio')
                ->where('sesion.id_suscripcion', $suscripcion->getKey())->orderBy('sesion.numero_sesion')
                ->get(['sesion.estado', 'sesion.fecha_programada_original', 'sesion.fecha_limite', 'sesion.responsabilidad',
                    'cita.estado as estado_cita', 'cita.fecha_hora_inicio', 'cita.fecha_hora_fin', 'servicio.nombre']);
            $activa = in_array($suscripcion->estado, ['PROGRAMADA', 'ACTIVA', 'RECUPERACION'], true);
            $programadas = $sesiones->filter(fn ($s) => $s->estado === 'PROGRAMADA' && $s->fecha_limite >= $hoy
                && ! in_array($s->estado_cita, ['CANCELADA', 'INASISTENCIA', 'NO_ASISTIO'], true));
            $recuperables = $sesiones->filter(fn ($s) => $s->estado === 'PENDIENTE_REPROGRAMACION' && $s->fecha_limite >= $hoy);
            $proxima = $programadas->map(fn ($s) => $this->sesionVisible($s))
                ->filter(fn ($s) => $s['inicio'] >= now('America/La_Paz')->toDateTimeString())->sortBy('inicio')->first();

            return [
                'contratadas' => $sesiones->count(), 'utilizadas' => $sesiones->where('estado', 'REALIZADA')->count(),
                'restantes' => $activa ? $programadas->count() + $recuperables->count() + $sesiones->where('estado', 'EN_ATENCION')->count() : 0,
                'programadas' => $activa ? $programadas->count() : 0,
                'disponibles' => $activa ? $recuperables->count() : 0,
                'recuperables' => $activa ? $recuperables->count() : 0,
                'proxima' => $activa ? $proxima : null,
                'sesiones' => $sesiones->take(25)->map(fn ($s) => $this->sesionVisible($s))->all(),
                'renovacion' => (bool) $suscripcion->renovacion_automatica,
            ];
        }

        $saldo = $this->consultar($suscripcion);
        $vigente = in_array($suscripcion->estado, ['ACTIVA', 'ACTIVO'], true) && $suscripcion->fecha_inicio <= $hoy
            && (! $suscripcion->fecha_fin || $suscripcion->fecha_fin >= $hoy);

        return $saldo + [
            'restantes' => $vigente ? $saldo['contratadas'] - $saldo['utilizadas'] : 0,
            'programadas' => null, 'disponibles' => $vigente ? null : 0,
            'recuperables' => null, 'proxima' => null, 'sesiones' => [],
            'renovacion' => $suscripcion->renovacion_automatica,
        ];
    }

    private function sesionVisible(object $sesion): array
    {
        return [
            'servicio' => $sesion->nombre,
            'estado' => $sesion->estado,
            'inicio' => $sesion->fecha_hora_inicio ?? $sesion->fecha_programada_original,
            'fin' => $sesion->fecha_hora_fin,
            'fecha_limite' => $sesion->fecha_limite,
        ];
    }

    public function consultar(Suscripcion $suscripcion): array
    {
        $detalles = $suscripcion->paquete->detallePaquetes;
        $contratadas = max((int) $detalles->sum('cantidad_incluida'), 1);
        $utilizadas = Atencion::where('id_paciente', $suscripcion->id_paciente)->terminadas()
            ->whereDate('fecha_hora_inicio', '>=', $suscripcion->fecha_inicio)
            ->when($suscripcion->fecha_fin, fn ($q, $fin) => $q->whereDate('fecha_hora_inicio', '<=', $fin))
            ->whereHas('atencionServicios', fn ($q) => $q->whereIn('atencion_servicios.id_servicio', $detalles->pluck('id_servicio')))
            ->count();

        return ['contratadas' => $contratadas, 'utilizadas' => min($utilizadas, $contratadas)];
    }
}
