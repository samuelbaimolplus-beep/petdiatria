# Compras y Proveedores

Proveedores, compras y sus detalles.

Namespace: `App\Modulos\ComprasProveedores`.

- `Http/Controllers/Api/CompraController.php`
- `Http/Controllers/Api/DetalleCompraController.php`
- `Http/Controllers/Api/ProveedorController.php`
- `Http/Controllers/Web/CompraWebController.php`
- `Http/Resources/CompraResource.php`
- `Http/Resources/DetalleCompraResource.php`
- `Http/Resources/ProveedorResource.php`
- `Services/CatalogoProveedores.php`
- `Services/RegistrarCompra.php`

Mapa general y dependencias: [Organización por paquetes](../../../docs/ORGANIZACION_PAQUETES.md).

## Modelos

- `Models/Compra.php`
- `Models/DetalleCompra.php`
- `Models/Proveedor.php`

Las relaciones con otros paquetes se importan explícitamente. Las factories permanecen en `database/factories/` y se asocian mediante `UseFactory`.
