<?php

namespace App\Modulos\ServiciosEspeciales\Services;

use App\Modulos\AdministracionSeguridad\Models\Cuenta;
use App\Modulos\AdministracionSeguridad\Services\AuditService;
use App\Modulos\AgendaAtencion\Models\Cita;
use App\Modulos\AgendaAtencion\Services\AgendaCitas;
use App\Modulos\AgendaAtencion\Services\DuracionCita;
use App\Modulos\CajaPagos\Models\MetodoPago;
use App\Modulos\CajaPagos\Services\ControlCaja;
use App\Modulos\CajaPagos\Services\Moneda;
use App\Modulos\CajaPagos\Services\SesionesCaja;
use App\Modulos\ClientesMascotas\Models\Paciente;
use App\Modulos\ServiciosEspeciales\Models\Suscripcion;
use App\Modulos\ServiciosProfesionales\Models\Profesional;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ContratarSuscripcion
{
    public function sesiones(Suscripcion $suscripcion): Collection
    {
        return DB::table('sesiones_suscripcion as s')->join('servicios as servicio', 'servicio.id_servicio', '=', 's.id_servicio')
            ->leftJoin('citas', 'citas.id_cita', '=', 's.id_cita')
            ->leftJoin('personas as profesional', fn ($join) => $join
                ->whereRaw('profesional.id_persona = coalesce(citas.id_profesional, s.id_profesional_propuesto)'))
            ->where('s.id_suscripcion', $suscripcion->getKey())->orderBy('s.numero_sesion')
            ->get(['s.*', 'servicio.nombre', 'citas.fecha_hora_inicio', 'profesional.nombre as profesional_nombre', 'profesional.apellido1 as profesional_apellido']);
    }

    public function cambiarProfesional(Suscripcion $suscripcion, int $idSesion, ?int $preferido): void
    {
        DB::transaction(function () use ($suscripcion, $idSesion, $preferido) {
            $s = Suscripcion::whereKey($suscripcion->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($s->estado === 'PENDIENTE_PAGO' && ! $s->fecha_pago, 422, 'La propuesta debe estar pendiente. Para una sesión contratada, use la reprogramación.');
            $consulta = DB::table('sesiones_suscripcion')->where('id_suscripcion', $s->getKey())->where('id_sesion', $idSesion);
            $sesion = (clone $consulta)->lockForUpdate()->first();
            abort_unless($sesion, 404);
            $inicio = Carbon::parse($sesion->fecha_programada_original, AgendaCitas::ZONA);
            $minutos = app(DuracionCita::class)->calcular($s->id_paciente, [$sesion->id_servicio])[$sesion->id_servicio];
            $profesional = app(AgendaSesionesSuscripcion::class)->seleccionar($s->id_paciente, $sesion->id_servicio, $inicio,
                $inicio->copy()->addMinutes($minutos), $sesion->numero_sesion, $preferido, limite: $s->fecha_fin);
            $consulta->update(['id_profesional_propuesto' => $profesional->getKey()]);
            AuditService::log('ASIGNAR_PROFESIONAL_SESION', 'SUSCRIPCIONES', [
                'sesion' => $idSesion, 'profesional_anterior' => $sesion->id_profesional_propuesto, 'profesional' => $profesional->getKey(),
            ], $s);
        }, 3);
    }

    public function confirmar(Suscripcion $suscripcion, int $pagador, array $medios): void
    {
        app(ControlCaja::class)->ejecutar(function () use ($suscripcion, $pagador, $medios) {
            $s = Suscripcion::whereKey($suscripcion->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($s->arquitectura_imp01, 404);
            if ($s->id_pago) {
                return;
            }
            $contrato = DB::table('contratos_suscripcion')->where('id_suscripcion', $s->getKey());
            $registro = (clone $contrato)->lockForUpdate()->first();
            abort_unless($s->estado === 'PENDIENTE_PAGO' && $registro, 422, 'La propuesta debe estar pendiente y tener un contrato emitido.');
            $paciente = Paciente::whereKey($s->id_paciente)->lockForUpdate()->firstOrFail();
            $motivo = ProponerSuscripcion::impedimento($paciente);
            if ($motivo || (int) $paciente->id_propietario !== (int) $s->id_propietario) {
                throw ValidationException::withMessages(['id_paciente' => $motivo ?? 'El propietario de la mascota cambió.']);
            }
            ProponerSuscripcion::validarPeriodo($paciente->getKey(), $s->inicio_programado, $s->fecha_fin);
            $total = array_sum(array_map(fn ($m) => Moneda::centavos($m['monto']), $medios));
            if ($total !== Moneda::centavos($s->precio_final)) {
                throw ValidationException::withMessages(['medios' => 'Registre el importe completo del contrato.']);
            }
            $metodos = MetodoPago::whereKey(array_column($medios, 'id_metodo_pago'))->orderBy('id_metodo_pago')->lockForUpdate()->get();
            if ($metodos->count() !== count($medios) || $metodos->contains(fn ($m) => $m->estado !== 'ACTIVO' || str_contains(strtoupper($m->nombre), 'PAYPAL'))) {
                throw ValidationException::withMessages(['medios' => 'Seleccione medios activos de pago presencial.']);
            }
            $datosCaja = app(SesionesCaja::class)->datosMovimiento(
                $metodos->contains(fn (MetodoPago $metodo) => SesionesCaja::efectivo($metodo->nombre)),
            );
            $sesiones = $this->sesiones($s);
            $condiciones = json_decode($registro->condiciones, true, flags: JSON_THROW_ON_ERROR);
            abort_unless(in_array($sesiones->count(), [2, 4], true)
                && count($condiciones['sesiones'] ?? []) === $sesiones->count(), 422, 'Revise las sesiones y vuelva a emitir una propuesta completa.');
            Profesional::whereKey($sesiones->pluck('id_profesional_propuesto')->unique()->values()->all())
                ->orderBy('id_persona')->lockForUpdate()->get();
            $agenda = app(AgendaCitas::class);
            $asignaciones = app(AgendaSesionesSuscripcion::class);
            $ids = $sesiones->pluck('id_servicio')->unique()->values()->all();
            $duraciones = app(DuracionCita::class)->calcular($paciente->getKey(), $ids);
            $reservas = [];
            $errores = [];
            foreach ($sesiones as $sesion) {
                $inicio = Carbon::parse($sesion->fecha_programada_original, AgendaCitas::ZONA);
                $fin = $inicio->copy()->addMinutes($duraciones[$sesion->id_servicio]);
                try {
                    $asignaciones->seleccionar($paciente->getKey(), $sesion->id_servicio, $inicio, $fin,
                        $sesion->numero_sesion, $sesion->id_profesional_propuesto, limite: $s->fecha_fin);
                    $reservas[] = [$sesion, $inicio, $fin];
                } catch (ValidationException $e) {
                    $errores = array_merge($errores, $e->errors()['fecha_hora']);
                }
            }
            if ($errores) {
                throw ValidationException::withMessages(['fecha_hora' => $errores]);
            }
            foreach ($reservas as [$sesion, $inicio, $fin]) {
                try {
                    $agenda->reservar($sesion->id_profesional_propuesto, $inicio, $fin, null, function () use ($s, $sesion, $inicio, $fin) {
                        $cita = Cita::create([
                            'id_paciente' => $s->id_paciente, 'id_profesional' => $sesion->id_profesional_propuesto,
                            'fecha_hora_inicio' => $inicio, 'fecha_hora_fin' => $fin, 'estado' => 'CONFIRMADA', 'origen' => 'PRESENCIAL',
                        ]);
                        $cita->servicios()->attach($sesion->id_servicio, ['costo_estimado' => 0]);
                        DB::table('sesiones_suscripcion')->where('id_sesion', $sesion->id_sesion)->update(['id_cita' => $cita->getKey()]);
                    }, pacienteId: $paciente->getKey());
                } catch (ValidationException $e) {
                    throw ValidationException::withMessages(['fecha_hora' => 'Sesión '.$sesion->numero_sesion.': '.$e->getMessage()]);
                }
            }

            $ahora = now(AgendaCitas::ZONA);
            $cuenta = Cuenta::firstOrCreate(['id_propietario' => $s->id_propietario], ['fecha_apertura' => $ahora->toDateString(), 'estado' => 'ACTIVA']);
            abort_unless($cuenta->estado === 'ACTIVA', 422, 'La cuenta del propietario debe estar activa.');
            $concepto = 'Contratación de suscripción #'.$s->getKey();
            $cargo = DB::table('cargos')->insertGetId([
                'id_cuenta' => $cuenta->getKey(), 'fecha_hora' => $ahora, 'concepto' => $concepto,
                'monto' => $s->precio_final, 'descuento' => 0, 'estado' => 'PAGADO',
            ], 'id_cargo');
            $pago = DB::table('pagos')->insertGetId([
                'id_cuenta' => $cuenta->getKey(), 'fecha_hora' => $ahora, 'concepto' => $concepto,
                'estado' => 'COMPLETADO', 'es_anticipo' => false, 'id_persona_pagador' => $pagador,
            ] + $datosCaja, 'id_pago');
            foreach ($medios as $medio) {
                DB::table('detalle_pagos')->insert($medio + ['id_pago' => $pago]);
            }
            DB::table('suscripciones')->where('id_suscripcion', $s->getKey())->update([
                'id_cargo' => $cargo, 'id_pago' => $pago, 'fecha_pago' => $ahora, 'fecha_contratacion' => $ahora,
                'estado' => 'PROGRAMADA',
            ]);
            DB::table('aplicacion_pagos')->insert(['id_cargo' => $cargo, 'id_pago' => $pago, 'monto_aplicado' => $s->precio_final]);
            $contrato->update(['fecha_aceptacion' => $ahora, 'id_persona_acepta' => $s->id_propietario]);
        });
    }
}
