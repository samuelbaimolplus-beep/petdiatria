<?php

namespace App\Modulos\Integraciones\Http\Controllers\Web;

use App\Modulos\Integraciones\Http\Controllers\Api\RecepcionN8nController;
use App\Modulos\Integraciones\Models\ContactoRecepcionN8n;
use App\Modulos\Integraciones\Models\SolicitudCitaN8n;
use App\Modulos\Integraciones\Services\ReservarCitaN8n;
use App\Modulos\Integraciones\Services\ConversacionRecepcionN8n;
use App\Modulos\ServiciosProfesionales\Models\Servicio;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\HttpException;

class SolicitudN8nWebController
{
    public function index(Request $request): View
    {
        RecepcionN8nController::autorizar($request);

        return view('citas.solicitudes-n8n', [
            'solicitudes' => SolicitudCitaN8n::where('estado', 'PENDIENTE')
                ->when($request->integer('solicitud'), fn ($q, $id) => $q->whereKey($id))
                ->with(['mascota.propietario.persona', 'servicio', 'profesional.persona'])
                ->orderBy('inicio')->paginate(20, pageName: 'citas')->withQueryString(),
            'contactos' => $this->contactos($request),
            'servicios' => $request->user()->hasRole(['ADMIN', 'SUPER_ADMIN'])
                ? Servicio::where('estado', 'ACTIVO')->orderBy('nombre')->get() : collect(),
        ]);
    }

    private function contactos(Request $request): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        $contactos = ContactoRecepcionN8n::with(['propietario.persona', 'mascota', 'servicio'])
            ->when($request->integer('contacto'), fn ($q, $id) => $q->whereKey($id));
        if (! config('services.n8n.recepcion_chat_activo')) {
            return $contactos->whereNull('atendido_en')->orderBy('id_contacto')->paginate(20, pageName: 'contactos');
        }

        $estado = $request->query('estado_contactos');
        $contactos->with('recepcionista.persona')->withCount(['mensajes as pendientes_lectura' => fn ($q) => $q
            ->where('remitente', 'PROPIETARIO')->whereNull('leido_en')]);
        if ($estado === ContactoRecepcionN8n::CERRADA) {
            $contactos->where('estado_chat', ContactoRecepcionN8n::CERRADA);
        } else {
            $contactos->whereIn('estado_chat', [ContactoRecepcionN8n::PENDIENTE, ContactoRecepcionN8n::EN_ATENCION]);
        }

        return $contactos->orderByDesc('id_contacto')->paginate(20, pageName: 'contactos')->withQueryString();
    }

    public function aprobar(Request $request, ReservarCitaN8n $reservar, int $id): RedirectResponse
    {
        RecepcionN8nController::autorizar($request);

        try {
            $reservar->aprobar($id);
        } catch (ValidationException|HttpException $exception) {
            $mensaje = $exception instanceof ValidationException ? $exception->validator->errors()->first() : $exception->getMessage();

            return back()->withErrors(['solicitud' => ($mensaje ?: 'No se pudo confirmar la solicitud.').' Coordina otro horario con el propietario.']);
        }

        return back()->with('success', 'Cita confirmada.');
    }

    public function rechazar(Request $request, ReservarCitaN8n $reservar, int $id): RedirectResponse
    {
        RecepcionN8nController::autorizar($request);
        try {
            $reservar->rechazar($id);
        } catch (HttpException $exception) {
            return back()->withErrors(['solicitud' => $exception->getMessage()]);
        }

        return back()->with('success', 'Solicitud rechazada.');
    }

    public function otroHorario(Request $request, ReservarCitaN8n $reservar, int $id): RedirectResponse
    {
        RecepcionN8nController::autorizar($request);
        if (! $reservar->pedirOtroHorario($id)) {
            return back()->withErrors(['solicitud' => 'La solicitud debe estar pendiente y el propietario debe tener los avisos de Telegram habilitados.']);
        }

        return back()->with('success', 'El aviso para elegir otro horario quedó registrado.');
    }

    public function atender(Request $request, int $id): RedirectResponse
    {
        RecepcionN8nController::autorizar($request);
        $contacto = ContactoRecepcionN8n::findOrFail($id);
        abort_if(ConversacionRecepcionN8n::habilitado($contacto->id_propietario, $contacto->canal_id), 409);
        $cambios = ['atendido_en' => now()];
        if (config('services.n8n.recepcion_chat_activo')) {
            $cambios['estado_chat'] = ContactoRecepcionN8n::CERRADA;
        }
        ContactoRecepcionN8n::whereKey($id)->whereNull('atendido_en')->update($cambios);

        return back()->with('success', 'Contacto marcado como atendido.');
    }

    public function modalidad(Request $request, int $id): RedirectResponse
    {
        app(RecepcionN8nController::class)->modalidad($request, $id);

        return back()->with('success', 'Modalidad actualizada.');
    }
}
