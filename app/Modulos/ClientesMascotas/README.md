# Clientes y Mascotas

Propietarios, personas, pacientes, especies y razas.

Namespace: `App\Modulos\ClientesMascotas`.

- `Http/Controllers/Api/EspecieController.php`
- `Http/Controllers/Api/PacienteController.php`
- `Http/Controllers/Api/PersonaController.php`
- `Http/Controllers/Api/PropietarioController.php`
- `Http/Controllers/Api/RazaController.php`
- `Http/Controllers/Web/ClienteWebController.php`
- `Http/Resources/EspecieResource.php`
- `Http/Resources/PacienteResource.php`
- `Http/Resources/PersonaResource.php`
- `Http/Resources/PropietarioResource.php`
- `Http/Resources/RazaResource.php`

Mapa general y dependencias: [Organización por paquetes](../../../docs/ORGANIZACION_PAQUETES.md).

## Modelos

- `Models/Especie.php`
- `Models/Paciente.php`
- `Models/Persona.php`
- `Models/Propietario.php`
- `Models/Raza.php`

Las relaciones con otros paquetes se importan explícitamente. Las factories permanecen en `database/factories/` y se asocian mediante `UseFactory`.
