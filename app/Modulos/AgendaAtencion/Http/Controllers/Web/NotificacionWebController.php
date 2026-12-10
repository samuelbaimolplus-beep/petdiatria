<?php

namespace App\Modulos\AgendaAtencion\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AgendaAtencion\Models\Cita;
use App\Modulos\AgendaAtencion\Models\Recordatorio;
use App\Modulos\CajaPagos\Services\CierrePeriodo;
use App\Modulos\CajaPagos\Services\Moneda;
use App\Modulos\CajaPagos\Services\SesionesCaja;
use App\Modulos\Integraciones\Http\Controllers\Api\RecepcionN8nController;
use App\Modulos\Integraciones\Models\ContactoRecepcionN8n;
use App\Modulos\Integraciones\Models\SolicitudCitaN8n;
use App\Modulos\Integraciones\Services\ConversacionRecepcionN8n;
use App\Modulos\Reportes\Services\ReporteInventario;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class NotificacionWebController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $leidas = array_flip($request->session()->get('notificaciones_leidas', []));
        $items = $this->items($request->user())->map(fn ($item) => $item + ['leida' => isset($leidas[$item['id']])]);

        return response()->json([
            'total' => $items->where('leida', false)->count(),
            'total_general' => $items->count(),
            'notificaciones' => $items,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function marcarLeida(Request $request, string $id): JsonResponse
    {
        $actuales = $this->items($request->user())->pluck('id');
        $this->guardarLecturas($request, $actuales->filter(fn ($actual) => $actual === $id)->all());

        return response()->json(['success' => true]);
    }

    public function marcarTodas(Request $request): JsonResponse
    {
        $this->guardarLecturas($request, $this->items($request->user())->pluck('id')->all());

        return response()->json(['success' => true]);
    }

    private function guardarLecturas(Request $request, array $ids): void
    {
        $leidas = array_unique([...$request->session()->get('notificaciones_leidas', []), ...$ids]);
        $request->session()->put('notificaciones_leidas', array_values(array_slice($leidas, -500)));
    }

    private function items(Usuario $usuario): Collection
    {
        $items = collect();
        $propias = $usuario->hasRole(['VETERINARIO', 'SPA', 'ESTETICO']);

        if (RecepcionN8nController::puedeGestionar($usuario)) {
            $items = $this->recepcion();
        }

        if (app(CierrePeriodo::class)->puedeCerrar($usuario)) {
            $caja = app(SesionesCaja::class);
            $sesion = $caja->actual();
            $conteo = $sesion ? $caja->ultimoConteo($sesion) : null;
            if ($diferencia = ($conteo?->detalles['diferencia'] ?? 0)) {
                $items->push($this->item('caja-conteo-'.$conteo->getKey(), 'caja', 'wallet', 'Diferencia de caja por revisar',
                    'Bs '.Moneda::decimal($diferencia), route('caja.sesion').'#revision-conteo', 'amber', true));
            }
        }

        if ($usuario->canAccessModule('servicio_domicilio')
            && \App\Modulos\ServiciosEspeciales\Models\ServicioDomicilio::administra($usuario)
            && \App\Modulos\ServiciosEspeciales\Services\PlanificarDomicilio::habilitado()) {
            foreach (app(\App\Modulos\ServiciosEspeciales\Services\PlanificarDomicilio::class)->alertas() as [$id, $titulo, $detalle, $url, $color]) {
                $items->push($this->item($id, 'domicilio', 'alert-triangle', $titulo, $detalle, $url, $color, true));
            }
        }

        $usos = ReporteInventario::usos($usuario);
        if ($usos !== []) {
            $puedeReportes = ReporteInventario::permitido($usuario);
            $alertas = app(ReporteInventario::class)->datos($usos);
            foreach ($alertas['stock']->take(10) as $p) {
                $id = $p['producto'];
                $titulo = ReporteInventario::STOCK[$p['estado']];
                $url = $puedeReportes ? route('reportes.inventario', ['producto' => $id, 'seccion' => 'stock', 'stock' => $p['estado']])
                    : route($usuario->canAccessModule('inventario') ? 'inventario.index' : 'petshop.index', ['producto' => $id]);
                $items->push($this->item("stock-{$id}", 'inventario', 'package', $titulo.': '.$p['nombre'],
                    "Disponible: {$p['disponible']} · Mínimo: {$p['minimo']}", $url, 'amber', true));
            }
            foreach ($alertas['lotes']->take(10) as $lote) {
                $id = $lote['lote'];
                $url = $puedeReportes ? route('reportes.inventario', ['lote' => $id, 'producto' => $lote['producto'], 'seccion' => 'lotes', 'vencimiento' => $lote['estado']])
                    : route('inventario.lotes.show', ['id' => $id, 'ambito' => $usuario->canAccessModule('inventario') ? 'inventario' : 'petshop']);
                $items->push($this->item("lote-{$id}", 'inventario', 'alert-triangle',
                    ReporteInventario::VENCIMIENTO[$lote['estado']].': '.$lote['nombre'], "Lote {$lote['numero_lote']} · {$lote['fecha']}", $url, 'rose', true));
            }
        }

        if ($usuario->canAccessModule('citas')) {
            $citas = Cita::with('paciente')->whereDate('fecha_hora_inicio', today())
                ->whereIn('estado', Cita::ESTADOS_PROGRAMADOS)
                ->when($propias, fn ($q) => $q->where('id_profesional', $usuario->id_persona))
                ->orderBy('fecha_hora_inicio')->limit(5)->get();
            foreach ($citas as $cita) {
                $id = $cita->getKey();
                $fecha = $cita->fecha_hora_inicio;
                $items->push($this->item("cita-{$id}", 'cita', 'calendar', 'Cita hoy: '.$cita->paciente?->nombre,
                    $fecha->format('H:i'), route('citas.index', ['cita' => $id, 'fecha' => $fecha->toDateString()])."#cita-{$id}", 'primary'));
            }
        }

        if ($usuario->canAccessModule('recordatorios')) {
            $recordatorios = Recordatorio::with('paciente')->whereIn('estado', ['PENDIENTE', 'PROGRAMADO', 'CORREO_INTERNO'])
                ->whereBetween('fecha_hora_programada', [now(), now()->addDays(7)])
                ->when($propias, fn ($q) => $q->where('id_profesional', $usuario->id_persona))
                ->orderBy('fecha_hora_programada')->limit(5)->get();
            foreach ($recordatorios as $r) {
                $items->push($this->item("rec-{$r->getKey()}", 'recordatorio', 'bell-ring', 'Recordatorio: '.$r->paciente?->nombre,
                    Carbon::parse($r->fecha_hora_programada)->format('d/m H:i'), route('recordatorios.index', ['recordatorio' => $r->getKey()]), 'violet'));
            }
        }

        return $items;
    }

    private function recepcion(): Collection
    {
        $items = collect();
        $solicitudes = SolicitudCitaN8n::with(['mascota', 'servicio'])->where('estado', 'PENDIENTE')
            ->latest('id_solicitud')->limit(20)->get();
        foreach ($solicitudes as $solicitud) {
            $id = $solicitud->getKey();
            $titulo = $solicitud->id_cita_original ? 'Solicitud de reprogramación' : 'Solicitud de cita de Telegram';
            $items->push($this->item("solicitud-{$id}", 'telegram', 'calendar', $titulo,
                implode(' · ', array_filter([$solicitud->mascota?->nombre, $solicitud->servicio?->nombre, $solicitud->inicio?->format('d/m H:i')])),
                route('citas.solicitudes-n8n', ['solicitud' => $id])."#solicitud-{$id}", 'primary', true));
        }

        $contactos = ContactoRecepcionN8n::whereNull('atendido_en');
        if (config('services.n8n.recepcion_chat_activo')) {
            $contactos->where('estado_chat', ContactoRecepcionN8n::PENDIENTE);
        }
        foreach ($contactos->latest('id_contacto')->limit(20)->get() as $contacto) {
            $id = $contacto->getKey();
            $titulo = preg_match('/cancel|anul/iu', (string) $contacto->motivo)
                ? 'Cancelación pendiente de recepción' : 'Nueva solicitud de recepción';
            $items->push($this->item("contacto-{$id}", 'telegram', 'messages-square', $titulo,
                'Contacto #'.$id, route('citas.solicitudes-n8n', ['contacto' => $id])."#contacto-{$id}", 'violet', true));
        }

        if (config('services.n8n.recepcion_chat_activo')) {
            $sinLeer = fn ($q) => $q->where('remitente', 'PROPIETARIO')->whereNull('leido_en');
            $conversaciones = ContactoRecepcionN8n::whereHas('mensajes', $sinLeer)
                ->withCount(['mensajes as sin_leer' => $sinLeer])
                ->withMax(['mensajes as ultimo_mensaje' => $sinLeer], 'id_mensaje')
                ->when(config('services.n8n.recepcion_chat_propietario'), fn ($q, $id) => $q->where('id_propietario', $id))
                ->when(config('services.n8n.recepcion_chat_canal'), fn ($q, $canal) => $q->where('canal_id', $canal))
                ->orderByDesc('ultimo_mensaje')->limit(20)->get();
            foreach ($conversaciones as $chat) {
                if (ConversacionRecepcionN8n::habilitado($chat->id_propietario, $chat->canal_id)) {
                    $items->push($this->item("mensaje-{$chat->ultimo_mensaje}", 'telegram', 'messages-square', 'Mensajes de propietario sin leer',
                        "{$chat->sin_leer} sin leer · Contacto #{$chat->getKey()}",
                        route('citas.contactos-n8n.show', $chat), 'violet', true));
                }
            }
        }

        return $items;
    }

    private function item(string $id, string $tipo, string $icono, string $titulo, string $detalle, string $url, string $color, bool $sonido = false): array
    {
        return compact('id', 'tipo', 'icono', 'titulo', 'detalle', 'url', 'color', 'sonido');
    }
}
