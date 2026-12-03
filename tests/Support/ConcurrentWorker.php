<?php

use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AgendaAtencion\Models\Cita;
use App\Modulos\AgendaAtencion\Services\AgendaCitas;
use App\Modulos\AgendaAtencion\Services\GestionAgenda;
use App\Modulos\CajaPagos\Http\Controllers\Web\CajaWebController;
use App\Modulos\CajaPagos\Models\Pago;
use App\Modulos\CajaPagos\Services\CierrePeriodo;
use App\Modulos\ClientesMascotas\Http\Controllers\Web\ClienteWebController;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

// Solo para la base PostgreSQL desechable de las pruebas de concurrencia.
if (! str_starts_with((string) getenv('DB_DATABASE'), 'petdiatria_revision11_')) {
    exit(2);
}
require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$d = json_decode($argv[2], true, 512, JSON_THROW_ON_ERROR);
try {
    if ($argv[1] === 'reserva') {
        app(AgendaCitas::class)->reservar($d['prof'], Carbon\Carbon::parse($d['inicio']), Carbon\Carbon::parse($d['fin']), null, fn () => Cita::create(['id_profesional' => $d['prof'], 'id_paciente' => $d['pac'], 'fecha_hora_inicio' => $d['inicio'], 'fecha_hora_fin' => $d['fin'], 'estado' => 'CONFIRMADA']));
    } elseif ($argv[1] === 'bloqueo') {
        app(GestionAgenda::class)->bloqueo(['id_profesional' => $d['prof'], 'fecha_hora_inicio' => $d['inicio'], 'fecha_hora_fin' => $d['fin'], 'motivo' => 'Prueba simultánea']);
    } elseif ($argv[1] === 'cierre') {
        app(CierrePeriodo::class)->cerrar(Usuario::findOrFail($d['usuario']), $d);
    } elseif ($argv[1] === 'registrar_propietario') {
        Auth::loginUsingId($d['usuario']);
        app(ClienteWebController::class)->store(Request::create('/clientes', 'POST', $d['datos']));
    } elseif ($argv[1] === 'anular') {
        Auth::loginUsingId($d['usuario']);
        app(CajaWebController::class)->anularPago(Request::create('/', 'POST', ['motivo' => 'Prueba simultánea']), Pago::findOrFail($d['pago']));
    } else {
        exit(2);
    }
    echo json_encode(['ok' => true]);
} catch (ValidationException|HttpException $e) {
    echo json_encode(['ok' => false, 'rechazo' => true, 'errores' => $e instanceof ValidationException ? $e->errors() : []]);
} catch (Throwable $e) {
    fwrite(STDERR, get_class($e).': '.$e->getMessage());
    exit(1);
}
