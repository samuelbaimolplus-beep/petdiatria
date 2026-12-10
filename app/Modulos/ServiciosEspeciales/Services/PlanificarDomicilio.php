<?php

namespace App\Modulos\ServiciosEspeciales\Services;

use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AdministracionSeguridad\Services\AuditService;
use App\Modulos\AdministracionSeguridad\Services\PermisosSistema;
use App\Modulos\AgendaAtencion\Models\Cita;
use App\Modulos\AgendaAtencion\Services\AgendaCitas;
use App\Modulos\ServiciosEspeciales\Models\PlanificacionDomicilio;
use App\Modulos\ServiciosEspeciales\Models\ServicioDomicilio;
use App\Modulos\ServiciosEspeciales\Models\Vehiculo;
use App\Modulos\ServiciosProfesionales\Models\Profesional;
use App\Modulos\ServiciosProfesionales\Models\Servicio;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class PlanificarDomicilio
{
    public static function habilitado(): bool
    {
        $peticion = app()->bound('request') ? request() : null;
        if ($peticion?->attributes->has('planificaciones_domicilio_disponibles')) {
            return $peticion->attributes->get('planificaciones_domicilio_disponibles');
        }
        $disponible = Schema::hasTable('planificaciones_domicilio') && Schema::hasColumn('atencion_servicios', 'id_profesional_ejecutor');
        $peticion?->attributes->set('planificaciones_domicilio_disponibles', $disponible);

        return $disponible;
    }

    public static function operativa(): bool
    {
        return self::habilitado() && PlanificacionDomicilio::exists();
    }

    public function gestionar(Usuario $usuario): void
    {
        abort_unless(self::habilitado() && ServicioDomicilio::administra($usuario) && $usuario->canAccessModule('servicio_domicilio', 'write'), 403);
    }

    public function intervalo(Carbon $inicio, Carbon $fin, ?int $ignorar = null)
    {
        return PlanificacionDomicilio::whereIn('estado', ['PROGRAMADO', 'EN_CURSO'])
            ->where('inicio', '<', $fin)->where('fin', '>', $inicio)
            ->when($ignorar, fn ($q) => $q->whereKeyNot($ignorar));
    }

    public function sugerencias(Carbon $inicio, Carbon $fin, array $servicios, ?int $ignorar = null): Collection
    {
        return Profesional::with(['persona', 'servicios', 'usuario'])
            ->where('estado', 'ACTIVO')->whereHas('servicios', fn ($q) => $q->whereKey($servicios))->get()
            ->filter(fn ($p) => $this->motivo($p, $inicio, $fin, $ignorar) === null)
            ->map(fn ($p) => ['id' => $p->getKey(), 'nombre' => $p->persona->nombre.' '.$p->persona->apellido1,
                'servicios' => ($this->realizaEstetica($p) ? $p->servicios->whereIn('id_servicio', $servicios)->pluck('nombre')->values() : collect())])
            ->values();
    }

    public function realizaEstetica(Profesional $profesional): bool
    {
        $cuenta = $profesional->usuario;
        if ($cuenta?->estado !== 'ACTIVO' || ! $cuenta->canAccessModule('atenciones', 'write')) {
            return false;
        }

        return PermisosSistema::rolesVigentes($cuenta)->contains(fn ($r) =>
            in_array(PermisosSistema::nombre($r->nombre), ['SPA', 'ESTETICO', 'VETERINARIO', 'SUPER_ADMIN'], true));
    }

    public function motivo(Profesional $profesional, Carbon $inicio, Carbon $fin, ?int $ignorar = null): ?string
    {
        $cuenta = $profesional->usuario;
        if ($profesional->estado !== 'ACTIVO' || $cuenta?->estado !== 'ACTIVO'
            || ! PermisosSistema::rolesVigentes($cuenta)->contains(fn ($r) => PermisosSistema::nombre($r->nombre) === 'TRANSPORTE')) {
            return 'inactivo o sin habilitación de servicio a domicilio';
        }
        if ($this->intervalo($inicio, $fin, $ignorar)->whereHas('integrantes', fn ($p) => $p->whereKey($profesional->getKey()))->exists()) {
            return 'ya asignado a otro equipo durante el bloque';
        }
        if (! app(AgendaCitas::class)->disponible($profesional, $inicio, $fin, plan: $ignorar, ignorarEquipos: true)) {
            return 'fuera de su turno o con cita, ausencia o bloqueo incompatible';
        }

        return null;
    }

    public function erroresEquipo(Carbon $inicio, Carbon $fin, Collection $integrantes, array $ids, Vehiculo $unidad, ?int $ignorar = null): array
    {
        $errores = [];
        $habilitados = Servicio::esteticaDomicilio()->whereKey($ids)->get();
        if ($habilitados->count() !== count($ids)) {
            $errores[] = 'Hay servicios que ya no están activos para estética móvil. Retíralos de la oferta.';
        }
        if ($unidad->estado !== 'DISPONIBLE' || $this->intervalo($inicio, $fin, $ignorar)->where('id_vehiculo', $unidad->getKey())->exists()
            || app(AgendaCitas::class)->ocupacionesUnidad($unidad->getKey(), $inicio, $fin, plan: $ignorar)->exists()) {
            $errores[] = 'Unidad '.$unidad->placa.': ocupada o fuera de servicio. Elige otra unidad u horario.';
        }
        $cobertura = collect();
        foreach ($integrantes as $p) {
            $motivo = $this->motivo($p, $inicio, $fin, $ignorar);
            if ($motivo) {
                $errores[] = $p->persona->nombre.' '.$p->persona->apellido1.': '.$motivo.'. Cambia el integrante o el bloque.';
            } elseif ($this->realizaEstetica($p)) {
                $cobertura = $cobertura->merge($p->servicios->modelKeys());
            }
        }
        foreach ($habilitados->whereNotIn('id_servicio', $cobertura->unique()->all()) as $servicio) {
            $errores[] = $servicio->nombre.': falta un profesional capacitado y disponible.';
        }

        return $errores;
    }

    public function guardar(Usuario $actor, array $datos, ?PlanificacionDomicilio $plan = null): PlanificacionDomicilio
    {
        $this->gestionar($actor);
        return $this->serializar(function () use ($actor, $datos, $plan) {
            $anterior = $plan ? PlanificacionDomicilio::whereKey($plan)->lockForUpdate()->firstOrFail() : null;
            if ($anterior && ! in_array($anterior->estado, ['PROGRAMADO', 'EN_CURSO'], true)) {
                $this->error('Solo se puede modificar un bloque activo.');
            }
            $inicio = $this->fecha($datos['inicio']);
            $fin = $this->fecha($datos['fin']);
            if ($inicio->isPast() && (! $anterior || ! $inicio->eq($anterior->inicio))) {
                $this->error('Selecciona un bloque futuro o conserva el inicio original.');
            }
            if ($anterior?->estado === 'EN_CURSO' && (! $inicio->eq($anterior->inicio) || ! $fin->eq($anterior->fin)
                || (int) $datos['id_vehiculo'] !== (int) $anterior->id_vehiculo)) {
                $this->error('En un recorrido en curso conserva el bloque y la unidad.');
            }
            $ids = array_values(array_unique(array_map('intval', $datos['servicios'])));
            $integrantes = Profesional::with(['persona', 'servicios', 'usuario'])->whereKey($datos['integrantes'])
                ->orderBy('id_persona')->lockForUpdate()->get();
            $unidad = Vehiculo::whereKey($datos['id_vehiculo'])->lockForUpdate()->firstOrFail();
            if ($errores = $this->erroresEquipo($inicio, $fin, $integrantes, $ids, $unidad, $anterior?->getKey())) {
                throw ValidationException::withMessages(['planificacion' => $errores]);
            }
            $visitas = $anterior?->visitas()->with('cita.detalleCitas')->whereIn('estado', ServicioDomicilio::ACTIVOS)->get() ?? collect();
            if ($visitas->isNotEmpty() && (! $inicio->eq($anterior->inicio) || ! $fin->eq($anterior->fin)
                || (int) $datos['traslado_minutos'] !== (int) $anterior->traslado_minutos)) {
                $this->error('El bloque tiene visitas comprometidas. Conserva su horario y margen de traslado o reprograma las visitas primero.');
            }
            $cambios = [];
            foreach ($visitas as $visita) {
                $cita = Cita::whereKey($visita->id_cita)->lockForUpdate()->firstOrFail();
                $actual = ServicioDomicilio::whereKey($visita)->lockForUpdate()->firstOrFail();
                $pedidos = $cita->detalleCitas->pluck('id_servicio')->all();
                if ($actual->estado !== 'PENDIENTE' || $cita->atenciones()->exists() || array_diff($pedidos, $ids)) {
                    $this->error('La visita #'.$visita->getKey().' tiene una atención registrada o quedaría sin cobertura.');
                }
                $responsable = $this->responsable($integrantes, $pedidos, $cita->id_profesional);
                if ($cita->id_profesional != $responsable) {
                    $cambios[] = ['cita' => $cita->getKey(), 'anterior' => $cita->id_profesional, 'nuevo' => $responsable];
                    $cita->update(['id_profesional' => $responsable]);
                }
                $actual->update(['id_vehiculo' => $unidad->getKey()]);
            }
            $plan = $anterior ?? new PlanificacionDomicilio(['id_usuario' => $actor->getKey(), 'estado' => 'PROGRAMADO']);
            $antes = $anterior?->integrantes()->allRelatedIds()->all() ?? [];
            $plan->fill(['inicio' => $inicio, 'fin' => $fin, 'id_vehiculo' => $unidad->getKey(),
                'traslado_minutos' => $datos['traslado_minutos'], 'observaciones' => $datos['observaciones'] ?? null])->save();
            $plan->integrantes()->sync($integrantes->modelKeys());
            $plan->servicios()->sync($ids);
            AuditService::log($anterior ? 'REASIGNAR_EQUIPO_DOMICILIO' : 'PLANIFICAR_DOMICILIO', 'DOMICILIOS',
                ['integrantes_anteriores' => $antes, 'integrantes' => $integrantes->modelKeys(), 'reasignaciones' => $cambios], $plan);

            return $plan;
        });
    }

    public function responsable(Collection $equipo, array $servicios, ?int $preferido = null): int
    {
        $aptos = $equipo->filter(fn ($p) => $this->realizaEstetica($p))->mapWithKeys(fn ($p) => [$p->getKey() => $p->servicios->whereIn('id_servicio', $servicios)->count()])
            ->filter()->sortDesc();
        if ($aptos->isEmpty()) {
            $this->error('El equipo no tiene responsable compatible.');
        }

        return $preferido && $aptos->has($preferido) ? $preferido : (int) $aptos->keys()->first();
    }

    public function opciones(Carbon $dia, int $minutos, array $servicios, int $mascota, ?int $plan = null): Collection
    {
        if (! self::habilitado()) {
            return collect();
        }
        $agenda = app(AgendaCitas::class);
        $planes = $this->intervalo($dia->copy()->startOfDay(), $dia->copy()->addDay()->startOfDay(), null)
            ->when($plan, fn ($q) => $q->whereKey($plan))->with(['vehiculo', 'integrantes.persona', 'integrantes.usuario', 'integrantes.servicios', 'servicios'])->get();

        return $planes->flatMap(function (PlanificacionDomicilio $p) use ($dia, $servicios, $minutos, $agenda, $mascota) {
            if (array_diff($servicios, $p->servicios->modelKeys()) || $this->erroresEquipo($p->inicio, $p->fin, $p->integrantes, $p->servicios->modelKeys(), $p->vehiculo, $p->getKey())) {
                return [];
            }
            $opciones = [];
            $inicio = $p->inicio->copy()->addMinutes($p->traslado_minutos)->max($dia->copy()->startOfDay());
            $limite = $p->fin->copy()->min($dia->copy()->addDay()->startOfDay());
            while ($inicio->copy()->addMinutes($minutos + $p->traslado_minutos)->lte($limite)) {
                $fin = $inicio->copy()->addMinutes($minutos);
                if (! $agenda->motivoHorarioNoReservable($inicio) && $agenda->pacienteDisponible($mascota, $inicio, $fin)
                    && $this->intervaloVisitaDisponible($p, $inicio, $fin)) {
                    $opciones[] = ['plan' => $p->getKey(), 'unidad' => $p->vehiculo->placa, 'hora' => $inicio->format('H:i')];
                }
                $inicio->addMinutes(15);
            }
            return $opciones;
        })->sortBy('hora')->values();
    }

    public function intervaloVisitaDisponible(PlanificacionDomicilio $plan, Carbon $inicio, Carbon $fin, ?int $ignorar = null): bool
    {
        $margen = $plan->traslado_minutos;
        return $inicio->copy()->subMinutes($margen)->gte($plan->inicio) && $fin->copy()->addMinutes($margen)->lte($plan->fin)
            && ! app(AgendaCitas::class)->ocupacionesUnidad($plan->id_vehiculo, $inicio->copy()->subMinutes($margen), $fin->copy()->addMinutes($margen), $ignorar)->exists();
    }

    public function alertas(): array
    {
        $planes = PlanificacionDomicilio::whereIn('estado', ['PROGRAMADO', 'EN_CURSO'])
            ->where('fin', '>=', today()->subDay())->where('inicio', '<', today()->addDays(8))
            ->with(['vehiculo', 'integrantes.persona', 'integrantes.usuario', 'integrantes.servicios', 'servicios', 'visitas.cita'])
            ->orderBy('inicio')->limit(12)->get();

        $cambios = \App\Modulos\AdministracionSeguridad\Models\AuditoriaLog::where('accion', 'REASIGNAR_EQUIPO_DOMICILIO')
            ->where('entidad_tipo', PlanificacionDomicilio::class)->whereIn('entidad_id', array_map('strval', $planes->modelKeys()))
            ->where('created_at', '>=', now()->subDay())->latest('created_at')->limit(20)->get()->unique('entidad_id')->keyBy('entidad_id');
        $alertas = [];
        foreach ($planes as $plan) {
            $id = $plan->getKey();
            $url = route('domicilios.planificaciones.show', $plan);
            $errores = $this->erroresEquipo($plan->inicio, $plan->fin, $plan->integrantes, $plan->servicios->modelKeys(), $plan->vehiculo, $id);
            if ($errores) {
                $alertas[] = ["plan-conflicto-{$id}-".substr(sha1(implode('|', $errores)), 0, 8), 'Conflicto de estética móvil', $errores[0], $url, 'rose'];
            }
            if ($cambio = $cambios->get($id)) {
                $alertas[] = ["recorrido-reasignado-{$cambio->getKey()}", 'Equipo actualizado', $plan->vehiculo->placa, $url, 'primary'];
            }
            if ($plan->estado === 'PROGRAMADO' && $plan->inicio->lte(now())) {
                $alertas[] = ["recorrido-pendiente-{$id}", 'Recorrido pendiente de inicio', $plan->vehiculo->placa, $url, 'amber'];
            }
            foreach ($plan->visitas as $v) {
                if ($v->incidencia) {
                    $alertas[] = ["visita-incidencia-{$v->getKey()}-".substr(sha1($v->incidencia), 0, 8), 'Incidencia en domicilio', $v->incidencia, $url.'#visita-'.$v->getKey(), 'rose'];
                } elseif ($plan->estado === 'EN_CURSO' && in_array($v->estado, ServicioDomicilio::ACTIVOS, true)
                    && $v->cita->fecha_hora_fin->lt(now()) && $plan->visitas->contains(fn ($otra) => $otra->estado === 'PENDIENTE'
                        && $otra->cita->fecha_hora_inicio->gt($v->cita->fecha_hora_inicio))) {
                    $alertas[] = ["visita-retraso-{$v->getKey()}", 'Visita retrasada', 'Puede afectar la siguiente visita.', $url.'#visita-'.$v->getKey(), 'amber'];
                }
            }
        }

        return array_slice($alertas, 0, 20);
    }

    public function fecha(string $fecha): Carbon
    {
        return Carbon::parse($fecha, AgendaCitas::ZONA);
    }

    public function serializar(callable $operacion): mixed
    {
        return DB::transaction(function () use ($operacion) {
            DB::select('SELECT pg_advisory_xact_lock(?)', [391602]);
            return $operacion();
        }, 3);
    }

    public function error(string $mensaje): never
    {
        throw ValidationException::withMessages(['planificacion' => $mensaje]);
    }
}
