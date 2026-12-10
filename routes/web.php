<?php

use App\Http\Controllers\Web\BuscadorWebController;
use App\Http\Controllers\Web\DocumentoPdfController;
use App\Http\Controllers\Web\VoiceCommandWebController;
use App\Http\Controllers\Web\PortalWebController;
use App\Modulos\Integraciones\Http\Controllers\Web\ConversacionRecepcionWebController;
use App\Modulos\Integraciones\Http\Controllers\Web\SolicitudN8nWebController;
use App\Modulos\AdministracionSeguridad\Http\Controllers\Web\AuditoriaWebController;
use App\Modulos\AdministracionSeguridad\Http\Controllers\Web\AuthController;
use App\Modulos\AdministracionSeguridad\Http\Controllers\Web\ActivacionClienteController;
use App\Modulos\AdministracionSeguridad\Http\Controllers\Web\ConfiguracionWebController;
use App\Modulos\AdministracionSeguridad\Http\Controllers\Web\PasswordResetController;
use App\Modulos\AdministracionSeguridad\Http\Controllers\Web\PerfilWebController;
use App\Modulos\AdministracionSeguridad\Http\Controllers\Web\UsuarioWebController;
use App\Modulos\AgendaAtencion\Http\Controllers\Web\AtencionWebController;
use App\Modulos\AgendaAtencion\Http\Controllers\Web\VisitaWebController;
use App\Modulos\AgendaAtencion\Http\Controllers\Web\CitaWebController;
use App\Modulos\AgendaAtencion\Http\Controllers\Web\NotificacionWebController;
use App\Modulos\AgendaAtencion\Http\Controllers\Web\RecordatorioWebController;
use App\Modulos\CajaPagos\Http\Controllers\Web\CajaWebController;
use App\Modulos\CajaPagos\Http\Controllers\Web\PayPalWebController;
use App\Modulos\ClientesMascotas\Http\Controllers\Web\ClienteWebController;
use App\Modulos\ClientesMascotas\Http\Controllers\Web\SelectorPacientesController;
use App\Modulos\ComprasProveedores\Http\Controllers\Web\CompraWebController;
use App\Modulos\GestionClinica\Http\Controllers\Web\HistorialClinicoWebController;
use App\Modulos\InventarioProductos\Http\Controllers\Web\InventarioWebController;
use App\Modulos\InventarioProductos\Http\Controllers\Web\LoteWebController;
use App\Modulos\InventarioProductos\Http\Controllers\Web\PetShopWebController;
use App\Modulos\Reportes\Http\Controllers\Web\DashboardWebController;
use App\Modulos\Reportes\Http\Controllers\Web\DisenadorReportesWebController;
use App\Modulos\Reportes\Http\Controllers\Web\ReporteWebController;
use App\Modulos\ServiciosEspeciales\Http\Controllers\Web\CirugiaWebController;
use App\Modulos\ServiciosEspeciales\Http\Controllers\Web\InternacionWebController;
use App\Modulos\ServiciosEspeciales\Http\Controllers\Web\ContratacionWebController;
use App\Modulos\ServiciosEspeciales\Http\Middleware\CheckSubscriptionReception;
use App\Modulos\ServiciosEspeciales\Http\Controllers\Web\PaqueteWebController;
use App\Modulos\ServiciosEspeciales\Http\Controllers\Web\PlanificacionDomicilioController;
use App\Modulos\ServiciosEspeciales\Http\Controllers\Web\ServicioDomicilioWebController;
use App\Modulos\ServiciosProfesionales\Http\Controllers\Web\ProfesionalWebController;
use App\Modulos\ServiciosProfesionales\Http\Controllers\Web\ServicioWebController;
use Illuminate\Support\Facades\Route;

// RedirecciÃ³n inicial segÃºn estado de autenticaciÃ³n
Route::get('/', function () {
    return auth()->check() ? redirect()->route('dashboard') : redirect()->route('login');
});

// Rutas de autenticaciÃ³n
Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->name('login.post');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout'); // SEC: solo POST â€” evita logout CSRF via img/link

Route::get('/activar-cliente/{usuario}', [ActivacionClienteController::class, 'show'])
    ->middleware(['signed', 'throttle:12,1'])->name('activacion.cliente');
Route::post('/activar-cliente/{usuario}', [ActivacionClienteController::class, 'store'])
    ->middleware(['signed', 'throttle:6,1'])->name('activacion.cliente.completar');

// VerificaciÃ³n y ActivaciÃ³n de Cuenta mediante CÃ³digo OTP (24h expirable)
Route::get('/activar-cuenta', [AuthController::class, 'showActivationForm'])->name('activacion.form');
Route::post('/activar-cuenta', [AuthController::class, 'verifyActivationOtp'])
    ->middleware('throttle:5,1')
    ->name('activacion.verify');
Route::post('/reenviar-codigo-activacion', [AuthController::class, 'resendActivationOtp'])
    ->middleware('throttle:3,1')
    ->name('activacion.resend');
Route::get('/verificar-email/{token?}', [AuthController::class, 'verifyEmail'])->name('verification.verify');
Route::post('/configurar-contrasena', [AuthController::class, 'setupPassword'])->name('verification.setup-password');
Route::post('/reenviar-verificacion', [AuthController::class, 'resendVerification'])
    ->middleware('throttle:3,1')
    ->name('verification.resend');

