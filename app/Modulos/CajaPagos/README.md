# Caja y Pagos

Cobros, pagos, egresos, descuentos, cierres y PayPal Sandbox.

Namespace: `App\Modulos\CajaPagos`.

- `Http/Controllers/Api/AplicacionPagoController.php`
- `Http/Controllers/Api/CierreCajaController.php`
- `Http/Controllers/Api/DetallePagoController.php`
- `Http/Controllers/Api/DevolucionPagoController.php`
- `Http/Controllers/Api/EgresoCajaController.php`
- `Http/Controllers/Api/MetodoPagoController.php`
- `Http/Controllers/Api/PagoAtencionController.php`
- `Http/Controllers/Api/PagoController.php`
- `Http/Controllers/Api/PagoVentaController.php`
- `Http/Controllers/Web/CajaWebController.php`
- `Http/Controllers/Web/PayPalWebController.php`
- `Http/Resources/AplicacionPagoResource.php`
- `Http/Resources/CierreCajaResource.php`
- `Http/Resources/DetallePagoResource.php`
- `Http/Resources/DevolucionPagoResource.php`
- `Http/Resources/EgresoCajaResource.php`
- `Http/Resources/MetodoPagoResource.php`
- `Http/Resources/PagoAtencionResource.php`
- `Http/Resources/PagoResource.php`
- `Http/Resources/PagoVentaResource.php`
- `Services/CierrePeriodo.php`
- `Services/ControlCaja.php`
- `Services/Moneda.php`
- `Services/PagoPayPalService.php`
- `Services/PayPalClient.php`

Mapa general y dependencias: [Organización por paquetes](../../../docs/ORGANIZACION_PAQUETES.md).

## Modelos

- `Models/AplicacionPago.php`
- `Models/CierreCaja.php`
- `Models/DetallePago.php`
- `Models/DevolucionPago.php`
- `Models/EgresoCaja.php`
- `Models/MetodoPago.php`
- `Models/Pago.php`
- `Models/PagoAtencion.php`
- `Models/PagoPayPal.php`
- `Models/PagoVenta.php`

Las relaciones con otros paquetes se importan explícitamente. Las factories permanecen en `database/factories/` y se asocian mediante `UseFactory`.
