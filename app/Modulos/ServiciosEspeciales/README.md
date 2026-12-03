# Servicios Especiales

Cirugías, internaciones, atención estética, domicilios, paquetes y suscripciones.

Namespace: `App\Modulos\ServiciosEspeciales`.

- `Http/Controllers/Api/AtencionEsteticaController.php`
- `Http/Controllers/Api/CirugiaController.php`
- `Http/Controllers/Api/DetallePaqueteController.php`
- `Http/Controllers/Api/InternacionController.php`
- `Http/Controllers/Api/PaqueteController.php`
- `Http/Controllers/Api/ProcedimientoController.php`
- `Http/Controllers/Api/SeguimientoInternacionController.php`
- `Http/Controllers/Api/ServicioDomicilioController.php`
- `Http/Controllers/Api/SuscripcionController.php`
- `Http/Controllers/Web/CirugiaWebController.php`
- `Http/Controllers/Web/InternacionWebController.php`
- `Http/Controllers/Web/PaqueteWebController.php`
- `Http/Controllers/Web/ServicioDomicilioWebController.php`
- `Http/Resources/AtencionEsteticaResource.php`
- `Http/Resources/CirugiaResource.php`
- `Http/Resources/DetallePaqueteResource.php`
- `Http/Resources/InternacionResource.php`
- `Http/Resources/PaqueteResource.php`
- `Http/Resources/ProcedimientoResource.php`
- `Http/Resources/SeguimientoInternacionResource.php`
- `Http/Resources/ServicioDomicilioResource.php`
- `Http/Resources/SuscripcionResource.php`
- `Services/GestionPaquetes.php`

Mapa general y dependencias: [Organización por paquetes](../../../docs/ORGANIZACION_PAQUETES.md).

## Modelos

- `Models/AtencionEstetica.php`
- `Models/Cirugia.php`
- `Models/ControlCirugia.php`
- `Models/DetallePaquete.php`
- `Models/Internacion.php`
- `Models/Paquete.php`
- `Models/Procedimiento.php`
- `Models/SeguimientoInternacion.php`
- `Models/ServicioDomicilio.php`
- `Models/Suscripcion.php`

Las relaciones con otros paquetes se importan explícitamente. Las factories permanecen en `database/factories/` y se asocian mediante `UseFactory`.