// AutenticaciÃ³n de Dos Factores (2FA TOTP)
Route::get('/login/2fa', [AuthController::class, 'showTwoFactor'])->name('login.2fa');
Route::post('/login/2fa', [AuthController::class, 'verifyTwoFactor'])
    ->middleware('throttle:5,1')
    ->name('login.2fa.post');

// RecuperaciÃ³n de ContraseÃ±a con CÃ³digo OTP por Correo (15 min expirable)
Route::get('/recuperar-contrasena', [PasswordResetController::class, 'showForgotForm'])->name('password.request');
Route::post('/recuperar-contrasena', [PasswordResetController::class, 'sendOtp'])
    ->middleware('throttle:5,1,recuperacion-solicitar:')
    ->name('password.email');
Route::get('/restablecer-contrasena', [PasswordResetController::class, 'showOtpForm'])->name('password.otp');
Route::post('/restablecer-contrasena', [PasswordResetController::class, 'resetPasswordWithOtp'])
    ->middleware('throttle:5,1,recuperacion-confirmar:')
    ->name('password.update');
Route::post('/reenviar-otp', [PasswordResetController::class, 'resendOtp'])
    ->middleware('throttle:3,1,recuperacion-reenviar:')
    ->name('password.otp.resend');

// La autorización del cambio de rol se verifica en el controlador.
Route::post('/demo/switch-role', [AuthController::class, 'switchDemoRole'])->middleware('auth')->block()->name('demo.switch-role');

