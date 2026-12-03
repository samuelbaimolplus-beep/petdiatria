# Inventario y Productos

Productos médicos y Pet Shop, lotes, existencias, movimientos, consumos y ventas.

Namespace: `App\Modulos\InventarioProductos`.

- `Http/Controllers/Api/DetalleVentaController.php`
- `Http/Controllers/Api/LoteController.php`
- `Http/Controllers/Api/MovimientoInventarioController.php`
- `Http/Controllers/Api/ProductoController.php`
- `Http/Controllers/Api/UsoProductoAtencionController.php`
- `Http/Controllers/Api/VentaController.php`
- `Http/Controllers/Web/InventarioWebController.php`
- `Http/Controllers/Web/LoteWebController.php`
- `Http/Controllers/Web/PetShopWebController.php`
- `Http/Resources/DetalleVentaResource.php`
- `Http/Resources/LoteResource.php`
- `Http/Resources/MovimientoInventarioResource.php`
- `Http/Resources/ProductoResource.php`
- `Http/Resources/UsoProductoAtencionResource.php`
- `Http/Resources/VentaResource.php`
- `Services/AccesoInventario.php`
- `Services/CatalogoProductos.php`
- `Services/Existencias.php`
- `Services/GestionLotes.php`
- `Services/MovimientosInventario.php`
- `Services/OperacionInventario.php`
- `Services/VentaInventario.php`

Mapa general y dependencias: [Organización por paquetes](../../../docs/ORGANIZACION_PAQUETES.md).

## Modelos

- `Models/DetalleVenta.php`
- `Models/Lote.php`
- `Models/MovimientoInventario.php`
- `Models/Producto.php`
- `Models/UsoProductoAtencion.php`
- `Models/Venta.php`

Las relaciones con otros paquetes se importan explícitamente. Las factories permanecen en `database/factories/` y se asocian mediante `UseFactory`.
