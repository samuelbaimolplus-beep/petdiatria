<?php

use App\Modulos\AdministracionSeguridad\Http\Controllers\Api\CargoController;
use App\Modulos\AdministracionSeguridad\Http\Controllers\Api\CuentaController;
use App\Modulos\AdministracionSeguridad\Http\Controllers\Api\PermisoController;
use App\Modulos\AdministracionSeguridad\Http\Controllers\Api\RolController;
use App\Modulos\AdministracionSeguridad\Http\Controllers\Api\UsuarioController;
use App\Modulos\AgendaAtencion\Http\Controllers\Api\AtencionController;
use App\Modulos\AgendaAtencion\Http\Controllers\Api\AtencionServicioController;
use App\Modulos\AgendaAtencion\Http\Controllers\Api\BloqueoAgendaController;
use App\Modulos\AgendaAtencion\Http\Controllers\Api\CitaController;
use App\Modulos\AgendaAtencion\Http\Controllers\Api\DetalleCitaController;
use App\Modulos\AgendaAtencion\Http\Controllers\Api\ParticipacionAtencionController;
use App\Modulos\AgendaAtencion\Http\Controllers\Api\RecordatorioController;
use App\Modulos\CajaPagos\Http\Controllers\Api\AplicacionPagoController;
use App\Modulos\CajaPagos\Http\Controllers\Api\CierreCajaController;
use App\Modulos\CajaPagos\Http\Controllers\Api\DetallePagoController;
use App\Modulos\CajaPagos\Http\Controllers\Api\DevolucionPagoController;
use App\Modulos\CajaPagos\Http\Controllers\Api\EgresoCajaController;
use App\Modulos\CajaPagos\Http\Controllers\Api\MetodoPagoController;
use App\Modulos\CajaPagos\Http\Controllers\Api\PagoAtencionController;
use App\Modulos\CajaPagos\Http\Controllers\Api\PagoController;
use App\Modulos\CajaPagos\Http\Controllers\Api\PagoVentaController;
use App\Modulos\ClientesMascotas\Http\Controllers\Api\EspecieController;
use App\Modulos\ClientesMascotas\Http\Controllers\Api\PacienteController;
use App\Modulos\ClientesMascotas\Http\Controllers\Api\PersonaController;
use App\Modulos\ClientesMascotas\Http\Controllers\Api\PropietarioController;
use App\Modulos\ClientesMascotas\Http\Controllers\Api\RazaController;
use App\Modulos\ComprasProveedores\Http\Controllers\Api\CompraController;
use App\Modulos\ComprasProveedores\Http\Controllers\Api\DetalleCompraController;
use App\Modulos\ComprasProveedores\Http\Controllers\Api\ProveedorController;
use App\Modulos\GestionClinica\Http\Controllers\Api\AdministracionMedicamentoController;
use App\Modulos\GestionClinica\Http\Controllers\Api\AtencionVeterinariaController;
use App\Modulos\GestionClinica\Http\Controllers\Api\DesparasitacionController;
use App\Modulos\GestionClinica\Http\Controllers\Api\DetalleRecetaController;
use App\Modulos\GestionClinica\Http\Controllers\Api\DiagnosticoController;
use App\Modulos\GestionClinica\Http\Controllers\Api\EstudioLaboratorioController;
use App\Modulos\GestionClinica\Http\Controllers\Api\FichaMedicaController;
use App\Modulos\GestionClinica\Http\Controllers\Api\MedicamentoController;
use App\Modulos\GestionClinica\Http\Controllers\Api\RecetaController;
use App\Modulos\GestionClinica\Http\Controllers\Api\RegistroSignosVitalController;
use App\Modulos\GestionClinica\Http\Controllers\Api\TratamientoController;
use App\Modulos\GestionClinica\Http\Controllers\Api\VacunacionController;
use App\Modulos\Integraciones\Http\Controllers\Api\AltaPropietarioN8nController;
use App\Modulos\Integraciones\Http\Controllers\Api\CitaN8nController;
use App\Modulos\Integraciones\Http\Controllers\Api\ContactoN8nController;
use App\Modulos\Integraciones\Http\Controllers\Api\ConversacionRecepcionN8nController;
use App\Modulos\Integraciones\Http\Controllers\Api\DisponibilidadN8nController;
use App\Modulos\Integraciones\Http\Controllers\Api\EventoCitaN8nController;
use App\Modulos\Integraciones\Http\Controllers\Api\EstadoConversacionN8nController;
use App\Modulos\Integraciones\Http\Controllers\Api\MascotaN8nController;
use App\Modulos\Integraciones\Http\Controllers\Api\NotificacionN8nController;
use App\Modulos\Integraciones\Http\Controllers\Api\PrepararReservaN8nController;
use App\Modulos\Integraciones\Http\Controllers\Api\RecepcionN8nController;
use App\Modulos\Integraciones\Http\Controllers\Api\SeguimientoN8nController;
use App\Modulos\Integraciones\Http\Controllers\Api\ServicioN8nController;
use App\Modulos\Integraciones\Http\Controllers\Api\VerificacionN8nController;
use App\Modulos\Integraciones\Http\Middleware\AuthenticatePropietarioN8n;
use App\Modulos\InventarioProductos\Http\Controllers\Api\DetalleVentaController;
use App\Modulos\InventarioProductos\Http\Controllers\Api\LoteController;
use App\Modulos\InventarioProductos\Http\Controllers\Api\MovimientoInventarioController;
use App\Modulos\InventarioProductos\Http\Controllers\Api\ProductoController;
use App\Modulos\InventarioProductos\Http\Controllers\Api\UsoProductoAtencionController;
use App\Modulos\InventarioProductos\Http\Controllers\Api\VentaController;
use App\Modulos\Reportes\Http\Controllers\Api\DashboardController;
use App\Modulos\ServiciosEspeciales\Http\Controllers\Api\AtencionEsteticaController;
use App\Modulos\ServiciosEspeciales\Http\Controllers\Api\CirugiaController;
use App\Modulos\ServiciosEspeciales\Http\Controllers\Api\DetallePaqueteController;
use App\Modulos\ServiciosEspeciales\Http\Controllers\Api\InternacionController;
use App\Modulos\ServiciosEspeciales\Http\Controllers\Api\PaqueteController;
use App\Modulos\ServiciosEspeciales\Http\Controllers\Api\ProcedimientoController;
use App\Modulos\ServiciosEspeciales\Http\Controllers\Api\SeguimientoInternacionController;
use App\Modulos\ServiciosEspeciales\Http\Controllers\Api\ServicioDomicilioController;
use App\Modulos\ServiciosEspeciales\Http\Controllers\Api\SuscripcionController;
use App\Modulos\ServiciosProfesionales\Http\Controllers\Api\AjusteTiempoRazaController;
use App\Modulos\ServiciosProfesionales\Http\Controllers\Api\HorarioProfesionalController;
use App\Modulos\ServiciosProfesionales\Http\Controllers\Api\ProfesionalController;
use App\Modulos\ServiciosProfesionales\Http\Controllers\Api\ServicioController;
use App\Modulos\ServiciosProfesionales\Http\Controllers\Api\TiempoEstimadoController;
use Illuminate\Support\Facades\Route;

