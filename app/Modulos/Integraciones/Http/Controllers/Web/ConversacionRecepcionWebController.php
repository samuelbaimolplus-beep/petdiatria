<?php

namespace App\Modulos\Integraciones\Http\Controllers\Web;

use App\Modulos\Integraciones\Http\Controllers\Api\RecepcionN8nController;
use App\Modulos\Integraciones\Models\ContactoRecepcionN8n as Contacto;
use App\Modulos\Integraciones\Services\ConversacionRecepcionN8n;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ConversacionRecepcionWebController
{
    public function show(Request $request, Contacto $contacto): View
    {
        return $this->historial($request, $contacto, 'citas.conversacion-recepcion');
    }

    public function mensajes(Request $request, Contacto $contacto): View
    {
        return $this->historial($request, $contacto, 'citas.partials.mensajes-recepcion');
    }

    public function atender(Request $request, Contacto $contacto, ConversacionRecepcionN8n $chat): RedirectResponse
    {
        $id = $this->autorizar($request, $contacto);

        return $this->ejecutar($contacto, fn () => $chat->atender($contacto, $id));
    }

    public function enviar(Request $request, Contacto $contacto, ConversacionRecepcionN8n $chat): RedirectResponse
    {
        $id = $this->autorizar($request, $contacto);
        $datos = $request->validate([
            'texto' => ['required', 'string', 'max:3000'],
            'clave' => ['required', 'uuid'],
        ]);

        return $this->ejecutar($contacto, fn () => $chat->responder($contacto, $id, $datos['clave'], $datos['texto']));
    }

    public function cerrar(Request $request, Contacto $contacto, ConversacionRecepcionN8n $chat): RedirectResponse
    {
        $id = $this->autorizar($request, $contacto);

        return $this->ejecutar($contacto, fn () => $chat->cerrar($contacto, $id));
    }

    public function leer(Request $request, Contacto $contacto): RedirectResponse
    {
        $id = $this->autorizar($request, $contacto);
        abort_unless((int) $contacto->id_recepcionista === $id, 403);
        $datos = $request->validate([
            'mensajes' => ['required', 'array', 'list', 'max:30'],
            'mensajes.*' => ['required', 'integer', 'min:1'],
        ]);
        $contacto->mensajes()->whereIn('id_mensaje', $datos['mensajes'])->where('remitente', 'PROPIETARIO')
            ->whereNull('leido_en')->update(['leido_en' => now()]);

        return back();
    }

    public function reintentar(Request $request, Contacto $contacto, int $mensaje, ConversacionRecepcionN8n $chat): RedirectResponse
    {
        $id = $this->autorizar($request, $contacto);

        return $this->ejecutar($contacto, fn () => $chat->reintentar($contacto, $id, $mensaje));
    }

    private function historial(Request $request, Contacto $contacto, string $vista): View
    {
        $id = $this->autorizar($request, $contacto);
        $contacto->load(['propietario.persona', 'recepcionista.persona']);

        return view($vista, [
            'contacto' => $contacto,
            'claveMensaje' => (string) Str::uuid(),
            'asignada' => (int) $contacto->id_recepcionista === $id,
            'mensajes' => $contacto->mensajes()->with('recepcionista.persona')->latest('id_mensaje')->paginate(30),
        ]);
    }

    private function ejecutar(Contacto $contacto, Closure $accion): RedirectResponse
    {
        $destino = redirect()->route('citas.contactos-n8n.show', $contacto);
        try {
            $accion();
        } catch (HttpException $e) {
            if ($e->getStatusCode() !== 409) {
                throw $e;
            }

            return $destino->withErrors(['conversacion' => $e->getMessage()])->withInput();
        }

        return $destino;
    }

    private function autorizar(Request $request, Contacto $contacto): int
    {
        RecepcionN8nController::autorizar($request);
        abort_unless(ConversacionRecepcionN8n::habilitado($contacto->id_propietario, $contacto->canal_id), 404);

        return $request->user()->getKey();
    }
}
