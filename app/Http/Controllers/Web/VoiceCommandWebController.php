<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modulos\AdministracionSeguridad\Services\AuditService;
use App\Modulos\Reportes\Services\GeneradorReportesService;
use App\Services\VoiceCommandAIService;
use App\Services\VoiceVocabulary;
use App\Services\VoiceAppointmentQueryService;
use App\Support\ClinicNavigation;
use App\Support\Descargas;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class VoiceCommandWebController extends Controller
{
    public function interpretar(Request $request, VoiceCommandAIService $voz, GeneradorReportesService $reportes): JsonResponse
    {
        $datos = $request->validate(['texto' => 'required|string|max:1200', 'fuente' => 'nullable|string|max:50', 'pantalla' => 'nullable|string|max:250', 'pagina_citas' => 'nullable|integer|min:1|max:10000']);
        $usuario = $request->user();
        $agendaVoz = app(VoiceAppointmentQueryService::class);
        if (!VoiceVocabulary::requiereInterpretacion($datos['texto']) && ($consulta = $agendaVoz->reconocer($datos['texto'])) && $consulta['tipo'] !== 'aclarar') {
            $respuesta = $agendaVoz->responder($usuario, $consulta, $datos['pagina_citas'] ?? null);
            AuditService::log('VOZ_INTERPRETAR', 'ASISTENTE', ['intencion' => 'consultar_citas'], resultado: 'EXITO');
            return response()->json($respuesta)->header('Cache-Control', 'private, no-store');
        }
        $modulos = ['dashboard' => 'Inicio', 'perfil.index' => 'Mi cuenta', 'notificaciones.index' => 'Notificaciones'];
        foreach (ClinicNavigation::groups($usuario) as $grupo) {
            foreach ($grupo as $ruta => $enlace) {
                $modulos[$ruta] = $enlace['label'];
            }
        }
        foreach (['usuarios.index' => ['usuarios', 'Usuarios'], 'usuarios.auditoria' => ['auditoria', 'Bitácora'], 'configuracion.index' => ['configuracion', 'Configuración']] as $ruta => [$permiso, $nombre]) {
            if ($usuario->canAccessModule($permiso)) {
                $modulos[$ruta] = $nombre;
            }
        }
        foreach (['usuarios.accesos' => 'accesos', 'configuracion.plantillas' => 'configuracion', 'domicilios.unidades.index' => 'servicio_domicilio', 'inventario.alertas' => 'inventario', 'petshop.ventas' => 'petshop', 'citas.disponibilidad' => 'citas', 'caja.cobro' => 'caja', 'caja.cierre' => 'caja', 'caja.cargos' => 'caja', 'caja.deudas' => 'caja', 'caja.paypal.create' => 'caja'] as $ruta => $permiso) {
            if ($usuario->canAccessModule($permiso)) $modulos[$ruta] = implode(' / ', VoiceVocabulary::MODULOS[$ruta] ?? ['Disponibilidad']);
        }
        $formularios = [];
        if ($usuario->canAccessModule('atenciones', 'write')) {
            $formularios['estetica'] = ['Atención estética', route('atenciones.create', ['tipo' => 'ESTETICA'], false)];
            if ($usuario->canWriteClinical()) $formularios['consulta'] = ['Nueva consulta', route('atenciones.create', ['tipo' => 'VETERINARIA'], false)];
        }
        foreach (['servicio' => ['servicios', 'servicios.create'], 'compra' => ['compras', 'compras.create'], 'recordatorio' => ['recordatorios', 'recordatorios.create'], 'producto' => ['inventario', 'inventario.productos.create'], 'petshop' => ['petshop', 'petshop.create'], 'paquete' => ['paquetes', 'paquetes.create']] as $id => [$permiso, $ruta]) {
            if ($usuario->canAccessModule($permiso, 'write')) $formularios[$id] = ['Nuevo '.$id, route($ruta, absolute: false)];
        }
        if ($usuario->canAccessModule('clientes', 'write')) {
            $formularios['mascota'] = ['Nueva mascota', route('mascotas.provisional', absolute: false)];
        }
        if ($usuario->canAccessModule('servicio_domicilio', 'write') && (! $usuario->hasRole('TRANSPORTE') || $usuario->hasRole(['SUPER_ADMIN', 'ADMIN', 'RECEPCION']))) {
            $formularios['domicilio'] = ['Nueva visita a domicilio', route('domicilios.create', absolute: false)];
        }
        $catalogo = $usuario->canAccessModule('reportes') ? $reportes->catalogo($usuario) : [];
        $formatos = Descargas::formatosReporte(navegador: true);
        $contexto = [
            'modulos' => $modulos, 'formularios' => array_map(fn ($item) => $item[0], $formularios),
            'sinonimos_modulos' => array_intersect_key(VoiceVocabulary::MODULOS, $modulos),
            'consultas_citas' => $usuario->canAccessModule('citas') ? ['hoy', 'siguientes'] : [],
            'reportes' => $catalogo, 'formatos' => $formatos,
            'fuente_actual' => isset($catalogo[$datos['fuente'] ?? '']) ? $datos['fuente'] : null,
            'campos_dictado' => ['observaciones', 'referencia', 'direccion', 'recomendaciones', 'caracteristicas_observadas'],
            'hoy' => now('America/La_Paz')->toDateString(),
            'en_reportes' => ($datos['pantalla'] ?? '') === route('reportes.index', absolute: false),
        ];
        try {
            $comando = Validator::make($voz->interpretar($datos['texto'], $contexto), [
                'accion' => ['required', Rule::in(VoiceCommandAIService::ACCIONES)],
                'destino' => 'nullable|string|max:80', 'fuente' => 'nullable|string|max:50',
                'texto' => 'nullable|string|max:1200', 'campo' => 'nullable|string|max:80',
                'columnas' => 'array|max:16', 'columnas.*' => 'string|max:80',
                'agrupar' => 'array|max:3', 'agrupar.*' => 'string|max:80',
                'formatos' => 'array|max:5', 'formatos.*' => ['string', Rule::in(array_keys($formatos))],
                'metrica' => ['nullable', Rule::in(['count', 'sum', 'avg', 'min', 'max'])],
                'medida' => 'nullable|string|max:80', 'orden' => 'nullable|string|max:80', 'direccion' => ['nullable', Rule::in(['asc', 'desc'])],
                'comparar' => 'nullable|boolean',
                'periodo' => ['nullable', Rule::in(['dia', 'semana', 'mes'])],
                'comparacion' => ['nullable', Rule::in(['mes_anterior'])],
                'filtros' => 'array|max:12', 'filtros.*.campo' => 'required|string|max:80',
                'filtros.*.operador' => ['required', Rule::in(['eq', 'ne', 'contains', 'starts', 'gt', 'lt', 'between', 'empty', 'in'])],
                'filtros.*.valor' => 'nullable|string|max:500',
            ])->validate();
        } catch (\Throwable) {
            AuditService::log('VOZ_INTERPRETAR', 'ASISTENTE', resultado: 'ERROR');

            return response()->json(['message' => 'No se pudo interpretar el comando. Intenta con una instrucción más corta.'], 503);
        }
        $accion = $comando['accion'];
        $destino = $comando['destino'] ?? '';
        if ($accion === 'consultar_citas') {
            abort_unless($usuario->canAccessModule('citas'), 403);
            $destino = !empty($destino) ? $destino : 'hoy';
            abort_unless(in_array($destino, $contexto['consultas_citas'], true), 422);
            $comando = $agendaVoz->responder($usuario, ['tipo' => 'hoy', 'continuar' => $destino === 'siguientes'], $datos['pagina_citas'] ?? null);
        } elseif ($accion === 'filtrar_pantalla') {
            $comando['rango'] = app(VoiceVocabulary::class)->rango($comando['texto'] ?? '');
        } elseif ($accion === 'navegar') {
            abort_unless(isset($modulos[$destino]), 403);
            $comando['url'] = route($destino, absolute: false);
            if ($destino === 'usuarios.index' && preg_match('/\b(roles|permisos)\b/', $comando['texto'] ?? '')) {
                $comando['url'] = route($destino, ['tab' => 'roles'], false);
            }
            $comando['rango'] = app(VoiceVocabulary::class)->rango($comando['texto'] ?? '') ?: app(VoiceVocabulary::class)->rango($datos['texto'] ?? '');
        } elseif ($accion === 'abrir_control') {
            $rutasControl = ['cita' => 'citas.index', 'bloqueo' => 'citas.index', 'cliente' => 'clientes.index', 'propietario' => 'clientes.index', 'usuario' => 'usuarios.index', 'rol' => 'usuarios.index', 'profesional' => 'profesionales.index', 'cirugia' => 'cirugias.index', 'internacion' => 'internaciones.index', 'proveedor' => 'compras.proveedores', 'especie' => 'catalogo.especies-razas', 'raza' => 'catalogo.especies-razas', 'lote' => 'inventario.lotes.index', 'unidad' => 'domicilios.unidades.index', 'vehiculo' => 'domicilios.unidades.index', 'egreso' => 'caja.index'];
            $ruta = $rutasControl[$comando['texto'] ?? ''] ?? null;
            abort_unless($ruta && isset($modulos[$ruta]), 403);
            $comando['url'] = route($ruta, absolute: false);
            if (($comando['texto'] ?? '') === 'rol') $comando['url'] = route($ruta, ['tab' => 'roles'], false);
        } elseif ($accion === 'formulario') {
            abort_unless(isset($formularios[$destino]), 403);
            $comando['url'] = $formularios[$destino][1];
        } elseif ($accion === 'dictar') {
            abort_unless(in_array($comando['campo'] ?? '', $contexto['campos_dictado'], true), 422);
        } elseif ($accion === 'buscar') {
            abort_unless(in_array($destino, ['', 'ficha', 'historial', 'vacunas'], true), 422);
            abort_unless(!empty($comando['texto']), 422);
        } elseif ($accion === 'guardar_formulario') {
            abort_unless(collect(array_keys(\App\Modulos\AdministracionSeguridad\Services\PermisosSistema::BASE))
                ->contains(fn ($modulo) => $usuario->canAccessModule($modulo, 'write')), 403);
        } elseif (in_array($accion, ['reporte', 'quitar_filtro', 'grafico', 'exportar', 'guardar_configuracion'], true)) {
            abort_unless($usuario->canAccessModule('reportes'), 403);
            if (! empty($comando['fuente']) && ! isset($catalogo[$comando['fuente']])) {
                throw ValidationException::withMessages(['fuente' => 'Indica una fuente de reportes disponible para tu cuenta.']);
            }
            if ($accion === 'grafico' || (($comando['texto'] ?? '') === 'grafico')) {
                abort_unless(in_array($destino, ['bar', 'line', 'area', 'pie', 'doughnut'], true), 422);
            }
            if ($accion === 'exportar') abort_unless(in_array($destino, ['', 'todos'], true), 422);
            $comando['url'] = route('reportes.index', absolute: false);
            if ($accion === 'exportar') {
                $comando['formatos'] = ($comando['formatos'] ?? []) ?: ['pdf'];
                if (($comando['destino'] ?? '') === 'todos') $comando['fuentes'] = array_keys($catalogo);
            }
        }
        AuditService::log('VOZ_INTERPRETAR', 'ASISTENTE', ['intencion' => $accion], resultado: $accion === 'aclarar' ? 'ACLARACION' : 'EXITO');

        return response()->json($comando)->header('Cache-Control', 'private, no-store');
    }

    public function transcribir(Request $request, VoiceCommandAIService $voz): JsonResponse
    {
        abort_unless(config('services.openai.key'), 503, 'La transcripción alternativa requiere configuración.');
        $archivo = $request->validate(['audio' => 'required|file|max:4096|mimes:webm,mp4,ogg,wav,mp3'])['audio'];
        try {
            $texto = $voz->transcribir($archivo);
        } catch (\Throwable) {
            return response()->json(['message' => 'No se pudo transcribir el audio. Puedes escribir el comando.'], 503);
        }

        return response()->json(['texto' => $texto])->header('Cache-Control', 'private, no-store');
    }
}