// Esta API es de uso interno. El panel web usa rutas de routes/web.php; por eso
// podemos exigir sesión autenticada y autorización por módulo sin cambiar sus flujos.
Route::prefix('v1')->name('api.v1.')
    ->middleware(['web', 'auth', 'api.module', 'throttle:api'])
    ->group(function (): void {
    Route::get('dashboard', DashboardController::class);
    Route::apiResource('pacientes', PacienteController::class);
    Route::apiResource('citas', CitaController::class);
    Route::apiResource('servicios', ServicioController::class);
    Route::apiResource('productos', ProductoController::class);
    Route::apiResource('atenciones', AtencionController::class)->parameters(['atenciones' => 'atencion'])->only(['index', 'show']);
    Route::apiResource('administracion_medicamentos', AdministracionMedicamentoController::class)->parameters(['administracion_medicamentos' => 'administracion_medicamento']);
    Route::apiResource('ajustes_tiempo_razas', AjusteTiempoRazaController::class)->parameters(['ajustes_tiempo_razas' => 'ajuste_tiempo_raza']);
    Route::apiResource('aplicacion_pagos', AplicacionPagoController::class)->parameters(['aplicacion_pagos' => 'aplicacion_pago']);
    Route::apiResource('atencion_esteticas', AtencionEsteticaController::class)->parameters(['atencion_esteticas' => 'atencion_estetica']);
    Route::apiResource('atencion_servicios', AtencionServicioController::class)->parameters(['atencion_servicios' => 'atencion_servicio']);
    Route::apiResource('atencion_veterinarias', AtencionVeterinariaController::class)->parameters(['atencion_veterinarias' => 'atencion_veterinaria']);
    Route::apiResource('bloqueo_agendas', BloqueoAgendaController::class)->parameters(['bloqueo_agendas' => 'bloqueo_agenda']);
    Route::apiResource('cargos', CargoController::class)->parameters(['cargos' => 'cargo']);
    Route::apiResource('cierre_cajas', CierreCajaController::class)->parameters(['cierre_cajas' => 'cierre_caja']);
    Route::apiResource('cirugias', CirugiaController::class)->parameters(['cirugias' => 'cirugia']);
    Route::apiResource('compras', CompraController::class)->parameters(['compras' => 'compra']);
    Route::apiResource('cuentas', CuentaController::class)->parameters(['cuentas' => 'cuenta']);
    Route::apiResource('desparasitaciones', DesparasitacionController::class)->parameters(['desparasitaciones' => 'desparasitacion']);
    Route::apiResource('detalle_citas', DetalleCitaController::class)->parameters(['detalle_citas' => 'detalle_cita']);
    Route::apiResource('detalle_compras', DetalleCompraController::class)->parameters(['detalle_compras' => 'detalle_compra']);
    Route::apiResource('detalle_pagos', DetallePagoController::class)->parameters(['detalle_pagos' => 'detalle_pago']);
    Route::apiResource('detalle_paquetes', DetallePaqueteController::class)->parameters(['detalle_paquetes' => 'detalle_paquete']);
    Route::apiResource('detalle_recetas', DetalleRecetaController::class)->parameters(['detalle_recetas' => 'detalle_receta']);
    Route::apiResource('detalle_ventas', DetalleVentaController::class)->parameters(['detalle_ventas' => 'detalle_venta']);
    Route::apiResource('devolucion_pagos', DevolucionPagoController::class)->parameters(['devolucion_pagos' => 'devolucion_pago']);
    Route::apiResource('diagnosticos', DiagnosticoController::class)->parameters(['diagnosticos' => 'diagnostico']);
    Route::apiResource('egresos_caja', EgresoCajaController::class)->parameters(['egresos_caja' => 'egreso_caja']);
    Route::apiResource('especies', EspecieController::class)->parameters(['especies' => 'especie']);
    Route::apiResource('estudio_laboratorios', EstudioLaboratorioController::class)->parameters(['estudio_laboratorios' => 'estudio_laboratorio']);
    Route::apiResource('ficha_medicas', FichaMedicaController::class)->parameters(['ficha_medicas' => 'ficha_medica']);
    Route::apiResource('horario_profesionales', HorarioProfesionalController::class)->parameters(['horario_profesionales' => 'horario_profesional']);
    Route::apiResource('internaciones', InternacionController::class)->parameters(['internaciones' => 'internacion']);
    Route::apiResource('lotes', LoteController::class)->parameters(['lotes' => 'lote']);
    Route::apiResource('medicamentos', MedicamentoController::class)->parameters(['medicamentos' => 'medicamento']);
    Route::apiResource('metodos_pago', MetodoPagoController::class)->parameters(['metodos_pago' => 'metodo_pago']);
    Route::apiResource('movimiento_inventarios', MovimientoInventarioController::class)->parameters(['movimiento_inventarios' => 'movimiento_inventario']);
    Route::apiResource('pagos', PagoController::class)->parameters(['pagos' => 'pago']);
    Route::apiResource('pago_atencions', PagoAtencionController::class)->parameters(['pago_atencions' => 'pago_atencion']);
    Route::apiResource('pago_ventas', PagoVentaController::class)->parameters(['pago_ventas' => 'pago_venta']);
    Route::apiResource('paquetes', PaqueteController::class)->parameters(['paquetes' => 'paquete']);
    Route::apiResource('participacion_atencions', ParticipacionAtencionController::class)->parameters(['participacion_atencions' => 'participacion_atencion']);
    Route::apiResource('permisos', PermisoController::class)->parameters(['permisos' => 'permiso']);
    Route::apiResource('personas', PersonaController::class)->parameters(['personas' => 'persona']);
    Route::apiResource('procedimientos', ProcedimientoController::class)->parameters(['procedimientos' => 'procedimiento']);
    Route::apiResource('profesionales', ProfesionalController::class)->parameters(['profesionales' => 'profesional']);
    Route::apiResource('propietarios', PropietarioController::class)->parameters(['propietarios' => 'propietario']);
    Route::apiResource('proveedores', ProveedorController::class)->parameters(['proveedores' => 'proveedor']);
    Route::apiResource('razas', RazaController::class)->parameters(['razas' => 'raza']);
    Route::apiResource('recetas', RecetaController::class)->parameters(['recetas' => 'receta']);
    Route::apiResource('recordatorios', RecordatorioController::class)->parameters(['recordatorios' => 'recordatorio']);
    Route::apiResource('registro_signos_vitales', RegistroSignosVitalController::class)->parameters(['registro_signos_vitales' => 'registro_signos_vital']);
    Route::apiResource('roles', RolController::class)->parameters(['roles' => 'rol']);
    Route::apiResource('seguimiento_internaciones', SeguimientoInternacionController::class)->parameters(['seguimiento_internaciones' => 'seguimiento_internacion']);
    Route::apiResource('servicio_domicilios', ServicioDomicilioController::class)->parameters(['servicio_domicilios' => 'servicio_domicilio']);
    Route::apiResource('suscripciones', SuscripcionController::class)->parameters(['suscripciones' => 'suscripcion']);
    Route::apiResource('tiempos_estimados', TiempoEstimadoController::class)->parameters(['tiempos_estimados' => 'tiempo_estimado']);
    Route::apiResource('tratamientos', TratamientoController::class)->parameters(['tratamientos' => 'tratamiento']);
    Route::apiResource('uso_producto_atencions', UsoProductoAtencionController::class)->parameters(['uso_producto_atencions' => 'uso_producto_atencion']);
    Route::apiResource('usuarios', UsuarioController::class)->parameters(['usuarios' => 'usuario']);
    Route::apiResource('vacunaciones', VacunacionController::class)->parameters(['vacunaciones' => 'vacunacion']);
    Route::apiResource('ventas', VentaController::class)->parameters(['ventas' => 'venta']);
});

