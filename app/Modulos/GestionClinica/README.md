# Gestión Clínica

Historia clínica, diagnósticos, tratamientos, recetas, vacunas y desparasitación.

Namespace: `App\Modulos\GestionClinica`.

- `Http/Controllers/Api/AdministracionMedicamentoController.php`
- `Http/Controllers/Api/AtencionVeterinariaController.php`
- `Http/Controllers/Api/DesparasitacionController.php`
- `Http/Controllers/Api/DetalleRecetaController.php`
- `Http/Controllers/Api/DiagnosticoController.php`
- `Http/Controllers/Api/EstudioLaboratorioController.php`
- `Http/Controllers/Api/FichaMedicaController.php`
- `Http/Controllers/Api/MedicamentoController.php`
- `Http/Controllers/Api/RecetaController.php`
- `Http/Controllers/Api/RegistroSignosVitalController.php`
- `Http/Controllers/Api/TratamientoController.php`
- `Http/Controllers/Api/VacunacionController.php`
- `Http/Controllers/Web/HistorialClinicoWebController.php`
- `Http/Resources/AdministracionMedicamentoResource.php`
- `Http/Resources/AtencionVeterinariaResource.php`
- `Http/Resources/DesparasitacionResource.php`
- `Http/Resources/DetalleRecetaResource.php`
- `Http/Resources/DiagnosticoResource.php`
- `Http/Resources/EstudioLaboratorioResource.php`
- `Http/Resources/FichaMedicaResource.php`
- `Http/Resources/MedicamentoResource.php`
- `Http/Resources/RecetaResource.php`
- `Http/Resources/RegistroSignosVitalResource.php`
- `Http/Resources/TratamientoResource.php`
- `Http/Resources/VacunacionResource.php`
- `Services/DatosTratamiento.php`

Mapa general y dependencias: [Organización por paquetes](../../../docs/ORGANIZACION_PAQUETES.md).

## Modelos

- `Models/AdministracionMedicamento.php`
- `Models/AtencionTratamiento.php`
- `Models/AtencionVeterinaria.php`
- `Models/Desparasitacion.php`
- `Models/DetalleReceta.php`
- `Models/Diagnostico.php`
- `Models/EstudioLaboratorio.php`
- `Models/FichaMedica.php`
- `Models/Medicamento.php`
- `Models/ObservacionRegistro.php`
- `Models/Receta.php`
- `Models/RegistroSignosVital.php`
- `Models/Tratamiento.php`
- `Models/Vacunacion.php`

Las relaciones con otros paquetes se importan explícitamente. Las factories permanecen en `database/factories/` y se asocian mediante `UseFactory`.
