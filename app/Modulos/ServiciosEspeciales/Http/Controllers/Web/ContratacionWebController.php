<?php

namespace App\Modulos\ServiciosEspeciales\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modulos\AdministracionSeguridad\Services\AuditService;
use App\Modulos\AgendaAtencion\Services\AgendaCitas;
use App\Modulos\ServiciosEspeciales\Services\RecuperarSesion;
use App\Modulos\ServiciosProfesionales\Models\Profesional;
use App\Modulos\CajaPagos\Models\MetodoPago;
use App\Modulos\ServiciosEspeciales\Models\Suscripcion;
use App\Modulos\ServiciosEspeciales\Services\AccesoSuscripciones;
use App\Modulos\ServiciosEspeciales\Services\ContratarSuscripcion;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Illuminate\View\View;

class ContratacionWebController extends Controller
{
    public function show(Request $request, Suscripcion $suscripcion, ContratarSuscripcion $contratacion): View
    {
        $this->autorizar($request, $suscripcion);
        $sesiones = $contratacion->sesiones($suscripcion);
        $contrato = DB::table('contratos_suscripcion')->where('id_suscripcion', $suscripcion->getKey())->first();
        $metodos = MetodoPago::where('estado', 'ACTIVO')->orderBy('nombre')->get()
            ->reject(fn ($metodo) => str_contains(strtoupper($metodo->nombre), 'PAYPAL'))->values();

        $profesionales = Profesional::with(['persona', 'servicios' => fn ($q) => $q->where('profesional_servicio.estado', 'ACTIVO')])->where('estado', 'ACTIVO')->orderBy('id_persona')->get();
        $recuperacion = app(RecuperarSesion::class);
        foreach ($sesiones as $sesion) {
            $sesion->limite_recuperacion = $recuperacion->limite($sesion, $suscripcion);
        }

        return view('paquetes.contratacion', compact('suscripcion', 'sesiones', 'contrato', 'metodos', 'profesionales'));
    }

    public function contrato(Request $request, Suscripcion $suscripcion, ContratarSuscripcion $contratacion): Response
    {
        $this->autorizar($request, $suscripcion);

        return DB::transaction(function () use ($suscripcion, $contratacion) {
            $s = Suscripcion::whereKey($suscripcion->getKey())->lockForUpdate()->firstOrFail();
            $contrato = DB::table('contratos_suscripcion')->where('id_suscripcion', $s->getKey())->first();
            abort_unless($contrato || $s->estado === 'PENDIENTE_PAGO', 422);
            $sesiones = $contratacion->sesiones($s);
            abort_unless($contrato || in_array($sesiones->count(), [2, 4], true), 422, 'La propuesta debe tener todas las sesiones.');
            $condiciones = [
                'mascota' => $s->paciente->nombre,
                'propietario' => DB::table('personas')->where('id_persona', $s->id_propietario)->first(['nombre', 'apellido1', 'apellido2']),
                'fecha_inicio' => $s->fecha_inicio, 'fecha_fin' => $s->fecha_fin,
                'precio_banio' => $s->precio_banio, 'descuento_porcentaje' => $s->descuento_porcentaje,
                'precio_final' => $s->precio_final, 'precio_manual' => (bool) $s->precio_manual,
                'sesiones' => $sesiones->map(fn ($sesion) => ['servicio' => $sesion->nombre, 'inicio' => $sesion->fecha_programada_original])->all(),
            ];
            $fecha = $contrato?->fecha_emision ?? now()->toDateTimeString();
            if ($contrato) {
                $condiciones = json_decode($contrato->condiciones, true, flags: JSON_THROW_ON_ERROR) + $condiciones;
            }
            $pdf = Pdf::loadView('pdf.contrato-suscripcion', ['condiciones' => $condiciones, 'fecha' => $fecha, 'id' => $s->getKey()])
                ->download('contrato-suscripcion-'.$s->getKey().'.pdf')->header('Cache-Control', 'private, no-store');

            if (! $contrato) {
                DB::table('contratos_suscripcion')->insert([
                    'id_suscripcion' => $s->getKey(), 'fecha_emision' => $fecha,
                    'condiciones' => json_encode($condiciones, JSON_THROW_ON_ERROR),
                ]);
            }

            return $pdf;
        });
    }

    public function confirmar(Request $request, Suscripcion $suscripcion, ContratarSuscripcion $contratacion): RedirectResponse
    {
        $this->autorizar($request, $suscripcion);
        $datos = $request->validate([
            'firma' => ['accepted'],
            'id_persona_pagador' => ['required', 'integer', 'exists:personas,id_persona'],
            'medios' => ['required', 'array', 'min:1', 'max:10'],
            'medios.*' => ['required', 'array:id_metodo_pago,monto'],
            'medios.*.id_metodo_pago' => ['required', 'integer', 'distinct', 'exists:metodos_pago,id_metodo_pago'],
            'medios.*.monto' => ['required', 'numeric', 'decimal:0,2', 'between:0.01,99999999.99'],
        ]);
        $contratacion->confirmar($suscripcion, $datos['id_persona_pagador'], $datos['medios']);

        return back()->with('success', 'Contratación confirmada. Se registraron el pago completo y las reservas.');
    }

