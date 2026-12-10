<?php

use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\CajaPagos\Services\CierrePeriodo;
use App\Modulos\ComprasProveedores\Models\Proveedor;
use App\Modulos\ComprasProveedores\Services\CatalogoProveedores;
use App\Modulos\ComprasProveedores\Services\RegistrarCompra;
use App\Modulos\InventarioProductos\Models\Producto;
use App\Modulos\InventarioProductos\Services\CatalogoProductos;
use App\Modulos\InventarioProductos\Services\GestionLotes;
use App\Modulos\InventarioProductos\Services\MovimientosInventario;
use App\Modulos\InventarioProductos\Services\VentaInventario;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

if (getenv('DB_DATABASE') !== 'petdiatria_test' || getenv('DB_USERNAME') !== 'petdiatria_test_runner') {
    exit(2);
}
putenv('PETDIATRIA_TEST_PROFILE=pgsql');
require dirname(__DIR__).'/bootstrap.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
\App\Support\BaseDatosPruebas::verificar($app['db']->connection());
$d = json_decode($argv[2], true, 512, JSON_THROW_ON_ERROR);
try {
    Auth::loginUsingId($d['usuario']);
    echo "READY\n";
    flush();
    $r = match ($argv[1]) {
        'venta' => app(VentaInventario::class)->confirmar($d),
        'compra' => app(RegistrarCompra::class)->confirmar($d),
        'consumo' => app(MovimientosInventario::class)->consumir($d),
        'movimiento' => app(MovimientosInventario::class)->manual($d),
        'lote' => app(GestionLotes::class)->guardar($d),
        'proveedor' => app(CatalogoProveedores::class)->guardar($d),
        'producto_inactivo' => app(CatalogoProductos::class)->guardar(['estado' => 'INACTIVO'], 'inventario', Producto::findOrFail($d['id_producto'])),
        'proveedor_inactivo' => app(CatalogoProveedores::class)->guardar(['estado' => 'INACTIVO'], Proveedor::findOrFail($d['id_proveedor'])),
        'cierre' => app(CierrePeriodo::class)->cerrar(Usuario::findOrFail($d['usuario']), $d),
        default => throw new RuntimeException('Operación desconocida'),
    };
    echo json_encode(['ok' => true])."\n";
} catch (ValidationException|HttpException $e) {
    echo json_encode(['ok' => false, 'rechazo' => true])."\n";
} catch (Throwable $e) {
    fwrite(STDERR, get_class($e).': '.$e->getMessage());
    exit(1);
}
