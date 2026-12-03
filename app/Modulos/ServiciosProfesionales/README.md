# Servicios y Profesionales

Catálogo de servicios, profesionales, asignaciones, horarios y tiempos.

Namespace: `App\Modulos\ServiciosProfesionales`.

- `Http/Controllers/Api/AjusteTiempoRazaController.php`
- `Http/Controllers/Api/HorarioProfesionalController.php`
- `Http/Controllers/Api/ProfesionalController.php`
- `Http/Controllers/Api/ServicioController.php`
- `Http/Controllers/Api/TiempoEstimadoController.php`
- `Http/Controllers/Web/ProfesionalWebController.php`
- `Http/Controllers/Web/ServicioWebController.php`
- `Http/Resources/AjusteTiempoRazaResource.php`
- `Http/Resources/HorarioProfesionalResource.php`
- `Http/Resources/ProfesionalResource.php`
- `Http/Resources/ServicioResource.php`
- `Http/Resources/TiempoEstimadoResource.php`
- `Services/GestionServicios.php`
- `Services/ValidarHorarioProfesional.php`

Mapa general y dependencias: [Organización por paquetes](../../../docs/ORGANIZACION_PAQUETES.md).

## Modelos

- `Models/AjusteTiempoRaza.php`
- `Models/HorarioProfesional.php`
- `Models/Profesional.php`
- `Models/ProfesionalServicio.php`
- `Models/Servicio.php`
- `Models/TiempoEstimado.php`

Las relaciones con otros paquetes se importan explícitamente. Las factories permanecen en `database/factories/` y se asocian mediante `UseFactory`.
