<?php

namespace App\Modulos\AgendaAtencion\Http\Controllers\Web;

use App\Modulos\AgendaAtencion\Services\AgendaCitas;
use App\Modulos\AgendaAtencion\Services\ProgramarVisita;
use App\Modulos\ClientesMascotas\Models\Paciente;
use App\Modulos\Integraciones\Http\Controllers\Api\RecepcionN8nController;
use App\Modulos\ServiciosProfesionales\Models\Servicio;
use Carbon\Carbon;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class VisitaWebController
{
    public function index(Request $request): View
    {
        RecepcionN8nController::autorizar($request);

        return view('citas.visita', [
            'mascotas' => Paciente::where('estado', 'ACTIVO')->has('propietario')->with('propietario.persona')->orderBy('nombre')->get(),
            'servicios' => Servicio::where('estado', 'ACTIVO')->orderBy('categoria')->orderBy('nombre')->get(),
        ]);
    }

    public function planificar(Request $request, ProgramarVisita $programar): View|RedirectResponse
    {
        $vista = $this->index($request);
        $datos = $request->validate([
            'mascota' => ['required', 'integer'], 'primero' => ['required', 'integer'],
            'otros' => ['nullable', 'array', 'max:4'],
            'otros.*' => ['required', 'integer', 'distinct', 'different:primero'],
            'inicio' => ['required', 'date_format:Y-m-d\TH:i'],
        ]);
        $mascota = Paciente::where('estado', 'ACTIVO')->has('propietario')->findOrFail($datos['mascota']);
        try {
            $plan = $programar->planificar($mascota, [(int) $datos['primero'], ...array_map('intval', $datos['otros'] ?? [])],
                Carbon::parse($datos['inicio'], AgendaCitas::ZONA));
        } catch (HttpExceptionInterface $error) {
            return back()->withErrors(['inicio' => $error->getMessage()])->withInput();
        }

        $plan['usuario'] = $request->user()->getKey();
        $plan['vence'] = now()->addMinutes(10)->timestamp;

        return $vista->with(['plan' => $plan, 'seleccion' => $datos, 'propuesta' => Crypt::encrypt($plan)]);
    }

    public function confirmar(Request $request, ProgramarVisita $programar): RedirectResponse
    {
        RecepcionN8nController::autorizar($request);
        $datos = $request->validate([
            'propuesta' => ['required', 'string', 'max:24000'], 'aceptar_parcial' => ['sometimes', 'accepted'],
            'incluidos' => ['required', 'array', 'list', 'min:1', 'max:5'],
            'incluidos.*' => ['required', 'integer', 'distinct'],
        ]);
        try {
            $plan = Crypt::decrypt($datos['propuesta']);
        } catch (DecryptException) {
            return to_route('citas.visita')->withErrors(['propuesta' => 'Consulta nuevamente la disponibilidad.']);
        }
        if (($plan['usuario'] ?? null) !== $request->user()->getKey() || ($plan['vence'] ?? 0) < now()->timestamp
            || empty($plan['sesiones']) || (! empty($plan['faltantes']) && ! $request->boolean('aceptar_parcial'))) {
            return to_route('citas.visita')->withErrors(['propuesta' => 'Consulta nuevamente la disponibilidad y confirma los servicios que deseas reservar.']);
        }
        $incluidos = array_map('intval', $datos['incluidos']);
        if (array_diff($incluidos, array_column($plan['sesiones'], 'id_servicio'))) {
            return to_route('citas.visita')->withErrors(['propuesta' => 'Selecciona los servicios de la propuesta vigente.']);
        }
        $plan['sesiones'] = array_values(array_filter($plan['sesiones'], fn ($s) => in_array($s['id_servicio'], $incluidos, true)));
        $mascota = Paciente::where('estado', 'ACTIVO')->findOrFail($plan['mascota']);
        try {
            $estados = array_count_values($programar->confirmar($mascota, $plan));
        } catch (HttpExceptionInterface|\Illuminate\Validation\ValidationException $error) {
            return to_route('citas.visita')->withErrors(['propuesta' => $error->getMessage().' Revisa los horarios y vuelve a intentar.']);
        }

        return to_route('citas.visita')->with('success', 'Citas confirmadas: '.($estados['CONFIRMADA'] ?? 0)
            .'. Solicitudes pendientes de aprobación: '.($estados['PENDIENTE'] ?? 0).'.');
    }
}