Route::prefix('integraciones/n8n')
    ->middleware(['n8n.auth', 'throttle:api'])
    ->group(function (): void {

        Route::get('ping', function () {
            return response()->json([
                'status' => 'ok',
                'sistema' => 'Petdiatria',
            ]);
        });

        Route::get('servicios', [ServicioN8nController::class, 'index']);
        Route::post('recepcion/mensajes/entrada', [ConversacionRecepcionN8nController::class, 'entrada']);
        Route::post('recepcion/entregas/reclamar', [ConversacionRecepcionN8nController::class, 'reclamar']);
        Route::post('recepcion/entregas/{id}/resultado', [ConversacionRecepcionN8nController::class, 'resultado'])->whereNumber('id');
        Route::post('eventos-cita/entregas/reclamar', [EventoCitaN8nController::class, 'reclamar']);
        Route::post('eventos-cita/entregas/{id}/resultado', [EventoCitaN8nController::class, 'resultado'])->whereNumber('id');
        Route::post('recordatorios/entregas/reclamar', [NotificacionN8nController::class, 'reclamar']);
        Route::post('recordatorios/entregas/{id}/resultado', [NotificacionN8nController::class, 'resultado'])->whereNumber('id');
        Route::post('estado/sellar', [EstadoConversacionN8nController::class, 'sellar']);
        Route::post('estado/abrir', [EstadoConversacionN8nController::class, 'abrir']);
        Route::post('verificacion/solicitar', [VerificacionN8nController::class, 'solicitar']);
        Route::post('verificacion/confirmar', [VerificacionN8nController::class, 'confirmar']);
        Route::post('propietarios/alta/solicitar', [AltaPropietarioN8nController::class, 'solicitar']);
        Route::post('propietarios/alta/confirmar', [AltaPropietarioN8nController::class, 'confirmar']);

        Route::middleware(AuthenticatePropietarioN8n::class)->group(function (): void {
            Route::put('eventos-cita/preferencia', [EventoCitaN8nController::class, 'preferencia']);
            Route::post('sesion/cerrar', [VerificacionN8nController::class, 'cerrar']);
            Route::post('agenda/resumen', [CitaN8nController::class, 'resumir']);
            Route::post('disponibilidad', DisponibilidadN8nController::class);
            Route::post('agenda/preparar', [PrepararReservaN8nController::class, 'preparar']);
            Route::post('agenda/fecha', [PrepararReservaN8nController::class, 'fecha']);
            Route::post('agenda/recepcion', [PrepararReservaN8nController::class, 'recepcion']);
            Route::get('mascotas', [MascotaN8nController::class, 'index']);
            Route::post('mascotas', [MascotaN8nController::class, 'store']);
            Route::get('razas', [MascotaN8nController::class, 'razas']);
            Route::get('especies', [MascotaN8nController::class, 'especies']);
            Route::get('mascotas/{id}', [MascotaN8nController::class, 'show'])->whereNumber('id');
            Route::get('citas', [CitaN8nController::class, 'index']);
            Route::get('citas/{id}', [CitaN8nController::class, 'show'])->whereNumber('id');
            Route::post('citas', [CitaN8nController::class, 'store']);
            Route::post('citas/{id}/reprogramar', [CitaN8nController::class, 'reprogramar'])->whereNumber('id');
            Route::post('citas/{id}/cancelar', [CitaN8nController::class, 'cancelar'])->whereNumber('id');
            Route::post('solicitudes/{id}/retirar', [CitaN8nController::class, 'retirar'])->whereNumber('id');
            Route::get('suscripciones/{id}', [SeguimientoN8nController::class, 'suscripcion'])->whereNumber('id');
            Route::get('suscripciones', [SeguimientoN8nController::class, 'suscripciones']);
            Route::get('recordatorios', [SeguimientoN8nController::class, 'recordatorios']);
            Route::put('recordatorios/preferencia', [NotificacionN8nController::class, 'preferencia']);
            Route::post('recepcion', [ContactoN8nController::class, 'store']);
        });

    });

Route::prefix('integraciones/recepcion')->middleware(['web', 'auth', 'throttle:api'])->group(function (): void {
    Route::get('solicitudes', [RecepcionN8nController::class, 'index']);
    Route::post('solicitudes/{id}/aprobar', [RecepcionN8nController::class, 'aprobar'])->whereNumber('id');
    Route::post('solicitudes/{id}/rechazar', [RecepcionN8nController::class, 'rechazar'])->whereNumber('id');
    Route::post('solicitudes/{id}/otro-horario', [RecepcionN8nController::class, 'otroHorario'])->whereNumber('id');
    Route::put('servicios/{id}/modalidad', [RecepcionN8nController::class, 'modalidad'])->whereNumber('id');
});
