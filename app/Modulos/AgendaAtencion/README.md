# Agenda y Atención

Citas, disponibilidad, bloqueos, admisión, atención y recordatorios.

Namespace: `App\Modulos\AgendaAtencion`.

- `Http/Controllers/Api/AtencionController.php`
- `Http/Controllers/Api/AtencionServicioController.php`
- `Http/Controllers/Api/BloqueoAgendaController.php`
- `Http/Controllers/Api/CitaController.php`
- `Http/Controllers/Api/DetalleCitaController.php`
- `Http/Controllers/Api/ParticipacionAtencionController.php`
- `Http/Controllers/Api/RecordatorioController.php`
- `Http/Controllers/Web/AtencionWebController.php`
- `Http/Controllers/Web/CitaWebController.php`
- `Http/Controllers/Web/NotificacionWebController.php`
- `Http/Controllers/Web/RecordatorioWebController.php`
- `Http/Resources/AtencionResource.php`
- `Http/Resources/AtencionServicioResource.php`
- `Http/Resources/BloqueoAgendaResource.php`
- `Http/Resources/CitaResource.php`
- `Http/Resources/DetalleCitaResource.php`
- `Http/Resources/ParticipacionAtencionResource.php`
- `Http/Resources/RecordatorioResource.php`
- `Services/AgendaCitas.php`
- `Services/CancelarCita.php`
- `Services/ConsultarDisponibilidad.php`
- `Services/DuracionCita.php`
- `Services/GestionAgenda.php`
- `Services/NotificacionInternaRecordatorio.php`
- `Services/ServicioParaAtencion.php`

Mapa general y dependencias: [Organización por paquetes](../../../docs/ORGANIZACION_PAQUETES.md).

## Modelos

- `Models/Atencion.php`
- `Models/AtencionServicio.php`
- `Models/BloqueoAgenda.php`
- `Models/Cita.php`
- `Models/DetalleCita.php`
- `Models/ParticipacionAtencion.php`
- `Models/Recordatorio.php`

Las relaciones con otros paquetes se importan explícitamente. Las factories permanecen en `database/factories/` y se asocian mediante `UseFactory`.