    public function descartar(Request $request, Suscripcion $suscripcion): RedirectResponse
    {
        $this->autorizar($request, $suscripcion);
        $datos = $request->validate(['motivo' => ['required', 'string', 'max:2000']]);
        DB::transaction(function () use ($request, $suscripcion, $datos) {
            $s = Suscripcion::whereKey($suscripcion->getKey())->lockForUpdate()->firstOrFail();
            if ($s->estado !== 'PENDIENTE_PAGO' || $s->id_pago || $s->fecha_pago || $s->id_cargo) {
                throw ValidationException::withMessages(['motivo' => 'Solo se puede descartar una propuesta impaga y sin cargo.']);
            }
            $s->forceFill([
                'estado' => 'DESCARTADA', 'fecha_descarte' => now(AgendaCitas::ZONA),
                'id_usuario_descarte' => $request->user()->getKey(), 'motivo_descarte' => $datos['motivo'],
            ])->save();
            AuditService::log('DESCARTAR_PROPUESTA', 'SUSCRIPCIONES', ['motivo' => $datos['motivo']], $s);
        });

        return back()->with('success', 'Propuesta descartada.');
    }

    public function renovacionAutomatica(Request $request, Suscripcion $suscripcion): RedirectResponse
    {
        $this->autorizar($request, $suscripcion);
        $datos = $request->validate(['autorizada' => ['required', 'boolean']]);
        DB::transaction(function () use ($suscripcion, $datos) {
            $s = Suscripcion::whereKey($suscripcion->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($s->fecha_pago, 422, 'La suscripción debe estar contratada.');
            $s->forceFill(['renovacion_automatica' => (bool) $datos['autorizada']])->save();
            AuditService::log('AUTORIZAR_RENOVACION_AUTOMATICA', 'SUSCRIPCIONES', $datos, $s);
        });

        return back()->with('success', 'Preferencia de renovación registrada.');
    }

    public function asignarProfesional(Request $request, Suscripcion $suscripcion, int $sesion, ContratarSuscripcion $contratacion): RedirectResponse
    {
        $this->autorizar($request, $suscripcion);
        $datos = $request->validate(['id_profesional' => ['nullable', 'integer', 'exists:profesionales,id_persona']]);
        $contratacion->cambiarProfesional($suscripcion, $sesion, $datos['id_profesional'] ?? null);

        return back()->with('success', 'Profesional de la sesión actualizado.');
    }

    public function recuperar(Request $request, Suscripcion $suscripcion, int $sesion, RecuperarSesion $recuperacion): RedirectResponse
    {
        $this->autorizar($request, $suscripcion);
        $datos = $request->validate([
            'id_profesional' => ['nullable', 'integer', 'exists:profesionales,id_persona'],
            'inicio' => ['required', 'date_format:Y-m-d\TH:i'],
        ]);
        $recuperacion->programar($suscripcion, $sesion, $datos['id_profesional'] ?? null, $datos['inicio']);

        return back()->with('success', 'La sesión quedó programada para recuperación.');
    }

    public function adjuntarFirmado(Request $request, Suscripcion $suscripcion): RedirectResponse
    {
        $this->autorizar($request, $suscripcion);
        $request->validate(['archivo' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240']]);

        $ruta = $request->file('archivo')->store('contratos-suscripcion/'.$suscripcion->getKey(), 'local');
        abort_unless($ruta, 503, 'No se pudo guardar el contrato.');
        try {
            DB::transaction(function () use ($suscripcion, $ruta) {
                Suscripcion::whereKey($suscripcion->getKey())->lockForUpdate()->firstOrFail();
                $consulta = DB::table('contratos_suscripcion')->where('id_suscripcion', $suscripcion->getKey());
                $contrato = (clone $consulta)->lockForUpdate()->first();
                abort_unless($contrato, 404);
                $consulta->update(['archivo_firmado' => $ruta]);
                AuditService::log('ADJUNTAR_CONTRATO_FIRMADO', 'SUSCRIPCIONES', [
                    'id_contrato' => $contrato->id_contrato, 'archivo_previo' => $contrato->archivo_firmado, 'archivo' => $ruta,
                ], $suscripcion);
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($ruta);
            throw $e;
        }

        return back()->with('success', 'Contrato firmado adjuntado.');
    }

    public function firmado(Request $request, Suscripcion $suscripcion): StreamedResponse
    {
        $this->autorizar($request, $suscripcion);
        $ruta = DB::table('contratos_suscripcion')->where('id_suscripcion', $suscripcion->getKey())->value('archivo_firmado');
        abort_unless(is_string($ruta) && $ruta !== '' && Storage::disk('local')->exists($ruta), 404);

        return Storage::disk('local')->download($ruta, 'contrato-firmado-'.$suscripcion->getKey().'.'.pathinfo($ruta, PATHINFO_EXTENSION), [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function autorizar(Request $request, Suscripcion $suscripcion): void
    {
        abort_unless(AccesoSuscripciones::recepcion($request->user()), 403);
        abort_unless($suscripcion->arquitectura_imp01, 404);
    }
}