// Rutas protegidas del panel
Route::middleware('auth')->group(function () {
    Route::post('/seleccion/pacientes/{contexto}', SelectorPacientesController::class)
        ->whereIn('contexto', ['citas', 'disponibilidad', 'atenciones', 'urgencia', 'domicilios'])
        ->middleware('throttle:90,1')->name('pacientes.seleccion');
    Route::get('/seleccion/profesionales', [ProfesionalWebController::class, 'compatibles'])->name('profesionales.compatibles');
    Route::post('/asistente/comando', [VoiceCommandWebController::class, 'interpretar'])->middleware('throttle:20,1,asistente-comando:')->name('asistente.comando');
    Route::post('/asistente/transcribir', [VoiceCommandWebController::class, 'transcribir'])->middleware('throttle:6,1,asistente-audio:')->name('asistente.transcribir');
    Route::get('/dashboard', [DashboardWebController::class, 'index'])->name('dashboard');

    // Mi Cuenta & Seguridad (Cambio de contraseÃ±a, correo enlazado y configuraciÃ³n 2FA TOTP)
    Route::get('/perfil', [PerfilWebController::class, 'index'])->name('perfil.index');
    Route::put('/perfil', [PerfilWebController::class, 'update'])->name('perfil.update');
    Route::put('/perfil/password', [PerfilWebController::class, 'updatePassword'])
        ->middleware('throttle:5,1')
        ->name('perfil.password');
    Route::post('/perfil/2fa/confirm', [PerfilWebController::class, 'confirmTwoFactor'])
        ->middleware('throttle:5,1')
        ->name('perfil.2fa.confirm');
    Route::post('/perfil/2fa/disable', [PerfilWebController::class, 'disableTwoFactor'])->name('perfil.2fa.disable');

    // Buscador Global
    Route::get('/buscar', [BuscadorWebController::class, 'buscar'])->name('buscar');

    // Notificaciones en tiempo real
    Route::get('/notificaciones', [NotificacionWebController::class, 'index'])->block()->name('notificaciones.index');
    Route::patch('/notificaciones/{id}/leer', [NotificacionWebController::class, 'marcarLeida'])->block()->name('notificaciones.leer');
    Route::post('/notificaciones/leer-todas', [NotificacionWebController::class, 'marcarTodas'])->block()->name('notificaciones.leer-todas');

    // CU3â€“CU4: GestiÃ³n de usuarios, roles y permisos.
    Route::middleware('module:usuarios')->group(function () {
        Route::get('/usuarios', [UsuarioWebController::class, 'index'])->name('usuarios.index');
        Route::post('/usuarios', [UsuarioWebController::class, 'store'])->name('usuarios.store');
        Route::put('/usuarios/{id}', [UsuarioWebController::class, 'update'])->name('usuarios.update');
        Route::delete('/usuarios/{id}', [UsuarioWebController::class, 'destroy'])->name('usuarios.destroy');
        Route::post('/usuarios/{id}/toggle-estado', [UsuarioWebController::class, 'toggleEstado'])->name('usuarios.toggle-estado');
        Route::post('/roles', [UsuarioWebController::class, 'storeRol'])->name('roles.store');
        Route::put('/roles/{id}', [UsuarioWebController::class, 'updateRol'])->name('roles.update');
        Route::post('/roles/permisos', [UsuarioWebController::class, 'updatePermisos'])->name('roles.update-permisos');
        Route::post('/roles/permisos/update', [UsuarioWebController::class, 'updatePermisos'])->name('roles.permisos.update');
        Route::post('/roles/{id}/toggle-estado', [UsuarioWebController::class, 'toggleRolEstado'])->name('roles.toggle-estado');
        Route::get('/usuarios/accesos', [UsuarioWebController::class, 'accesos'])->name('usuarios.accesos');
        Route::get('/usuarios/auditoria', [AuditoriaWebController::class, 'index'])->name('usuarios.auditoria');
    });

    // CU5â€“CU6: GestiÃ³n de clientes, mascotas y sus catÃ¡logos de apoyo.
    Route::middleware('module:clientes')->group(function () {
        Route::get('/clientes', [ClienteWebController::class, 'index'])->name('clientes.index');
        Route::post('/clientes/buscar-persona', [ClienteWebController::class, 'buscarPersona'])
            ->middleware('throttle:20,1')->name('clientes.buscar-persona');
        Route::post('/clientes', [ClienteWebController::class, 'store'])->name('clientes.store');
        Route::get('/clientes/{id}', [ClienteWebController::class, 'show'])->name('clientes.show');
        Route::put('/clientes/{id}', [ClienteWebController::class, 'update'])->name('clientes.update');
        Route::get('/mascotas/alta-provisional', [ClienteWebController::class, 'createMascotaProvisional'])->name('mascotas.provisional');
        Route::post('/mascotas/alta-provisional', [ClienteWebController::class, 'storeMascota'])->name('mascotas.provisional.store');
        Route::post('/clientes/{id}/mascotas', [ClienteWebController::class, 'storeMascota'])->name('clientes.mascotas.store');
        Route::get('/mascotas/{id}', [ClienteWebController::class, 'showMascota'])->name('mascotas.show');
        Route::put('/mascotas/{id}', [ClienteWebController::class, 'updateMascota'])->name('mascotas.update');
        Route::get('/mascotas/{id}/carnet', [DocumentoPdfController::class, 'carnetVacunacionPdf'])->name('mascotas.carnet.pdf');

        // CatÃ¡logo Especies y Razas (Soporte para Mascotas)
        Route::get('/catalogo/especies-razas', [ClienteWebController::class, 'catalogoEspeciesRazas'])->name('catalogo.especies-razas');
        Route::post('/catalogo/especies', [ClienteWebController::class, 'storeEspecie'])->name('catalogo.especies.store');
        Route::put('/catalogo/especies/{id}', [ClienteWebController::class, 'updateEspecie'])->name('catalogo.especies.update');
        Route::post('/catalogo/razas', [ClienteWebController::class, 'storeRaza'])->name('catalogo.razas.store');
        Route::put('/catalogo/razas/{id}', [ClienteWebController::class, 'updateRaza'])->name('catalogo.razas.update');
        Route::get('/api/especies/{id}/razas', [ClienteWebController::class, 'getRazasByEspecie'])->name('api.especies.razas');
    });

    // CU27â€“CU30: Profesionales, servicios asignados, horarios y disponibilidad.
    Route::middleware('module:profesionales')->prefix('profesionales')->name('profesionales.')->group(function () {
        Route::get('/', [ProfesionalWebController::class, 'index'])->name('index');
        Route::post('/', [ProfesionalWebController::class, 'store'])->name('store');
        Route::get('/{id}', [ProfesionalWebController::class, 'show'])->name('show');
        Route::put('/{id}', [ProfesionalWebController::class, 'update'])->name('update');
        Route::post('/{id}/toggle-estado', [ProfesionalWebController::class, 'toggleEstado'])->name('toggle-estado');
        Route::match(['put', 'post'], '/{id}/servicios', [ProfesionalWebController::class, 'updateServicios'])->name('update-servicios');
        Route::post('/{id}/horario', [ProfesionalWebController::class, 'storeHorario'])->name('store-horario');
        Route::put('/horario/{id}', [ProfesionalWebController::class, 'updateHorario'])->name('update-horario');
        Route::delete('/horario/{id}', [ProfesionalWebController::class, 'deleteHorario'])->name('delete-horario');
        Route::post('/{id}/usuario', [ProfesionalWebController::class, 'storeUsuario'])->name('store-usuario');
    });

    // CU7â€“CU8: Consulta del historial de servicios e historia clÃ­nica.
    Route::get('/historial-clinico', [HistorialClinicoWebController::class, 'index'])->name('historial.index');
    Route::get('/historial-clinico/{id}', [HistorialClinicoWebController::class, 'show'])->name('historial.show');
    Route::get('/historial-clinico/{id}/receta/pdf', [DocumentoPdfController::class, 'recetaPdf'])->name('historial.receta.pdf');
    Route::post('/historial-clinico/{id}/entradas', [HistorialClinicoWebController::class, 'storeEntradaClinica'])->name('historial.entradas.store');
    Route::get('/historial-clinico/{id}/entradas/{atencion}/editar', [HistorialClinicoWebController::class, 'editEntrada'])->name('historial.entradas.edit');
    Route::put('/historial-clinico/{id}/entradas/{atencion}', [HistorialClinicoWebController::class, 'updateEntrada'])->name('historial.entradas.update');
    Route::post('/historial-clinico/{id}/entradas/{atencion}/procedimientos', [HistorialClinicoWebController::class, 'storeProcedimiento'])->name('historial.procedimientos.store');
    Route::post('/historial-clinico/{id}/estudios', [HistorialClinicoWebController::class, 'storeEstudio'])->name('historial.estudios.store');
    Route::get('/historial-clinico/{id}/estudios/{idProcedimiento}/archivo', [HistorialClinicoWebController::class, 'verArchivoEstudio'])->name('historial.estudios.archivo');
    Route::delete('/historial-clinico/{id}/estudios/{idProcedimiento}', [HistorialClinicoWebController::class, 'destroyEstudio'])->name('historial.estudios.destroy');
    Route::delete('/historial-clinico/entradas/{id}', [HistorialClinicoWebController::class, 'anularEntrada'])->name('historial.entradas.anular');

    // =========================================================================
    // CU13â€“CU14: GestiÃ³n de citas y consulta de disponibilidad.
    // =========================================================================
    Route::middleware('module:citas')->prefix('citas')->name('citas.')->group(function () {
        Route::get('/', [CitaWebController::class, 'index'])->name('index');
        Route::post('/', [CitaWebController::class, 'store'])->name('store');
        Route::get('/visita', [VisitaWebController::class, 'index'])->name('visita');
        Route::post('/visita/plan', [VisitaWebController::class, 'planificar'])->name('visita.plan');
        Route::post('/visita/confirmar', [VisitaWebController::class, 'confirmar'])->name('visita.confirmar');
        Route::get('/solicitudes-n8n', [SolicitudN8nWebController::class, 'index'])->name('solicitudes-n8n');
        Route::post('/solicitudes-n8n/{id}/aprobar', [SolicitudN8nWebController::class, 'aprobar'])->whereNumber('id')->name('solicitudes-n8n.aprobar');
        Route::post('/solicitudes-n8n/{id}/rechazar', [SolicitudN8nWebController::class, 'rechazar'])->whereNumber('id')->name('solicitudes-n8n.rechazar');
        Route::post('/solicitudes-n8n/{id}/otro-horario', [SolicitudN8nWebController::class, 'otroHorario'])->whereNumber('id')->name('solicitudes-n8n.otro-horario');
        Route::post('/contactos-n8n/{id}/marcar-atendido', [SolicitudN8nWebController::class, 'atender'])->whereNumber('id')->name('contactos-n8n.marcar-atendido');
        Route::prefix('contactos-n8n/{contacto}')->where(['contacto' => '[0-9]+'])->name('contactos-n8n.')->group(function (): void {
            Route::get('/', [ConversacionRecepcionWebController::class, 'show'])->name('show');
            Route::post('/atender', [ConversacionRecepcionWebController::class, 'atender'])->name('atender');
            Route::get('/mensajes', [ConversacionRecepcionWebController::class, 'mensajes'])->name('mensajes');
            Route::post('/mensajes', [ConversacionRecepcionWebController::class, 'enviar'])->name('enviar');
            Route::post('/leer', [ConversacionRecepcionWebController::class, 'leer'])->name('leer');
            Route::post('/cerrar', [ConversacionRecepcionWebController::class, 'cerrar'])->name('cerrar');
            Route::post('/mensajes/{mensaje}/reintentar', [ConversacionRecepcionWebController::class, 'reintentar'])->whereNumber('mensaje')->name('reintentar');
        });
        Route::put('/servicios-n8n/{id}/modalidad', [SolicitudN8nWebController::class, 'modalidad'])->whereNumber('id')->name('servicios-n8n.modalidad');
        Route::get('/disponibilidad', [CitaWebController::class, 'consultarDisponibilidad'])->name('disponibilidad');
        Route::post('/urgente', [CitaWebController::class, 'urgente'])->name('urgente');
        Route::match(['put', 'post'], '/{id}/reprogramar', [CitaWebController::class, 'reprogramar'])->name('reprogramar');
        Route::match(['put', 'post'], '/{id}/cambiar-estado', [CitaWebController::class, 'cambiarEstado'])->name('cambiar-estado');
        Route::match(['put', 'post'], '/{id}/cancelar', [CitaWebController::class, 'cancelar'])->name('cancelar');
        Route::post('/bloqueos', [CitaWebController::class, 'storeBloqueo'])->name('bloqueos.store');
        Route::put('/bloqueos/{id}', [CitaWebController::class, 'updateBloqueo'])->name('bloqueos.update');
        Route::delete('/bloqueos/{id}', [CitaWebController::class, 'deleteBloqueo'])->name('bloqueos.destroy');
    });

    // =========================================================================
    // CU9â€“CU10, CU15 y CU31â€“CU35: AtenciÃ³n, diagnÃ³stico, procedimientos y atenciÃ³n estÃ©tica.
    // =========================================================================
    Route::middleware('module:atenciones')->prefix('atenciones')->name('atenciones.')->group(function () {
        Route::get('/', [AtencionWebController::class, 'index'])->name('index');
        Route::get('/crear', [AtencionWebController::class, 'create'])->name('create');
        Route::post('/', [AtencionWebController::class, 'store'])->name('store');
        Route::get('/urgente', [AtencionWebController::class, 'createUrgente'])->name('create-urgente');
        Route::post('/urgente', [AtencionWebController::class, 'storeUrgente'])->name('store-urgente');
        Route::post('/urgente/store', [AtencionWebController::class, 'storeUrgente'])->name('urgente.store');
        Route::get('/{id}', [AtencionWebController::class, 'show'])->name('show');
        Route::post('/{id}/iniciar', [AtencionWebController::class, 'iniciarPendiente'])->name('iniciar');
        Route::post('/{id}/iniciar-clinica', [AtencionWebController::class, 'iniciarClinicaUrgente'])->name('iniciar-clinica');
        Route::post('/{id}/finalizar', [AtencionWebController::class, 'finalizar'])->name('finalizar');
        Route::post('/{id}/cancelar', [AtencionWebController::class, 'cancelar'])->name('cancelar');
        Route::post('/{id}/diagnosticos', [AtencionWebController::class, 'storeDiagnostico'])->name('diagnosticos.store');
        Route::match(['put', 'post'], '/{id}/diagnosticos/{idDiagnostico}', [AtencionWebController::class, 'updateDiagnostico'])->name('diagnosticos.update');
        Route::post('/{id}/tratamientos', [AtencionWebController::class, 'storeTratamiento'])->name('tratamientos.store');
        Route::match(['put', 'post'], '/{id}/tratamientos/{idTratamiento}', [AtencionWebController::class, 'updateTratamiento'])->name('tratamientos.update');
        Route::post('/{id}/servicios', [AtencionWebController::class, 'storeServicio'])->name('servicios.store');
        Route::delete('/{id}/servicios/{idServicio}', [AtencionWebController::class, 'deleteServicio'])->name('servicios.delete');
        Route::post('/{id}/profesionales', [AtencionWebController::class, 'storeParticipante'])->name('profesionales.store');
        Route::post('/{id}/participantes', [AtencionWebController::class, 'storeParticipante'])->name('participantes.store');
        Route::delete('/{id}/profesionales/{idParticipacion}', [AtencionWebController::class, 'deleteParticipante'])->name('profesionales.delete');
        Route::delete('/{id}/participantes/{idParticipacion}', [AtencionWebController::class, 'deleteParticipante'])->name('participantes.delete');
        Route::post('/{id}/consumos', [AtencionWebController::class, 'storeConsumo'])->name('consumos.store');
        Route::post('/{id}/observaciones', [AtencionWebController::class, 'storeObservacion'])->name('observaciones.store');
    });

    // =========================================================================
    // CU11: GestiÃ³n de cirugÃ­as, consentimiento y controles postquirÃºrgicos.
    // =========================================================================
    Route::middleware('module:cirugias')->prefix('cirugias')->name('cirugias.')->group(function () {
        Route::get('/', [CirugiaWebController::class, 'index'])->name('index');
        Route::post('/', [CirugiaWebController::class, 'store'])->name('store');
        Route::get('/{id}', [CirugiaWebController::class, 'show'])->name('show');
        Route::post('/{id}/estado', [CirugiaWebController::class, 'cambiarEstado'])->name('cambiar-estado');
        Route::post('/{id}/consentimiento', [CirugiaWebController::class, 'confirmarConsentimiento'])->name('consentimiento');
        Route::get('/{id}/consentimiento/pdf', [DocumentoPdfController::class, 'consentimientoCirugiaPdf'])->name('consentimiento.pdf');
        Route::post('/{id}/controles', [CirugiaWebController::class, 'storeControl'])->name('controles.store');
        Route::delete('/{id}/controles/{idControl}', [CirugiaWebController::class, 'deleteControl'])->name('controles.destroy');
    });

    // =========================================================================
    // CU37â€“CU39: Reportes de ingresos, vacunaciones y pacientes atendidos.
    // =========================================================================
    Route::middleware('module:reportes')->prefix('reportes')->name('reportes.')->group(function () {
        Route::get('/stock-y-vencimientos', \App\Modulos\Reportes\Http\Controllers\Web\InventarioReporteController::class)->name('inventario');
        Route::get('/stock-y-vencimientos/{formato}', \App\Modulos\Reportes\Http\Controllers\Web\InventarioReporteController::class)
            ->whereIn('formato', ['pdf', 'xlsx'])->name('inventario.exportar');
        Route::get('/', [ReporteWebController::class, 'index'])->name('index');
        Route::get('/vacunaciones', [ReporteWebController::class, 'vacunaciones'])->name('vacunaciones');
        Route::get('/pacientes-atendidos', [ReporteWebController::class, 'pacientesAtendidos'])->name('pacientes-atendidos');
        Route::get('/exportar/{tipo}', [ReporteWebController::class, 'exportar'])->name('exportar');
    });
    Route::middleware(['module:reportes,view', 'throttle:60,1,reportes:'])->prefix('reportes')->name('reportes.')->group(function () {
        Route::post('/consulta', [DisenadorReportesWebController::class, 'vistaPrevia'])->name('consulta');
        Route::get('/opciones', [DisenadorReportesWebController::class, 'opciones'])->name('opciones');
        Route::post('/descarga', [DisenadorReportesWebController::class, 'exportar'])->name('descarga');
        Route::get('/exportaciones/{id}', [DisenadorReportesWebController::class, 'estado'])->whereUuid('id')->name('exportaciones.estado');
        Route::get('/exportaciones/{id}/archivo', [DisenadorReportesWebController::class, 'archivo'])->whereUuid('id')->name('exportaciones.archivo');
    });

    // =========================================================================
    // CU16â€“CU18: Cobros, pagos y cierre de caja.
    // =========================================================================
    Route::middleware('module:caja')->prefix('caja')->name('caja.')->group(function () {
        Route::get('/', [CajaWebController::class, 'index'])->name('index');
        Route::get('/cobro', [CajaWebController::class, 'cobroForm'])->name('cobro');
        Route::post('/cobro', [CajaWebController::class, 'procesarCobro'])->name('cobro.store');
        Route::get('/pagos/{id}/comprobante', [DocumentoPdfController::class, 'comprobantePagoPdf'])
            ->whereNumber('id')->name('comprobante');
        Route::get('/paypal', [PayPalWebController::class, 'create'])->name('paypal.create');
        Route::post('/paypal', [PayPalWebController::class, 'store'])->middleware('throttle:10,1')->name('paypal.store');
        Route::get('/paypal/{intento}', [PayPalWebController::class, 'show'])->whereUuid('intento')->name('paypal.show');
        Route::post('/paypal/{intento}/enviar-correo', [PayPalWebController::class, 'enviarCorreo'])
            ->whereUuid('intento')->middleware('throttle:3,1')->name('paypal.email');
        Route::post('/paypal/{intento}/consultar', [PayPalWebController::class, 'sync'])
            ->whereUuid('intento')->middleware('throttle:10,1')->name('paypal.sync');
        Route::get('/sesion', [\App\Modulos\CajaPagos\Http\Controllers\Web\SesionCajaController::class, 'index'])->name('sesion');
        Route::post('/sesion/abrir', [\App\Modulos\CajaPagos\Http\Controllers\Web\SesionCajaController::class, 'abrir'])->name('sesion.abrir');
        Route::post('/sesion/{id}/cerrar', [\App\Modulos\CajaPagos\Http\Controllers\Web\SesionCajaController::class, 'cerrar'])->whereNumber('id')->name('sesion.cerrar');
        Route::post('/sesion/{id}/conteo', [\App\Modulos\CajaPagos\Http\Controllers\Web\SesionCajaController::class, 'registrarConteo'])->whereNumber('id')->name('sesion.conteo');
        Route::get('/cierre', [CajaWebController::class, 'cierreForm'])->name('cierre');
        Route::get('/cierres/{id}', [CajaWebController::class, 'verCierre'])->whereNumber('id')->name('cierre.show');
        Route::post('/cierre', [CajaWebController::class, 'procesarCierre'])->name('cierre.store');
        Route::post('/pagos/{pago}/anular', [CajaWebController::class, 'anularPago'])->name('anular');
        Route::get('/cargos', [CajaWebController::class, 'cargos'])->name('cargos');
        Route::post('/cargos', [CajaWebController::class, 'guardarCargo'])->name('cargos.store');
        Route::put('/cargos/{cargo}', [CajaWebController::class, 'guardarCargo'])->name('cargos.update');
        Route::post('/anticipos/{pago}/aplicar', [CajaWebController::class, 'aplicarAnticipo'])->name('anticipos.aplicar');
        Route::post('/atenciones/{atencion}/gratuidad', [CajaWebController::class, 'registrarGratuidad'])->name('gratuidad');
        Route::get('/deudas', [CajaWebController::class, 'deudas'])->name('deudas');
        Route::post('/egresos', [CajaWebController::class, 'storeEgreso'])->name('egresos.store');
    });

    // MÃ³dulo de ConfiguraciÃ³n General de la ClÃ­nica
    Route::middleware('module:configuracion')->prefix('configuracion')->name('configuracion.')->group(function () {
        Route::get('/', [ConfiguracionWebController::class, 'index'])->name('index');
        Route::put('/', [ConfiguracionWebController::class, 'update'])->name('update');
        Route::get('/plantillas', [ConfiguracionWebController::class, 'plantillas'])->name('plantillas');
        Route::put('/plantillas', [ConfiguracionWebController::class, 'updatePlantillas'])->name('plantillas.update');
    });

    // =========================================================================
    // CU12 y CU40: Insumos, inventario y exportaciÃ³n de productos.
    // =========================================================================
    Route::middleware('module:inventario')->prefix('inventario')->name('inventario.')->group(function () {
        Route::get('/', [InventarioWebController::class, 'index'])->name('index');
        Route::get('/alertas', [InventarioWebController::class, 'alertas'])->name('alertas');
        Route::get('/productos/crear', [InventarioWebController::class, 'create'])->name('productos.create');
        Route::get('/productos/{id}/editar', [InventarioWebController::class, 'edit'])->name('productos.edit');
        Route::get('/productos/{id}', [InventarioWebController::class, 'show'])->name('productos.show');
        Route::get('/movimientos', [InventarioWebController::class, 'movimientos'])->name('movimientos');
        Route::post('/movimientos', [InventarioWebController::class, 'storeMovimiento'])->name('movimientos.store');
        Route::post('/regularizar', [InventarioWebController::class, 'regularizar'])->name('regularizar');
        Route::post('/productos', [InventarioWebController::class, 'storeProducto'])->name('productos.store');
        Route::put('/productos/{id}', [InventarioWebController::class, 'updateProducto'])->name('productos.update');
    });

    // =========================================================================
    Route::get('/inventario/lotes', [LoteWebController::class, 'index'])->name('inventario.lotes.index');
    Route::post('/inventario/lotes', [LoteWebController::class, 'store'])->name('inventario.lotes.store');
    Route::get('/inventario/lotes/{id}', [LoteWebController::class, 'show'])->name('inventario.lotes.show');
    Route::put('/inventario/lotes/{id}', [LoteWebController::class, 'update'])->name('inventario.lotes.update');

    // CU26: GestiÃ³n de recordatorios.
    // =========================================================================
    Route::middleware('module:recordatorios')->prefix('recordatorios')->name('recordatorios.')->group(function () {
        Route::get('/', [RecordatorioWebController::class, 'index'])->name('index');
        Route::get('/crear', [RecordatorioWebController::class, 'create'])->name('create');
        Route::post('/', [RecordatorioWebController::class, 'store'])->name('store');
        Route::get('/{recordatorio}/editar', [RecordatorioWebController::class, 'edit'])->name('edit');
        Route::put('/{recordatorio}', [RecordatorioWebController::class, 'update'])->name('update');
        Route::post('/{recordatorio}/marcar-enviado', [RecordatorioWebController::class, 'marcarEnviado'])->name('marcar-enviado');
        Route::post('/{recordatorio}/confirmar-manual', [RecordatorioWebController::class, 'confirmarManual'])->name('confirmar-manual');
        Route::post('/{recordatorio}/cancelar', [RecordatorioWebController::class, 'cancelar'])->name('cancelar');
    });

    // =========================================================================
    // CU20: GestiÃ³n del catÃ¡logo de servicios.
    // =========================================================================
    Route::middleware('module:servicios')->prefix('servicios')->name('servicios.')->group(function () {
        Route::get('/', [ServicioWebController::class, 'index'])->name('index');
        Route::get('/crear', [ServicioWebController::class, 'create'])->name('create');
        Route::post('/', [ServicioWebController::class, 'store'])->name('store');
        Route::get('/{servicio}/editar', [ServicioWebController::class, 'edit'])->name('edit');
        Route::put('/{servicio}', [ServicioWebController::class, 'update'])->name('update');
        Route::post('/{servicio}/toggle-estado', [ServicioWebController::class, 'toggleEstado'])->name('toggle-estado');
        Route::put('/{servicio}/tarifas/{especie}', [ServicioWebController::class, 'guardarTarifa'])->name('tarifas.update');
        Route::post('/{servicio}/tiempos', [ServicioWebController::class, 'storeTiempoEstimado'])->name('tiempos.store');
        Route::put('/tiempos/{tiempo}', [ServicioWebController::class, 'updateTiempoEstimado'])->name('tiempos.update');
        Route::delete('/tiempos/{tiempo}', [ServicioWebController::class, 'deleteTiempoEstimado'])->name('tiempos.delete');
    });

    // =========================================================================
    // CU21: GestiÃ³n de solicitudes de servicios a domicilio.
    // =========================================================================
    Route::middleware('module:profesionales')->post('/profesionales/{profesional}/habilitar-domicilio', [PlanificacionDomicilioController::class, 'habilitar'])->name('profesionales.domicilio');
    Route::middleware('module:servicio_domicilio')->prefix('domicilios')->name('domicilios.')->group(function () {
        Route::get('/planificaciones', [PlanificacionDomicilioController::class, 'index'])->name('planificaciones');
        Route::post('/planificaciones', [PlanificacionDomicilioController::class, 'guardar'])->name('planificaciones.store');
        Route::get('/planes-sugeridos', [PlanificacionDomicilioController::class, 'sugerir'])->name('planificaciones.sugerir');
        Route::get('/horarios-equipo', [PlanificacionDomicilioController::class, 'horarios'])->name('equipos.horarios');
        Route::get('/planificaciones/{planificacion}', [PlanificacionDomicilioController::class, 'show'])->name('planificaciones.show');
        Route::put('/planificaciones/{planificacion}', [PlanificacionDomicilioController::class, 'guardar'])->name('planificaciones.update');
        Route::post('/planificaciones/{planificacion}/recorrido', [PlanificacionDomicilioController::class, 'recorrido'])->name('planificaciones.recorrido');
        Route::post('/planificaciones/{planificacion}/visitas/{visita}', [PlanificacionDomicilioController::class, 'visita'])->name('planificaciones.visita');
        Route::post('/planificaciones/{planificacion}/visitas/{visita}/hora', [PlanificacionDomicilioController::class, 'reprogramar'])->name('planificaciones.hora');
        Route::get('/', [ServicioDomicilioWebController::class, 'index'])->name('index');
        Route::get('/crear', [ServicioDomicilioWebController::class, 'create'])->name('create');
        Route::get('/disponibilidad', [CitaWebController::class, 'consultarDisponibilidad'])->name('disponibilidad');
        Route::post('/', [ServicioDomicilioWebController::class, 'store'])->name('store');
        Route::get('/unidades', [\App\Modulos\ServiciosEspeciales\Http\Controllers\Web\VehiculoWebController::class, 'index'])->name('unidades.index');
        Route::post('/unidades', [\App\Modulos\ServiciosEspeciales\Http\Controllers\Web\VehiculoWebController::class, 'guardar'])->name('unidades.store');
        Route::put('/unidades/{vehiculo}', [\App\Modulos\ServiciosEspeciales\Http\Controllers\Web\VehiculoWebController::class, 'guardar'])->name('unidades.update');
        Route::post('/{domicilio}/cambiar-estado', [ServicioDomicilioWebController::class, 'cambiarEstado'])->name('cambiar-estado');
    });

    // =========================================================================
    // CU23: GestiÃ³n de proveedores y CU24: gestiÃ³n de compras.
    // =========================================================================
    Route::middleware('module:compras')->prefix('compras')->name('compras.')->group(function () {
        Route::get('/', [CompraWebController::class, 'index'])->name('index');
        Route::get('/crear', [CompraWebController::class, 'create'])->name('create');
        Route::post('/', [CompraWebController::class, 'store'])->name('store');
        Route::get('/proveedores', [CompraWebController::class, 'proveedores'])->name('proveedores');
        Route::post('/proveedores', [CompraWebController::class, 'storeProveedor'])->name('proveedores.store');
        Route::put('/proveedores/{proveedor}', [CompraWebController::class, 'updateProveedor'])->name('proveedores.update');
        Route::get('/{compra}', [CompraWebController::class, 'show'])->name('show');
    });

    // =========================================================================
    // CU19: GestiÃ³n y venta de productos Pet Shop.
    // =========================================================================
    Route::middleware('module:petshop')->prefix('petshop')->name('petshop.')->group(function () {
        Route::get('/', [PetShopWebController::class, 'index'])->name('index');
        Route::get('/crear', [PetShopWebController::class, 'create'])->name('create');
        Route::get('/ventas', [PetShopWebController::class, 'historialVentas'])->name('ventas');
        Route::get('/buscar-codigo', [PetShopWebController::class, 'buscarPorCodigo'])->name('buscar-codigo');
        Route::post('/', [PetShopWebController::class, 'store'])->name('store');
        Route::get('/productos/{id}', [InventarioWebController::class, 'show'])->name('productos.show');
        Route::get('/movimientos', [InventarioWebController::class, 'movimientos'])->name('movimientos');
        Route::post('/movimientos', [InventarioWebController::class, 'storeMovimiento'])->name('movimientos.store');
        Route::get('/{producto}/editar', [PetShopWebController::class, 'edit'])->name('edit');
        Route::put('/{producto}', [PetShopWebController::class, 'update'])->name('update');
        Route::post('/venta', [PetShopWebController::class, 'procesarVenta'])->name('venta.store');
    });

    // =========================================================================
    // FunciÃ³n adicional: hospitalizaciÃ³n e internaciÃ³n.
    // =========================================================================
    Route::middleware('module:internaciones')->prefix('internaciones')->name('internaciones.')->group(function () {
        Route::get('/', [InternacionWebController::class, 'index'])->name('index');
        Route::post('/', [InternacionWebController::class, 'store'])->name('store');
        Route::get('/{internacion}', [InternacionWebController::class, 'show'])->name('show');
        Route::post('/{internacion}/seguimiento', [InternacionWebController::class, 'storeSeguimiento'])->name('seguimiento.store');
        Route::post('/{internacion}/alta', [InternacionWebController::class, 'darAlta'])->name('alta');
        Route::post('/{internacion}/cambiar-jaula', [InternacionWebController::class, 'cambiarJaula'])->name('cambiar-jaula');
    });

    // =========================================================================
    // CU25: Gestión de paquetes y suscripciones.
    // =========================================================================
    Route::get('/paquetes/suscripciones', [PaqueteWebController::class, 'suscripciones'])->name('paquetes.suscripciones');
    Route::middleware(CheckSubscriptionReception::class)->group(function () {
        Route::post('/paquetes/suscripciones/agenda', [PaqueteWebController::class, 'consultarAgenda'])->name('paquetes.suscripciones.agenda');
        Route::post('/paquetes/suscripciones', [PaqueteWebController::class, 'storeSuscripcion'])->name('paquetes.suscripciones.store');

        Route::get('/paquetes/suscripciones/{suscripcion}', [ContratacionWebController::class, 'show'])->name('paquetes.suscripciones.show');
        Route::post('/paquetes/suscripciones/{suscripcion}/contrato', [ContratacionWebController::class, 'contrato'])->name('paquetes.suscripciones.contrato');
        Route::post('/paquetes/suscripciones/{suscripcion}/confirmar', [ContratacionWebController::class, 'confirmar'])->name('paquetes.suscripciones.confirmar');
        Route::post('/paquetes/suscripciones/{suscripcion}/descartar', [ContratacionWebController::class, 'descartar'])->name('paquetes.suscripciones.descartar');
        Route::post('/paquetes/suscripciones/{suscripcion}/renovacion-automatica', [ContratacionWebController::class, 'renovacionAutomatica'])->name('paquetes.suscripciones.renovacion-automatica');
        Route::post('/paquetes/suscripciones/{suscripcion}/sesiones/{sesion}/profesional', [ContratacionWebController::class, 'asignarProfesional'])->whereNumber('sesion')->name('paquetes.suscripciones.asignar-profesional');
        Route::post('/paquetes/suscripciones/{suscripcion}/sesiones/{sesion}/recuperar', [ContratacionWebController::class, 'recuperar'])->whereNumber('sesion')->name('paquetes.suscripciones.recuperar');
        Route::post('/paquetes/suscripciones/{suscripcion}/firmado', [ContratacionWebController::class, 'adjuntarFirmado'])->name('paquetes.suscripciones.firmado.adjuntar');
        Route::get('/paquetes/suscripciones/{suscripcion}/firmado', [ContratacionWebController::class, 'firmado'])->name('paquetes.suscripciones.firmado');
    });

    Route::middleware('module:paquetes')->prefix('paquetes')->name('paquetes.')->group(function () {
        Route::get('/', [PaqueteWebController::class, 'index'])->name('index');
        Route::post('/', [PaqueteWebController::class, 'store'])->name('store');
        Route::get('/crear', [PaqueteWebController::class, 'create'])->name('create');
        Route::get('/{paquete}/editar', [PaqueteWebController::class, 'edit'])->name('edit');
        Route::put('/{paquete}', [PaqueteWebController::class, 'update'])->name('update');
        Route::post('/{paquete}/toggle-estado', [PaqueteWebController::class, 'toggleEstado'])->name('toggle-estado');
        Route::post('/suscripciones/{suscripcion}/cancelar', [PaqueteWebController::class, 'cancelarSuscripcion'])->name('suscripciones.cancelar');
    });

    // =========================================================================
    // Portal de Autoservicio para Propietarios
    // =========================================================================
    Route::prefix('portal')->name('portal.')->group(function () {
        Route::get('/', [PortalWebController::class, 'index'])->name('index');
        Route::get('/mascotas/nueva', [PortalWebController::class, 'nuevaMascota'])->name('mascotas.nueva');
        Route::post('/mascotas', [PortalWebController::class, 'registrarMascota'])->name('mascotas.registrar');
        Route::get('/mascota/{id}', [PortalWebController::class, 'mascota'])->name('mascota');
        Route::get('/mascota/{id}/carnet', [DocumentoPdfController::class, 'carnetVacunacionPdf'])->name('carnet');
        Route::get('/receta/{id}', [DocumentoPdfController::class, 'recetaPdf'])->name('receta');
    });
});
