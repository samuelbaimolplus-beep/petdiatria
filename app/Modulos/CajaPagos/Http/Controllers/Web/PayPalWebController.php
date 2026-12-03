<?php

namespace App\Modulos\CajaPagos\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Mail\EnlacePagoPayPal;
use App\Modulos\AgendaAtencion\Models\Atencion;
use App\Modulos\CajaPagos\Models\PagoPayPal;
use App\Modulos\CajaPagos\Services\PagoPayPalService;
use App\Modulos\CajaPagos\Services\PayPalClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

class PayPalWebController extends Controller
{
    public function create(Request $request, PayPalClient $client): View
    {
        $atencion = $request->filled('id_atencion')
            ? Atencion::with('paciente.propietario.persona')->findOrFail($request->integer('id_atencion')) : null;

        return view('caja.paypal.create', [
            'atencion' => $atencion,
            'configurado' => $client->isConfigured(),
            'tipoCambio' => config('paypal.bob_per_usd'),
            'intentos' => PagoPayPal::query()
                ->when($atencion, fn ($query) => $query->where('id_atencion', $atencion->id_atencion))
                ->latest()->limit(25)->get(),
        ]);
    }

    public function store(Request $request, PagoPayPalService $service): RedirectResponse
    {
        $data = $request->validate([
            'id_atencion' => ['required', 'integer', 'exists:atenciones,id_atencion'],
            'monto' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:99999999.99'],
            'descuento' => ['nullable', 'numeric', 'min:0', 'max:0'],
            'observaciones' => ['nullable', 'string', 'max:500'],
        ]);
        try {
            $intento = $service->crear(Atencion::findOrFail($data['id_atencion']), (string) $data['monto'],
                $request->user()->id_usuario, $data['observaciones'] ?? null);
        } catch (RuntimeException $e) {
            return redirect()->route('caja.paypal.create', ['id_atencion' => $data['id_atencion']])
                ->withErrors(['paypal' => $e->getMessage().' Recupera el intento desde el historial.']);
        }

        return redirect()->route('caja.paypal.show', $intento);
    }

    public function show(PagoPayPal $intento): View
    {
        $intento->loadMissing('atencion.paciente.propietario.persona');

        return view('caja.paypal.show', ['intento' => $intento, 'mensaje' => session('paypal_mensaje'), 'publico' => false]);
    }

    public function enviarCorreo(PagoPayPal $intento, PayPalClient $client): RedirectResponse
    {
        if ($intento->estado !== 'PENDIENTE' || $intento->id_pago || ! $intento->proveedor_order_id) {
            return back()->withErrors(['correo' => 'El enlace ya no está disponible para enviarse.']);
        }
        $intento->loadMissing('atencion.paciente.propietario.persona');
        $persona = $intento->atencion?->paciente?->propietario?->persona;
        if (! $persona || ! filter_var($persona->email, FILTER_VALIDATE_EMAIL)) {
            return back()->withErrors(['correo' => 'El propietario no tiene un correo válido registrado. Actualiza su ficha antes de enviar el enlace.']);
        }
        if (! app()->runningUnitTests() && in_array(config('mail.default'), ['log', 'array'], true)) {
            return back()->withErrors(['correo' => 'El servicio de correo no está configurado para enviar mensajes.']);
        }

        try {
            $url = $client->approvalUrl(['links' => [['rel' => 'approve', 'href' => $intento->approval_url]]]);
            $sent = Mail::to($persona->email)->send(new EnlacePagoPayPal((string) $persona->nombre, $intento->monto_bob, $intento->monto_usd, $url));
            if (! app()->runningUnitTests() && $sent === null) {
                throw new RuntimeException('No se aceptó el mensaje.');
            }
        } catch (\Throwable) {
            return back()->withErrors(['correo' => 'No se pudo enviar el enlace. Revisa la configuración de correo e inténtalo de nuevo.']);
        }

        return back()->with('paypal_mensaje', 'El enlace se envió al correo registrado del propietario.');
    }

    public function sync(PagoPayPal $intento, PagoPayPalService $service): RedirectResponse
    {
        try {
            $service->sincronizar($intento);
        } catch (RuntimeException $e) {
            return back()->withErrors(['paypal' => $e->getMessage()]);
        }

        return redirect()->route('caja.paypal.show', $intento)->with('paypal_mensaje', 'Estado consultado directamente con PayPal Sandbox.');
    }

    public function retorno(Request $request, string $id, string $token, PagoPayPalService $service): Response
    {
        $intento = $this->publicIntent($id, $token);
        abort_unless(is_string($request->query('token')) && hash_equals((string) $intento->proveedor_order_id, $request->query('token')), 400);
        $mensaje = 'Estado verificado con PayPal Sandbox.';
        try {
            $intento = $service->sincronizar($intento);
        } catch (RuntimeException|ValidationException) {
            $mensaje = 'Todavía no se pudo confirmar el resultado. Recepción puede consultar el estado; evita generar otro pago.';
        }

        return $this->publicResponse($intento, $mensaje);
    }

    public function cancelado(string $id, string $token): Response
    {
        $intento = $this->publicIntent($id, $token);

        // Volver por cancel_url no es evidencia de anulación ni revierte un cobro confirmado.
        return $this->publicResponse($intento, 'Regresaste del proceso de pago. Este regreso no modifica el resultado; recepción puede consultar su estado.');
    }

    public function webhook(Request $request, PayPalClient $client, PagoPayPalService $service): Response
    {
        abort_if(strlen($request->getContent()) > 65536, 413);
        $event = json_decode($request->getContent(), true);
        abort_unless(is_array($event) && is_string($event['event_type'] ?? null), 400);
        try {
            $verified = $client->verifyWebhook($event, $request->headers->all());
        } catch (RuntimeException) {
            return response('No se pudo verificar el estado con PayPal.', 503);
        }
        abort_unless($verified, 403);
        try {
            if (! in_array($event['event_type'], [
                'CHECKOUT.ORDER.APPROVED', 'PAYMENT.CAPTURE.COMPLETED', 'PAYMENT.CAPTURE.DENIED', 'PAYMENT.CAPTURE.PENDING',
            ], true)) {
                return response('', 204);
            }
            $resource = $event['resource'] ?? [];
            $orderId = $event['event_type'] === 'CHECKOUT.ORDER.APPROVED'
                ? ($resource['id'] ?? null) : ($resource['supplementary_data']['related_ids']['order_id'] ?? null);
            if (! is_string($orderId) || ! preg_match('/^[A-Za-z0-9]{1,64}$/D', $orderId)) {
                return response('', 400);
            }
            $intento = PagoPayPal::where('proveedor_order_id', $orderId)->first();
            if ($intento) {
                // La notificación solo dispara una consulta; no se confía en sus importes.
                $service->sincronizar($intento);
            }
        } catch (RuntimeException) {
            return response('No se pudo verificar el estado con PayPal.', 503);
        } catch (ValidationException) {
            return response('La orden requiere revisión.', 409);
        }

        return response('', 204);
    }

    private function publicIntent(string $id, string $token): PagoPayPal
    {
        $intento = PagoPayPal::findOrFail($id);
        abort_unless(hash_equals($intento->token_acceso, $token), 404);

        return $intento;
    }

    private function publicResponse(PagoPayPal $intento, string $mensaje): Response
    {
        return response()->view('caja.paypal.show', ['intento' => $intento, 'mensaje' => $mensaje, 'publico' => true])
            ->header('Cache-Control', 'no-store, private')
            ->header('Referrer-Policy', 'no-referrer')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
