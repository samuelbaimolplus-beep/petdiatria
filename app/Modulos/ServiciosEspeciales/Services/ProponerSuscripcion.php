<?php

namespace App\Modulos\ServiciosEspeciales\Services;

use App\Modulos\AgendaAtencion\Services\AgendaCitas;
use App\Modulos\AgendaAtencion\Services\DuracionCita;
use App\Modulos\CajaPagos\Services\Moneda;
use App\Modulos\ClientesMascotas\Models\Paciente;
use App\Modulos\ServiciosEspeciales\Models\Paquete;
use App\Modulos\ServiciosEspeciales\Models\Suscripcion;
use App\Modulos\ServiciosProfesionales\Models\Profesional;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ProponerSuscripcion
{
    public static function disponible(): bool
    {
        return Schema::hasColumn('paquetes', 'tipo_paquete') && Schema::hasTable('sesiones_suscripcion')
            && Schema::hasTable('contratos_suscripcion');
    }

    public static function impedimento(Paciente $paciente): ?string
    {
        return match (true) {
            $paciente->estado !== 'ACTIVO' => 'La mascota debe estar activa.',
            $paciente->pendiente_validacion => 'Complete y valide la ficha provisional antes de continuar.',
            $paciente->especie === null => 'Registre la especie de la mascota.',
            ! $paciente->especie->admiteEstetica() => 'Los baños están disponibles para perros y gatos.',
            default => null,
        };
    }

    public function guardar(array $entrada, bool $automatica = false): Suscripcion
    {
        abort_unless(self::disponible(), 503, 'El esquema IMP01 no está disponible.');
        $entrada['precio_manual'] = is_bool($entrada['precio_manual'] ?? null) ? (int) $entrada['precio_manual'] : ($entrada['precio_manual'] ?? null);
        $datos = $this->validarAgenda($entrada) + Validator::make($entrada, [
            'precio_manual' => ['required', 'boolean'],
            'precio_final' => ['exclude_unless:precio_manual,1', 'required', 'numeric', 'decimal:0,2', 'between:0.01,99999999.99'],
            'id_suscripcion_anterior' => ['nullable', 'integer', 'exists:suscripciones,id_suscripcion'],
        ])->validate();

        return DB::transaction(function () use ($datos, $automatica) {
            $paciente = Paciente::whereKey($datos['id_paciente'])->where('id_propietario', $datos['id_propietario'])->lockForUpdate()->first();
            $motivo = $paciente ? self::impedimento($paciente) : 'Seleccione una mascota del propietario.';
            if ($motivo) {
                throw ValidationException::withMessages(['id_paciente' => $motivo]);
            }
            $paquete = Paquete::with('detallePaquetes.servicio.tarifasEspecie')->whereKey($datos['id_paquete'])->lockForUpdate()->firstOrFail();
            [$servicio, $modalidad] = $this->oferta($paquete);
            $precio = PrecioPaqueteBanios::calcular($servicio->precioParaEspecie($paciente->id_especie), $modalidad['sesiones'], (string) $paquete->descuento_porcentaje);
            $manual = (bool) $datos['precio_manual'];
            $final = $manual ? Moneda::decimal(Moneda::centavos($datos['precio_final'])) : $precio['total'];
            $inicio = Carbon::createFromFormat('Y-m-d\TH:i', $datos['inicio'], AgendaCitas::ZONA)->setSecond(0);
            $fin = $inicio->copy()->addMonthNoOverflow()->toDateString();
            $anterior = $datos['id_suscripcion_anterior'] ?? null;
            if ($anterior && ! Suscripcion::whereKey($anterior)->where('id_paciente', $paciente->getKey())->whereNotNull('fecha_pago')->exists()) {
                throw ValidationException::withMessages(['id_suscripcion_anterior' => 'Seleccione una contratación anterior de esta mascota.']);
            }
            if ($automatica) {
                $autorizada = Suscripcion::whereKey($anterior)->where('renovacion_automatica', true)->lockForUpdate()->first();
                if (! $autorizada || Suscripcion::where('id_suscripcion_anterior', $anterior)->exists()) {
                    throw ValidationException::withMessages(['id_suscripcion_anterior' => 'La renovación automática no está autorizada o ya existe una propuesta.']);
                }
                $condicionesRenovacion = ['tipo_renovacion' => 'AUTOMATICA'];
            } else {
                $condicionesRenovacion = [];
            }
            $plan = $this->planificar($datos, $paciente, $servicio->getKey(), $modalidad, $inicio, $fin);
            if ($plan['errores']) {
                throw ValidationException::withMessages(['inicio' => $plan['errores']]);
            }
            $sesiones = $plan['sesiones'];
            $inicio = Carbon::parse($sesiones[0]['fecha_programada_original'], AgendaCitas::ZONA);
            self::validarPeriodo($paciente->getKey(), $inicio->toDateTimeString(), $fin);
            $condiciones = [
                'arquitectura_imp01' => true, 'id_paciente' => $paciente->getKey(), 'id_propietario' => $paciente->id_propietario,
                'id_paquete' => $paquete->getKey(), 'fecha_inicio' => $inicio->toDateString(), 'fecha_fin' => $fin,
                'inicio_programado' => $inicio->toDateTimeString(), 'precio_banio' => $precio['unitario'],
                'descuento_porcentaje' => $precio['descuento'], 'precio_final' => $final, 'precio_manual' => $manual,
                'id_suscripcion_anterior' => $anterior,
            ] + $condicionesRenovacion;
            $huella = hash('sha256', json_encode([$condiciones, $sesiones], JSON_THROW_ON_ERROR));
            $previa = Suscripcion::where('id_paciente', $paciente->getKey())->where('estado', 'PENDIENTE_PAGO')->where('propuesta_huella', $huella)->first();
            if ($previa) {
                return $previa;
            }
            $id = DB::table('suscripciones')->insertGetId($condiciones + [
                'estado' => 'PENDIENTE_PAGO', 'fecha_propuesta' => now(AgendaCitas::ZONA), 'propuesta_huella' => $huella,
            ], 'id_suscripcion');
            DB::table('sesiones_suscripcion')->insert(array_map(fn ($sesion) => $sesion + ['id_suscripcion' => $id], $sesiones));

            return Suscripcion::findOrFail($id);
        }, 3);
    }

    public function consultarAgenda(array $entrada): array
    {
        abort_unless(self::disponible(), 503, 'El esquema IMP01 no está disponible.');
        $datos = $this->validarAgenda($entrada);
        $paciente = Paciente::whereKey($datos['id_paciente'])->where('id_propietario', $datos['id_propietario'])->first();
        if ($motivo = $paciente ? self::impedimento($paciente) : 'Seleccione una mascota del propietario.') {
            throw ValidationException::withMessages(['id_paciente' => $motivo]);
        }
        [$servicio, $modalidad] = $this->oferta(Paquete::with('detallePaquetes.servicio')->findOrFail($datos['id_paquete']));
        $inicio = Carbon::createFromFormat('Y-m-d\TH:i', $datos['inicio'], AgendaCitas::ZONA)->setSecond(0);
        $plan = $this->planificar($datos, $paciente, $servicio->getKey(), $modalidad, $inicio, $inicio->copy()->addMonthNoOverflow()->toDateString());

        return ['turnos' => $plan['turnos']];
    }

    private function validarAgenda(array $datos): array
    {
        return Validator::make($datos, [
            'id_propietario' => ['required', 'integer', 'exists:propietarios,id_persona'],
            'id_paciente' => ['required', 'integer', 'exists:pacientes,id_paciente'],
            'id_paquete' => ['required', 'integer', 'exists:paquetes,id_paquete'],
            'inicio' => ['required', 'date_format:Y-m-d\TH:i'],
            'agenda' => ['nullable', 'array:1,2,3,4'],
            'agenda.*' => ['array:inicio,id_profesional'],
            'agenda.*.inicio' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'agenda.*.id_profesional' => ['nullable', 'integer', 'exists:profesionales,id_persona'],
        ])->validate();
    }

    public static function ofertaDisponible(Paquete $paquete): ?array
    {
        $modalidad = PrecioPaqueteBanios::MODALIDADES[$paquete->tipo_paquete] ?? null;
        $detalle = $paquete->detallePaquetes->count() === 1 ? $paquete->detallePaquetes->first() : null;
        if (! $modalidad || $paquete->estado !== 'ACTIVO' || $paquete->es_promocion
            || ! $detalle?->servicio?->es_banio || $detalle->servicio->estado !== 'ACTIVO'
            || (int) $detalle->cantidad_incluida !== $modalidad['sesiones']) {
            return null;
        }

        return [$detalle->servicio, $modalidad];
    }

    private function oferta(Paquete $paquete): array
    {
        return self::ofertaDisponible($paquete)
            ?? throw ValidationException::withMessages(['id_paquete' => 'Seleccione un plan semanal o quincenal con un servicio de baño activo.']);
    }

    private function planificar(array $datos, Paciente $paciente, int $servicio, array $modalidad, Carbon $inicio, string $fin): array
    {
        $agenda = app(AgendaSesionesSuscripcion::class);
        $minutos = app(DuracionCita::class)->calcular($paciente->getKey(), [$servicio])[$servicio];
        $habilitados = $agenda->habilitados($servicio);
        $sesiones = $turnos = $errores = [];

        for ($numero = 1; $numero <= $modalidad['sesiones']; $numero++) {
            $opcion = $datos['agenda'][$numero] ?? [];
            $base = $inicio->copy()->addDays(($numero - 1) * $modalidad['frecuencia']);
            $limite = $numero === 1 ? $base->toDateString() : min($base->copy()->addDays($modalidad['frecuencia'] - 1)->toDateString(), $fin);
            $turno = isset($opcion['inicio']) ? Carbon::parse($opcion['inicio'], AgendaCitas::ZONA) : $base;
            $hasta = $turno->copy()->addMinutes($minutos);
            $fechaValida = $turno->toDateString() >= $base->toDateString() && $turno->toDateString() <= $limite
                && ($sesiones === [] || $turno->toDateTimeString() >= $sesiones[array_key_last($sesiones)]['hasta']);
            $disponibles = $fechaValida ? $agenda->disponibles($paciente->getKey(), $habilitados, $turno, $hasta) : collect();
            $id = (int) ($opcion['id_profesional'] ?? 0);
            $profesional = $id ? $disponibles->firstWhere('id_persona', $id) : $disponibles->first();
            $alternativas = [];
            if (! $profesional) {
                $alternativas = $agenda->alternativas($paciente->getKey(), $servicio, $habilitados,
                    $fechaValida ? $turno : $base, $fechaValida ? $hasta : $base->copy()->addMinutes($minutos), $limite);
                if ($numero === 1 && ! $alternativas) {
                    $siguiente = $base->copy()->addDay();
                    $alternativas = $agenda->alternativas($paciente->getKey(), $servicio, $habilitados,
                        $siguiente, $siguiente->copy()->addMinutes($minutos), $base->copy()->addDays(7)->toDateString());
                }
            }
            $mensaje = $profesional ? null : $agenda->mensaje($numero, $turno, $disponibles, $alternativas);
            $turnos[] = [
                'numero' => $numero, 'inicio' => $turno->format('Y-m-d\TH:i'), 'mensaje' => $mensaje,
                'asignado' => $profesional ? $agenda::nombre($profesional) : null, 'alternativas' => $alternativas,
                'profesionales' => $disponibles->map(fn ($p) => ['id' => $p->getKey(), 'nombre' => $agenda::nombre($p)])->all(),
            ];
            if ($mensaje) {
                $errores[] = $mensaje;
                continue;
            }
            $sesiones[] = [
                'id_servicio' => $servicio, 'numero_sesion' => $numero, 'fecha_programada_original' => $turno->toDateTimeString(),
                'fecha_limite' => $fin, 'id_profesional_propuesto' => $profesional->getKey(), 'hasta' => $hasta->toDateTimeString(),
            ];
        }

        return ['sesiones' => array_map(fn ($s) => \Illuminate\Support\Arr::except($s, ['hasta']), $sesiones), 'turnos' => $turnos, 'errores' => $errores];
    }

    public static function validarPeriodo(int $paciente, string $inicio, string $fin): void
    {
        if (Suscripcion::where('id_paciente', $paciente)->whereNotNull('fecha_pago')
            ->whereRaw("periodo_efectivo && tsrange(CAST(? AS timestamp), (CAST(? AS date) + 1)::timestamp, '[)')", [$inicio, $fin])->exists()) {
            throw ValidationException::withMessages(['inicio' => 'Ya existe una contratación para parte de este período.']);
        }
    }

    public static function validarProfesional(Profesional $profesional, int $servicio): void
    {
        if ($profesional->estado !== 'ACTIVO' || ! $profesional->servicios()->wherePivot('estado', 'ACTIVO')->where('servicios.id_servicio', $servicio)->exists()) {
            throw ValidationException::withMessages(['id_profesional' => 'Seleccione un profesional activo habilitado para el baño.']);
        }
    }
}
