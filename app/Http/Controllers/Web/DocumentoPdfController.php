<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\CajaPagos\Models\Pago;
use App\Modulos\ClientesMascotas\Models\Paciente;
use App\Modulos\GestionClinica\Models\Receta;
use App\Modulos\ServiciosEspeciales\Models\Cirugia;
use App\Support\Descargas;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

class DocumentoPdfController extends Controller
{
    /**
     * 2.1 — Genera el PDF de la Receta Médica.
     */
    public function recetaPdf(int $id): Response
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();

        $receta = Receta::with([
            'atencionVeterinaria.atencion.paciente.propietario.persona',
            'atencionVeterinaria.atencion.profesionales.persona',
            'detalleRecetas.medicamento',
        ])->findOrFail($id);

        $atencion = $receta->atencionVeterinaria?->atencion;
        $paciente = $atencion?->paciente;
        $propietario = $paciente?->propietario?->persona;
        $profesional = $atencion?->profesional ?? $currentUser;
        $detalles = $receta->detalleRecetas ?? collect();

        $isStaff = $currentUser->hasRole(['SUPER_ADMIN', 'ADMIN', 'VETERINARIO']);
        $isOwner = $currentUser->esCliente() && $paciente && (int) $paciente->id_propietario === (int) $currentUser->id_persona;

        if (! $isOwner && (! $isStaff || request()->routeIs('portal.*'))) {
            abort(403, 'Acceso denegado: solo personal médico o el propietario de la mascota pueden consultar esta receta.');
        }

        return $this->entregar('pdf.receta', [
            'receta' => $receta,
            'atencion' => $atencion,
            'paciente' => $paciente,
            'propietario' => $propietario,
            'profesional' => $profesional,
            'detalles' => $detalles,
        ], "receta-{$receta->id_receta}");
    }

    /**
     * 2.2 — Genera el Comprobante de Pago / Ticket de Caja.
     */
    public function comprobantePagoPdf(int $id): Response
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();

        if (! $currentUser->canAccessModule('caja')) {
            abort(403, 'Acceso denegado al módulo de caja.');
        }

        $pago = Pago::with([
            'cuenta.propietario.persona',
            'detallePagos.metodoPago',
            'pagoAtencions.atencion.paciente',
            'pagoVentas.venta.detalleVentas.producto',
        ])->findOrFail($id);

        return $this->entregar('pdf.comprobante-pago', [
            'pago' => $pago,
            'cuenta' => $pago->cuenta,
            'propietario' => $pago->cuenta?->propietario?->persona,
            'detalles' => $pago->detallePagos,
        ], "ticket-pago-{$pago->id_pago}", [0, 0, 226.77, 500]);
    }

    /**
     * 2.3 — Genera el Carnet de Vacunación A5 horizontal.
     */
    public function carnetVacunacionPdf(int $id): Response
    {
        $paciente = Paciente::with([
            'raza.especie',
            'propietario.persona',
            'atenciones.atencionVeterinaria.procedimientos.vacunacion.administracionMedicamento',
            'atenciones.atencionVeterinaria.procedimientos.desparasitacion',
            'atenciones.participaciones.profesional.persona',
        ])->findOrFail($id);

        if (request()->routeIs('portal.*')) {
            $usuario = Auth::user();
            abort_unless($usuario->esCliente() && (int) $paciente->id_propietario === (int) $usuario->id_persona, 403);
        }

        // Extraer vacunaciones
        $vacunas = collect();
        $desparasitaciones = collect();

        foreach ($paciente->atenciones as $atencion) {
            $prof = $atencion->participaciones->first()?->profesional?->persona?->nombre ?? 'Dr(a). Veterinario';

            if ($vet = $atencion->atencionVeterinaria) {
                foreach ($vet->procedimientos as $proc) {
                    if ($proc->vacunacion) {
                        $vacunas->push([
                            'fecha' => $proc->fecha_hora,
                            'vacuna' => $proc->descripcion ?: 'Vacuna Polivalente',
                            'proxima' => $proc->vacunacion->proxima_dosis,
                            'sitio' => $proc->vacunacion->sitio_aplicacion,
                            'profesional' => $prof,
                        ]);
                    }
                    if ($proc->desparasitacion) {
                        $desparasitaciones->push([
                            'fecha' => $proc->fecha_hora,
                            'producto' => $proc->descripcion ?: 'Antiparasitario amplio espectro',
                            'tipo' => $proc->desparasitacion->tipo ?? 'Interno / Externo',
                            'proxima' => $proc->desparasitacion->proxima_dosis,
                            'profesional' => $prof,
                        ]);
                    }
                }
            }
        }

        return $this->entregar('pdf.carnet-vacunacion', [
            'paciente' => $paciente,
            'propietario' => $paciente->propietario?->persona,
            'vacunas' => $vacunas,
            'desparasitaciones' => $desparasitaciones,
        ], "carnet-{$paciente->id_paciente}", 'a5', 'landscape');
    }

    /**
     * 2.4 — Genera el Consentimiento Informado Quirúrgico y Anestésico en PDF.
     */
    public function consentimientoCirugiaPdf(int $id): Response
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();

        if (! $currentUser->canAccessModule('cirugias') && ! $currentUser->hasRole(['VETERINARIO', 'SUPER_ADMIN'])) {
            abort(403, 'Acceso denegado: solo personal médico o administración puede emitir consentimientos informados.');
        }

        $cirugia = Cirugia::with([
            'procedimiento.atencionVeterinaria.atencion.paciente.propietario.persona',
            'procedimiento.atencionVeterinaria.atencion.paciente.raza.especie',
            'cirujano.persona',
            'anestesista.persona',
        ])->findOrFail($id);

        $procedimiento = $cirugia->procedimiento;
        $atencion = $procedimiento?->atencionVeterinaria?->atencion;
        $paciente = $atencion?->paciente;
        $propietario = $paciente?->propietario?->persona;
        $cirujano = $cirugia->cirujano;
        $anestesista = $cirugia->anestesista;

        return $this->entregar('pdf.consentimiento-cirugia', [
            'cirugia' => $cirugia,
            'procedimiento' => $procedimiento,
            'atencion' => $atencion,
            'paciente' => $paciente,
            'propietario' => $propietario,
            'cirujano' => $cirujano,
            'anestesista' => $anestesista,
        ], "consentimiento-quirurgico-{$cirugia->id_procedimiento}");
    }

    private function entregar(string $vista, array $datos, string $nombre, string|array $papel = 'a4', string $orientacion = 'portrait'): Response
    {
        $formato = request()->query('formato');
        if ($formato === null) {
            return Pdf::loadView($vista, $datos)->setPaper($papel, $orientacion)->stream($nombre.'.pdf');
        }
        abort_unless(is_string($formato) && isset(Descargas::DOCUMENTOS[$formato]), 404);

        return Descargas::documento($nombre, view($vista, $datos)->render(), $formato, $papel, $orientacion);
    }
}
