# Organización por paquetes de casos de uso

Reorganización del 02-11-2026 solicitada a partir de tres capturas de «3.1. Identificar Paquetes». Los diez nombres provienen de esas capturas; esta agrupación no certifica la implementación de requisitos pendientes.

La aplicación mantiene una sola instalación Laravel. Sus modelos Eloquent, controladores web, controladores API, recursos JSON y servicios de negocio se agrupan físicamente en `app/Modulos/`. Cada paquete usa el namespace `App\Modulos\NombrePaquete` y conserva subcarpetas por responsabilidad. Composer ya registra `App\` → `app/`; no requiere un cargador adicional.

| Paquete | Carpeta | Responsabilidad |
| --- | --- | --- |
| Administración y Seguridad | `app/Modulos/AdministracionSeguridad/` | Usuarios, roles, permisos, autenticación, configuración y auditoría. |
| Clientes y Mascotas | `app/Modulos/ClientesMascotas/` | Propietarios, personas, pacientes, especies y razas. |
| Gestión Clínica | `app/Modulos/GestionClinica/` | Historia clínica, diagnósticos, tratamientos, recetas, vacunas y desparasitación. |
| Agenda y Atención | `app/Modulos/AgendaAtencion/` | Citas, disponibilidad, bloqueos, admisión, atención y recordatorios. |
| Inventario y Productos | `app/Modulos/InventarioProductos/` | Productos médicos y Pet Shop, lotes, existencias, movimientos, consumos y ventas. |
| Servicios y Profesionales | `app/Modulos/ServiciosProfesionales/` | Catálogo de servicios, profesionales, asignaciones, horarios y tiempos. |
| Compras y Proveedores | `app/Modulos/ComprasProveedores/` | Proveedores, compras y sus detalles. |
| Servicios Especiales | `app/Modulos/ServiciosEspeciales/` | Cirugías, internaciones, atención estética, domicilios, paquetes y suscripciones. |
| Caja y Pagos | `app/Modulos/CajaPagos/` | Cobros, pagos, egresos, descuentos, cierres y PayPal Sandbox. |
| Reportes | `app/Modulos/Reportes/` | Reportes y resúmenes de indicadores del panel. |

## Estructura de un paquete

```text
app/Modulos/NombrePaquete/
├── Models/
├── Http/Controllers/Web/
├── Http/Controllers/Api/
├── Http/Resources/
└── Services/
```

Solo se crean las subcarpetas que contienen clases. Clientes y Mascotas utiliza sus controladores y recursos; no tenía servicios independientes que trasladar.

## Elementos compartidos y límites

- `app/Modulos/*/Models/`: modelos agrupados por paquete. Las relaciones entre paquetes usan importaciones explícitas; nombres de tablas, claves y datos se conservan. Ya no existe `app/Models/`.
- `app/Http/Controllers/`: controlador base y entradas transversales `BuscadorWebController`, `PortalWebController` y `DocumentoPdfController`. El PDF atiende documentos clínicos y contables.
- `app/Http/Middleware/`, `app/Providers/`, `app/Console/` y `app/Mail/`: infraestructura de acceso, arranque, tareas y correo.
- `routes/web.php`, `routes/api.php` y `routes/console.php`: composición central de rutas, con referencias a las nuevas clases. Se preservan nombres, URL y middleware.
- `resources/views/`, `resources/js/` y `resources/css/`: presentación; sus vistas ya están agrupadas por funcionalidad y mantienen sus nombres.
- `database/`: migraciones, factories, seeders y SQL comunes; no se modifica el esquema por reorganizar clases.
- `tests/`: pruebas funcionales, con importaciones actualizadas al paquete correspondiente.

Agenda y Atención coordina el ingreso, la cita y la atención. Gestión Clínica contiene el contenido médico; Servicios Especiales agrupa los flujos de cirugía, internación, estética y domicilio. Inventario y Productos ejecuta la venta y el movimiento de existencias, con el control financiero de Caja y Pagos. Compras y Proveedores registra compras usando las reglas de existencias del inventario. Servicios y Profesionales conserva el catálogo general; paquetes de servicios y suscripciones pertenecen a Servicios Especiales.

Las dependencias entre paquetes usan importaciones explícitas. Los permisos de negocio siguen utilizando sus claves existentes (`caja`, `inventario`, etc.); los diez paquetes de arquitectura no son diez permisos nuevos. Las entradas transversales del panel se agrupan en Reportes por sus indicadores; esto no añade reportes funcionales nuevos.

## Mapa de archivos trasladados

El mapa permite localizar las rutas antiguas citadas en notas históricas. Para nuevos cambios utilizar la columna de destino.

| Archivo anterior | Archivo actual |
| --- | --- |
| `app/Http/Controllers/Api/CargoController.php` | `app/Modulos/AdministracionSeguridad/Http/Controllers/Api/CargoController.php` |
| `app/Http/Controllers/Api/CuentaController.php` | `app/Modulos/AdministracionSeguridad/Http/Controllers/Api/CuentaController.php` |
| `app/Http/Controllers/Api/PermisoController.php` | `app/Modulos/AdministracionSeguridad/Http/Controllers/Api/PermisoController.php` |
| `app/Http/Controllers/Api/RolController.php` | `app/Modulos/AdministracionSeguridad/Http/Controllers/Api/RolController.php` |
| `app/Http/Controllers/Api/UsuarioController.php` | `app/Modulos/AdministracionSeguridad/Http/Controllers/Api/UsuarioController.php` |
| `app/Http/Controllers/Web/AuditoriaWebController.php` | `app/Modulos/AdministracionSeguridad/Http/Controllers/Web/AuditoriaWebController.php` |
| `app/Http/Controllers/Web/AuthController.php` | `app/Modulos/AdministracionSeguridad/Http/Controllers/Web/AuthController.php` |
| `app/Http/Controllers/Web/ConfiguracionWebController.php` | `app/Modulos/AdministracionSeguridad/Http/Controllers/Web/ConfiguracionWebController.php` |
| `app/Http/Controllers/Web/PasswordResetController.php` | `app/Modulos/AdministracionSeguridad/Http/Controllers/Web/PasswordResetController.php` |
| `app/Http/Controllers/Web/PerfilWebController.php` | `app/Modulos/AdministracionSeguridad/Http/Controllers/Web/PerfilWebController.php` |
| `app/Http/Controllers/Web/UsuarioWebController.php` | `app/Modulos/AdministracionSeguridad/Http/Controllers/Web/UsuarioWebController.php` |
| `app/Http/Resources/CargoResource.php` | `app/Modulos/AdministracionSeguridad/Http/Resources/CargoResource.php` |
| `app/Http/Resources/CuentaResource.php` | `app/Modulos/AdministracionSeguridad/Http/Resources/CuentaResource.php` |
| `app/Http/Resources/PermisoResource.php` | `app/Modulos/AdministracionSeguridad/Http/Resources/PermisoResource.php` |
| `app/Http/Resources/RolResource.php` | `app/Modulos/AdministracionSeguridad/Http/Resources/RolResource.php` |
| `app/Http/Resources/UsuarioResource.php` | `app/Modulos/AdministracionSeguridad/Http/Resources/UsuarioResource.php` |
| `app/Services/AuditService.php` | `app/Modulos/AdministracionSeguridad/Services/AuditService.php` |
| `app/Services/PermisosSistema.php` | `app/Modulos/AdministracionSeguridad/Services/PermisosSistema.php` |
| `app/Services/TotpService.php` | `app/Modulos/AdministracionSeguridad/Services/TotpService.php` |
| `app/Http/Controllers/Api/AtencionController.php` | `app/Modulos/AgendaAtencion/Http/Controllers/Api/AtencionController.php` |
| `app/Http/Controllers/Api/AtencionServicioController.php` | `app/Modulos/AgendaAtencion/Http/Controllers/Api/AtencionServicioController.php` |
| `app/Http/Controllers/Api/BloqueoAgendaController.php` | `app/Modulos/AgendaAtencion/Http/Controllers/Api/BloqueoAgendaController.php` |
| `app/Http/Controllers/Api/CitaController.php` | `app/Modulos/AgendaAtencion/Http/Controllers/Api/CitaController.php` |
| `app/Http/Controllers/Api/DetalleCitaController.php` | `app/Modulos/AgendaAtencion/Http/Controllers/Api/DetalleCitaController.php` |
| `app/Http/Controllers/Api/ParticipacionAtencionController.php` | `app/Modulos/AgendaAtencion/Http/Controllers/Api/ParticipacionAtencionController.php` |
| `app/Http/Controllers/Api/RecordatorioController.php` | `app/Modulos/AgendaAtencion/Http/Controllers/Api/RecordatorioController.php` |
| `app/Http/Controllers/Web/AtencionWebController.php` | `app/Modulos/AgendaAtencion/Http/Controllers/Web/AtencionWebController.php` |
| `app/Http/Controllers/Web/CitaWebController.php` | `app/Modulos/AgendaAtencion/Http/Controllers/Web/CitaWebController.php` |
| `app/Http/Controllers/Web/NotificacionWebController.php` | `app/Modulos/AgendaAtencion/Http/Controllers/Web/NotificacionWebController.php` |
| `app/Http/Controllers/Web/RecordatorioWebController.php` | `app/Modulos/AgendaAtencion/Http/Controllers/Web/RecordatorioWebController.php` |
| `app/Http/Resources/AtencionResource.php` | `app/Modulos/AgendaAtencion/Http/Resources/AtencionResource.php` |
| `app/Http/Resources/AtencionServicioResource.php` | `app/Modulos/AgendaAtencion/Http/Resources/AtencionServicioResource.php` |
| `app/Http/Resources/BloqueoAgendaResource.php` | `app/Modulos/AgendaAtencion/Http/Resources/BloqueoAgendaResource.php` |
| `app/Http/Resources/CitaResource.php` | `app/Modulos/AgendaAtencion/Http/Resources/CitaResource.php` |
| `app/Http/Resources/DetalleCitaResource.php` | `app/Modulos/AgendaAtencion/Http/Resources/DetalleCitaResource.php` |
| `app/Http/Resources/ParticipacionAtencionResource.php` | `app/Modulos/AgendaAtencion/Http/Resources/ParticipacionAtencionResource.php` |
| `app/Http/Resources/RecordatorioResource.php` | `app/Modulos/AgendaAtencion/Http/Resources/RecordatorioResource.php` |
| `app/Services/AgendaCitas.php` | `app/Modulos/AgendaAtencion/Services/AgendaCitas.php` |
| `app/Services/CancelarCita.php` | `app/Modulos/AgendaAtencion/Services/CancelarCita.php` |
| `app/Services/ConsultarDisponibilidad.php` | `app/Modulos/AgendaAtencion/Services/ConsultarDisponibilidad.php` |
| `app/Services/DuracionCita.php` | `app/Modulos/AgendaAtencion/Services/DuracionCita.php` |
| `app/Services/GestionAgenda.php` | `app/Modulos/AgendaAtencion/Services/GestionAgenda.php` |
| `app/Services/NotificacionInternaRecordatorio.php` | `app/Modulos/AgendaAtencion/Services/NotificacionInternaRecordatorio.php` |
| `app/Services/ServicioParaAtencion.php` | `app/Modulos/AgendaAtencion/Services/ServicioParaAtencion.php` |
| `app/Http/Controllers/Api/AplicacionPagoController.php` | `app/Modulos/CajaPagos/Http/Controllers/Api/AplicacionPagoController.php` |
| `app/Http/Controllers/Api/CierreCajaController.php` | `app/Modulos/CajaPagos/Http/Controllers/Api/CierreCajaController.php` |
| `app/Http/Controllers/Api/DetallePagoController.php` | `app/Modulos/CajaPagos/Http/Controllers/Api/DetallePagoController.php` |
| `app/Http/Controllers/Api/DevolucionPagoController.php` | `app/Modulos/CajaPagos/Http/Controllers/Api/DevolucionPagoController.php` |
| `app/Http/Controllers/Api/EgresoCajaController.php` | `app/Modulos/CajaPagos/Http/Controllers/Api/EgresoCajaController.php` |
| `app/Http/Controllers/Api/MetodoPagoController.php` | `app/Modulos/CajaPagos/Http/Controllers/Api/MetodoPagoController.php` |
| `app/Http/Controllers/Api/PagoAtencionController.php` | `app/Modulos/CajaPagos/Http/Controllers/Api/PagoAtencionController.php` |
| `app/Http/Controllers/Api/PagoController.php` | `app/Modulos/CajaPagos/Http/Controllers/Api/PagoController.php` |
| `app/Http/Controllers/Api/PagoVentaController.php` | `app/Modulos/CajaPagos/Http/Controllers/Api/PagoVentaController.php` |
| `app/Http/Controllers/Web/CajaWebController.php` | `app/Modulos/CajaPagos/Http/Controllers/Web/CajaWebController.php` |
| `app/Http/Controllers/Web/PayPalWebController.php` | `app/Modulos/CajaPagos/Http/Controllers/Web/PayPalWebController.php` |
| `app/Http/Resources/AplicacionPagoResource.php` | `app/Modulos/CajaPagos/Http/Resources/AplicacionPagoResource.php` |
| `app/Http/Resources/CierreCajaResource.php` | `app/Modulos/CajaPagos/Http/Resources/CierreCajaResource.php` |
| `app/Http/Resources/DetallePagoResource.php` | `app/Modulos/CajaPagos/Http/Resources/DetallePagoResource.php` |
| `app/Http/Resources/DevolucionPagoResource.php` | `app/Modulos/CajaPagos/Http/Resources/DevolucionPagoResource.php` |
| `app/Http/Resources/EgresoCajaResource.php` | `app/Modulos/CajaPagos/Http/Resources/EgresoCajaResource.php` |
| `app/Http/Resources/MetodoPagoResource.php` | `app/Modulos/CajaPagos/Http/Resources/MetodoPagoResource.php` |
| `app/Http/Resources/PagoAtencionResource.php` | `app/Modulos/CajaPagos/Http/Resources/PagoAtencionResource.php` |
| `app/Http/Resources/PagoResource.php` | `app/Modulos/CajaPagos/Http/Resources/PagoResource.php` |
| `app/Http/Resources/PagoVentaResource.php` | `app/Modulos/CajaPagos/Http/Resources/PagoVentaResource.php` |
| `app/Services/CierrePeriodo.php` | `app/Modulos/CajaPagos/Services/CierrePeriodo.php` |
| `app/Services/ControlCaja.php` | `app/Modulos/CajaPagos/Services/ControlCaja.php` |
| `app/Services/Moneda.php` | `app/Modulos/CajaPagos/Services/Moneda.php` |
| `app/Services/PagoPayPalService.php` | `app/Modulos/CajaPagos/Services/PagoPayPalService.php` |
| `app/Services/PayPalClient.php` | `app/Modulos/CajaPagos/Services/PayPalClient.php` |
| `app/Http/Controllers/Api/EspecieController.php` | `app/Modulos/ClientesMascotas/Http/Controllers/Api/EspecieController.php` |
| `app/Http/Controllers/Api/PacienteController.php` | `app/Modulos/ClientesMascotas/Http/Controllers/Api/PacienteController.php` |
| `app/Http/Controllers/Api/PersonaController.php` | `app/Modulos/ClientesMascotas/Http/Controllers/Api/PersonaController.php` |
| `app/Http/Controllers/Api/PropietarioController.php` | `app/Modulos/ClientesMascotas/Http/Controllers/Api/PropietarioController.php` |
| `app/Http/Controllers/Api/RazaController.php` | `app/Modulos/ClientesMascotas/Http/Controllers/Api/RazaController.php` |
| `app/Http/Controllers/Web/ClienteWebController.php` | `app/Modulos/ClientesMascotas/Http/Controllers/Web/ClienteWebController.php` |
| `app/Http/Resources/EspecieResource.php` | `app/Modulos/ClientesMascotas/Http/Resources/EspecieResource.php` |
| `app/Http/Resources/PacienteResource.php` | `app/Modulos/ClientesMascotas/Http/Resources/PacienteResource.php` |
| `app/Http/Resources/PersonaResource.php` | `app/Modulos/ClientesMascotas/Http/Resources/PersonaResource.php` |
| `app/Http/Resources/PropietarioResource.php` | `app/Modulos/ClientesMascotas/Http/Resources/PropietarioResource.php` |
| `app/Http/Resources/RazaResource.php` | `app/Modulos/ClientesMascotas/Http/Resources/RazaResource.php` |
| `app/Http/Controllers/Api/CompraController.php` | `app/Modulos/ComprasProveedores/Http/Controllers/Api/CompraController.php` |
| `app/Http/Controllers/Api/DetalleCompraController.php` | `app/Modulos/ComprasProveedores/Http/Controllers/Api/DetalleCompraController.php` |
| `app/Http/Controllers/Api/ProveedorController.php` | `app/Modulos/ComprasProveedores/Http/Controllers/Api/ProveedorController.php` |
| `app/Http/Controllers/Web/CompraWebController.php` | `app/Modulos/ComprasProveedores/Http/Controllers/Web/CompraWebController.php` |
| `app/Http/Resources/CompraResource.php` | `app/Modulos/ComprasProveedores/Http/Resources/CompraResource.php` |
| `app/Http/Resources/DetalleCompraResource.php` | `app/Modulos/ComprasProveedores/Http/Resources/DetalleCompraResource.php` |
| `app/Http/Resources/ProveedorResource.php` | `app/Modulos/ComprasProveedores/Http/Resources/ProveedorResource.php` |
| `app/Services/CatalogoProveedores.php` | `app/Modulos/ComprasProveedores/Services/CatalogoProveedores.php` |
| `app/Services/RegistrarCompra.php` | `app/Modulos/ComprasProveedores/Services/RegistrarCompra.php` |
| `app/Http/Controllers/Api/AdministracionMedicamentoController.php` | `app/Modulos/GestionClinica/Http/Controllers/Api/AdministracionMedicamentoController.php` |
| `app/Http/Controllers/Api/AtencionVeterinariaController.php` | `app/Modulos/GestionClinica/Http/Controllers/Api/AtencionVeterinariaController.php` |
| `app/Http/Controllers/Api/DesparasitacionController.php` | `app/Modulos/GestionClinica/Http/Controllers/Api/DesparasitacionController.php` |
| `app/Http/Controllers/Api/DetalleRecetaController.php` | `app/Modulos/GestionClinica/Http/Controllers/Api/DetalleRecetaController.php` |
| `app/Http/Controllers/Api/DiagnosticoController.php` | `app/Modulos/GestionClinica/Http/Controllers/Api/DiagnosticoController.php` |
| `app/Http/Controllers/Api/EstudioLaboratorioController.php` | `app/Modulos/GestionClinica/Http/Controllers/Api/EstudioLaboratorioController.php` |
| `app/Http/Controllers/Api/FichaMedicaController.php` | `app/Modulos/GestionClinica/Http/Controllers/Api/FichaMedicaController.php` |
| `app/Http/Controllers/Api/MedicamentoController.php` | `app/Modulos/GestionClinica/Http/Controllers/Api/MedicamentoController.php` |
| `app/Http/Controllers/Api/RecetaController.php` | `app/Modulos/GestionClinica/Http/Controllers/Api/RecetaController.php` |
| `app/Http/Controllers/Api/RegistroSignosVitalController.php` | `app/Modulos/GestionClinica/Http/Controllers/Api/RegistroSignosVitalController.php` |
| `app/Http/Controllers/Api/TratamientoController.php` | `app/Modulos/GestionClinica/Http/Controllers/Api/TratamientoController.php` |
| `app/Http/Controllers/Api/VacunacionController.php` | `app/Modulos/GestionClinica/Http/Controllers/Api/VacunacionController.php` |
| `app/Http/Controllers/Web/HistorialClinicoWebController.php` | `app/Modulos/GestionClinica/Http/Controllers/Web/HistorialClinicoWebController.php` |
| `app/Http/Resources/AdministracionMedicamentoResource.php` | `app/Modulos/GestionClinica/Http/Resources/AdministracionMedicamentoResource.php` |
| `app/Http/Resources/AtencionVeterinariaResource.php` | `app/Modulos/GestionClinica/Http/Resources/AtencionVeterinariaResource.php` |
| `app/Http/Resources/DesparasitacionResource.php` | `app/Modulos/GestionClinica/Http/Resources/DesparasitacionResource.php` |
| `app/Http/Resources/DetalleRecetaResource.php` | `app/Modulos/GestionClinica/Http/Resources/DetalleRecetaResource.php` |
| `app/Http/Resources/DiagnosticoResource.php` | `app/Modulos/GestionClinica/Http/Resources/DiagnosticoResource.php` |
| `app/Http/Resources/EstudioLaboratorioResource.php` | `app/Modulos/GestionClinica/Http/Resources/EstudioLaboratorioResource.php` |
| `app/Http/Resources/FichaMedicaResource.php` | `app/Modulos/GestionClinica/Http/Resources/FichaMedicaResource.php` |
| `app/Http/Resources/MedicamentoResource.php` | `app/Modulos/GestionClinica/Http/Resources/MedicamentoResource.php` |
| `app/Http/Resources/RecetaResource.php` | `app/Modulos/GestionClinica/Http/Resources/RecetaResource.php` |
| `app/Http/Resources/RegistroSignosVitalResource.php` | `app/Modulos/GestionClinica/Http/Resources/RegistroSignosVitalResource.php` |
| `app/Http/Resources/TratamientoResource.php` | `app/Modulos/GestionClinica/Http/Resources/TratamientoResource.php` |
| `app/Http/Resources/VacunacionResource.php` | `app/Modulos/GestionClinica/Http/Resources/VacunacionResource.php` |
| `app/Services/DatosTratamiento.php` | `app/Modulos/GestionClinica/Services/DatosTratamiento.php` |
| `app/Http/Controllers/Api/DetalleVentaController.php` | `app/Modulos/InventarioProductos/Http/Controllers/Api/DetalleVentaController.php` |
| `app/Http/Controllers/Api/LoteController.php` | `app/Modulos/InventarioProductos/Http/Controllers/Api/LoteController.php` |
| `app/Http/Controllers/Api/MovimientoInventarioController.php` | `app/Modulos/InventarioProductos/Http/Controllers/Api/MovimientoInventarioController.php` |
| `app/Http/Controllers/Api/ProductoController.php` | `app/Modulos/InventarioProductos/Http/Controllers/Api/ProductoController.php` |
| `app/Http/Controllers/Api/UsoProductoAtencionController.php` | `app/Modulos/InventarioProductos/Http/Controllers/Api/UsoProductoAtencionController.php` |
| `app/Http/Controllers/Api/VentaController.php` | `app/Modulos/InventarioProductos/Http/Controllers/Api/VentaController.php` |
| `app/Http/Controllers/Web/InventarioWebController.php` | `app/Modulos/InventarioProductos/Http/Controllers/Web/InventarioWebController.php` |
| `app/Http/Controllers/Web/LoteWebController.php` | `app/Modulos/InventarioProductos/Http/Controllers/Web/LoteWebController.php` |
| `app/Http/Controllers/Web/PetShopWebController.php` | `app/Modulos/InventarioProductos/Http/Controllers/Web/PetShopWebController.php` |
| `app/Http/Resources/DetalleVentaResource.php` | `app/Modulos/InventarioProductos/Http/Resources/DetalleVentaResource.php` |
| `app/Http/Resources/LoteResource.php` | `app/Modulos/InventarioProductos/Http/Resources/LoteResource.php` |
| `app/Http/Resources/MovimientoInventarioResource.php` | `app/Modulos/InventarioProductos/Http/Resources/MovimientoInventarioResource.php` |
| `app/Http/Resources/ProductoResource.php` | `app/Modulos/InventarioProductos/Http/Resources/ProductoResource.php` |
| `app/Http/Resources/UsoProductoAtencionResource.php` | `app/Modulos/InventarioProductos/Http/Resources/UsoProductoAtencionResource.php` |
| `app/Http/Resources/VentaResource.php` | `app/Modulos/InventarioProductos/Http/Resources/VentaResource.php` |
| `app/Services/AccesoInventario.php` | `app/Modulos/InventarioProductos/Services/AccesoInventario.php` |
| `app/Services/CatalogoProductos.php` | `app/Modulos/InventarioProductos/Services/CatalogoProductos.php` |
| `app/Services/Existencias.php` | `app/Modulos/InventarioProductos/Services/Existencias.php` |
| `app/Services/GestionLotes.php` | `app/Modulos/InventarioProductos/Services/GestionLotes.php` |
| `app/Services/MovimientosInventario.php` | `app/Modulos/InventarioProductos/Services/MovimientosInventario.php` |
| `app/Services/OperacionInventario.php` | `app/Modulos/InventarioProductos/Services/OperacionInventario.php` |
| `app/Services/VentaInventario.php` | `app/Modulos/InventarioProductos/Services/VentaInventario.php` |
| `app/Http/Controllers/Api/DashboardController.php` | `app/Modulos/Reportes/Http/Controllers/Api/DashboardController.php` |
| `app/Http/Controllers/Web/DashboardWebController.php` | `app/Modulos/Reportes/Http/Controllers/Web/DashboardWebController.php` |
| `app/Http/Controllers/Web/ReporteWebController.php` | `app/Modulos/Reportes/Http/Controllers/Web/ReporteWebController.php` |
| `app/Services/ReporteVentas.php` | `app/Modulos/Reportes/Services/ReporteVentas.php` |
| `app/Http/Controllers/Api/AtencionEsteticaController.php` | `app/Modulos/ServiciosEspeciales/Http/Controllers/Api/AtencionEsteticaController.php` |
| `app/Http/Controllers/Api/CirugiaController.php` | `app/Modulos/ServiciosEspeciales/Http/Controllers/Api/CirugiaController.php` |
| `app/Http/Controllers/Api/DetallePaqueteController.php` | `app/Modulos/ServiciosEspeciales/Http/Controllers/Api/DetallePaqueteController.php` |
| `app/Http/Controllers/Api/InternacionController.php` | `app/Modulos/ServiciosEspeciales/Http/Controllers/Api/InternacionController.php` |
| `app/Http/Controllers/Api/PaqueteController.php` | `app/Modulos/ServiciosEspeciales/Http/Controllers/Api/PaqueteController.php` |
| `app/Http/Controllers/Api/ProcedimientoController.php` | `app/Modulos/ServiciosEspeciales/Http/Controllers/Api/ProcedimientoController.php` |
| `app/Http/Controllers/Api/SeguimientoInternacionController.php` | `app/Modulos/ServiciosEspeciales/Http/Controllers/Api/SeguimientoInternacionController.php` |
| `app/Http/Controllers/Api/ServicioDomicilioController.php` | `app/Modulos/ServiciosEspeciales/Http/Controllers/Api/ServicioDomicilioController.php` |
| `app/Http/Controllers/Api/SuscripcionController.php` | `app/Modulos/ServiciosEspeciales/Http/Controllers/Api/SuscripcionController.php` |
| `app/Http/Controllers/Web/CirugiaWebController.php` | `app/Modulos/ServiciosEspeciales/Http/Controllers/Web/CirugiaWebController.php` |
| `app/Http/Controllers/Web/InternacionWebController.php` | `app/Modulos/ServiciosEspeciales/Http/Controllers/Web/InternacionWebController.php` |
| `app/Http/Controllers/Web/PaqueteWebController.php` | `app/Modulos/ServiciosEspeciales/Http/Controllers/Web/PaqueteWebController.php` |
| `app/Http/Controllers/Web/ServicioDomicilioWebController.php` | `app/Modulos/ServiciosEspeciales/Http/Controllers/Web/ServicioDomicilioWebController.php` |
| `app/Http/Resources/AtencionEsteticaResource.php` | `app/Modulos/ServiciosEspeciales/Http/Resources/AtencionEsteticaResource.php` |
| `app/Http/Resources/CirugiaResource.php` | `app/Modulos/ServiciosEspeciales/Http/Resources/CirugiaResource.php` |
| `app/Http/Resources/DetallePaqueteResource.php` | `app/Modulos/ServiciosEspeciales/Http/Resources/DetallePaqueteResource.php` |
| `app/Http/Resources/InternacionResource.php` | `app/Modulos/ServiciosEspeciales/Http/Resources/InternacionResource.php` |
| `app/Http/Resources/PaqueteResource.php` | `app/Modulos/ServiciosEspeciales/Http/Resources/PaqueteResource.php` |
| `app/Http/Resources/ProcedimientoResource.php` | `app/Modulos/ServiciosEspeciales/Http/Resources/ProcedimientoResource.php` |
| `app/Http/Resources/SeguimientoInternacionResource.php` | `app/Modulos/ServiciosEspeciales/Http/Resources/SeguimientoInternacionResource.php` |
| `app/Http/Resources/ServicioDomicilioResource.php` | `app/Modulos/ServiciosEspeciales/Http/Resources/ServicioDomicilioResource.php` |
| `app/Http/Resources/SuscripcionResource.php` | `app/Modulos/ServiciosEspeciales/Http/Resources/SuscripcionResource.php` |
| `app/Services/GestionPaquetes.php` | `app/Modulos/ServiciosEspeciales/Services/GestionPaquetes.php` |
| `app/Http/Controllers/Api/AjusteTiempoRazaController.php` | `app/Modulos/ServiciosProfesionales/Http/Controllers/Api/AjusteTiempoRazaController.php` |
| `app/Http/Controllers/Api/HorarioProfesionalController.php` | `app/Modulos/ServiciosProfesionales/Http/Controllers/Api/HorarioProfesionalController.php` |
| `app/Http/Controllers/Api/ProfesionalController.php` | `app/Modulos/ServiciosProfesionales/Http/Controllers/Api/ProfesionalController.php` |
| `app/Http/Controllers/Api/ServicioController.php` | `app/Modulos/ServiciosProfesionales/Http/Controllers/Api/ServicioController.php` |
| `app/Http/Controllers/Api/TiempoEstimadoController.php` | `app/Modulos/ServiciosProfesionales/Http/Controllers/Api/TiempoEstimadoController.php` |
| `app/Http/Controllers/Web/ProfesionalWebController.php` | `app/Modulos/ServiciosProfesionales/Http/Controllers/Web/ProfesionalWebController.php` |
| `app/Http/Controllers/Web/ServicioWebController.php` | `app/Modulos/ServiciosProfesionales/Http/Controllers/Web/ServicioWebController.php` |
| `app/Http/Resources/AjusteTiempoRazaResource.php` | `app/Modulos/ServiciosProfesionales/Http/Resources/AjusteTiempoRazaResource.php` |
| `app/Http/Resources/HorarioProfesionalResource.php` | `app/Modulos/ServiciosProfesionales/Http/Resources/HorarioProfesionalResource.php` |
| `app/Http/Resources/ProfesionalResource.php` | `app/Modulos/ServiciosProfesionales/Http/Resources/ProfesionalResource.php` |
| `app/Http/Resources/ServicioResource.php` | `app/Modulos/ServiciosProfesionales/Http/Resources/ServicioResource.php` |
| `app/Http/Resources/TiempoEstimadoResource.php` | `app/Modulos/ServiciosProfesionales/Http/Resources/TiempoEstimadoResource.php` |
| `app/Services/GestionServicios.php` | `app/Modulos/ServiciosProfesionales/Services/GestionServicios.php` |
| `app/Services/ValidarHorarioProfesional.php` | `app/Modulos/ServiciosProfesionales/Services/ValidarHorarioProfesional.php` |

## Verificación local de la primera etapa

El 02-11-2026: 147 pruebas aprobadas, 796 comprobaciones y 15 omitidas que requieren PostgreSQL. Igual resultado antes/después. Se cargaron las 178 clases trasladadas y se conservaron los contratos de las 512 rutas; 206 archivos PHP sin errores de sintaxis. No se verificó despliegue ni pago externo. El mapa de este documento describe ubicaciones, no certifica requisitos pendientes.

## Modelos incorporados a los paquetes

La segunda etapa del 02-11-2026 traslada los 71 modelos a `app/Modulos/NombrePaquete/Models/`. Reportes consulta las entidades de otros paquetes y no necesita modelos propios. Los modelos originales de autenticación `Usuario` y `User` quedan en Administración y Seguridad; se conserva el proveedor de autenticación configurado con `Usuario`.

Las 66 factories existentes permanecen en `database/factories/` y se vinculan mediante el atributo `UseFactory` de Laravel 12. Sus referencias a modelos usan los nuevos namespaces; `UserFactory` declara su modelo explícitamente para que la creación directa de la factory también funcione. Seeder, pruebas, vistas, configuración de autenticación, controladores, servicios y relaciones se actualizaron. No hay migraciones nuevas ni cambios de tablas.

Se corrigió además una referencia anterior del panel a `App\Models\Cliente`, clase inexistente: el conteo y listado de clientes consultan `Propietario`, igual que el módulo de Clientes y Mascotas. La prueba `tests/Feature/DashboardPropietariosTest.php` cubre esa consulta.

Verificación de esta etapa: 71 contratos Eloquent preservados (tablas, claves, tipos, atributos y casts), 216 relaciones y 66 factories comprobadas; 512 rutas idénticas. Suite: 148 aprobadas, 799 comprobaciones y 15 omitidas que requieren PostgreSQL. Cachés de rutas y vistas generadas y limpiadas. No acredita un despliegue ni una transacción externa.

| Modelo anterior | Modelo actual |
| --- | --- |
| `app/Models/AdministracionMedicamento.php` | `app/Modulos/GestionClinica/Models/AdministracionMedicamento.php` |
| `app/Models/AjusteTiempoRaza.php` | `app/Modulos/ServiciosProfesionales/Models/AjusteTiempoRaza.php` |
| `app/Models/AplicacionPago.php` | `app/Modulos/CajaPagos/Models/AplicacionPago.php` |
| `app/Models/Atencion.php` | `app/Modulos/AgendaAtencion/Models/Atencion.php` |
| `app/Models/AtencionEstetica.php` | `app/Modulos/ServiciosEspeciales/Models/AtencionEstetica.php` |
| `app/Models/AtencionServicio.php` | `app/Modulos/AgendaAtencion/Models/AtencionServicio.php` |
| `app/Models/AtencionTratamiento.php` | `app/Modulos/GestionClinica/Models/AtencionTratamiento.php` |
| `app/Models/AtencionVeterinaria.php` | `app/Modulos/GestionClinica/Models/AtencionVeterinaria.php` |
| `app/Models/AuditoriaLog.php` | `app/Modulos/AdministracionSeguridad/Models/AuditoriaLog.php` |
| `app/Models/BloqueoAgenda.php` | `app/Modulos/AgendaAtencion/Models/BloqueoAgenda.php` |
| `app/Models/Cargo.php` | `app/Modulos/AdministracionSeguridad/Models/Cargo.php` |
| `app/Models/CierreCaja.php` | `app/Modulos/CajaPagos/Models/CierreCaja.php` |
| `app/Models/Cirugia.php` | `app/Modulos/ServiciosEspeciales/Models/Cirugia.php` |
| `app/Models/Cita.php` | `app/Modulos/AgendaAtencion/Models/Cita.php` |
| `app/Models/Compra.php` | `app/Modulos/ComprasProveedores/Models/Compra.php` |
| `app/Models/Configuracion.php` | `app/Modulos/AdministracionSeguridad/Models/Configuracion.php` |
| `app/Models/ControlCirugia.php` | `app/Modulos/ServiciosEspeciales/Models/ControlCirugia.php` |
| `app/Models/Cuenta.php` | `app/Modulos/AdministracionSeguridad/Models/Cuenta.php` |
| `app/Models/Desparasitacion.php` | `app/Modulos/GestionClinica/Models/Desparasitacion.php` |
| `app/Models/DetalleCita.php` | `app/Modulos/AgendaAtencion/Models/DetalleCita.php` |
| `app/Models/DetalleCompra.php` | `app/Modulos/ComprasProveedores/Models/DetalleCompra.php` |
| `app/Models/DetallePago.php` | `app/Modulos/CajaPagos/Models/DetallePago.php` |
| `app/Models/DetallePaquete.php` | `app/Modulos/ServiciosEspeciales/Models/DetallePaquete.php` |
| `app/Models/DetalleReceta.php` | `app/Modulos/GestionClinica/Models/DetalleReceta.php` |
| `app/Models/DetalleVenta.php` | `app/Modulos/InventarioProductos/Models/DetalleVenta.php` |
| `app/Models/DevolucionPago.php` | `app/Modulos/CajaPagos/Models/DevolucionPago.php` |
| `app/Models/Diagnostico.php` | `app/Modulos/GestionClinica/Models/Diagnostico.php` |
| `app/Models/EgresoCaja.php` | `app/Modulos/CajaPagos/Models/EgresoCaja.php` |
| `app/Models/Especie.php` | `app/Modulos/ClientesMascotas/Models/Especie.php` |
| `app/Models/EstudioLaboratorio.php` | `app/Modulos/GestionClinica/Models/EstudioLaboratorio.php` |
| `app/Models/FichaMedica.php` | `app/Modulos/GestionClinica/Models/FichaMedica.php` |
| `app/Models/HorarioProfesional.php` | `app/Modulos/ServiciosProfesionales/Models/HorarioProfesional.php` |
| `app/Models/Internacion.php` | `app/Modulos/ServiciosEspeciales/Models/Internacion.php` |
| `app/Models/Lote.php` | `app/Modulos/InventarioProductos/Models/Lote.php` |
| `app/Models/Medicamento.php` | `app/Modulos/GestionClinica/Models/Medicamento.php` |
| `app/Models/MetodoPago.php` | `app/Modulos/CajaPagos/Models/MetodoPago.php` |
| `app/Models/MovimientoInventario.php` | `app/Modulos/InventarioProductos/Models/MovimientoInventario.php` |
| `app/Models/ObservacionRegistro.php` | `app/Modulos/GestionClinica/Models/ObservacionRegistro.php` |
| `app/Models/Paciente.php` | `app/Modulos/ClientesMascotas/Models/Paciente.php` |
| `app/Models/Pago.php` | `app/Modulos/CajaPagos/Models/Pago.php` |
| `app/Models/PagoAtencion.php` | `app/Modulos/CajaPagos/Models/PagoAtencion.php` |
| `app/Models/PagoPayPal.php` | `app/Modulos/CajaPagos/Models/PagoPayPal.php` |
| `app/Models/PagoVenta.php` | `app/Modulos/CajaPagos/Models/PagoVenta.php` |
| `app/Models/Paquete.php` | `app/Modulos/ServiciosEspeciales/Models/Paquete.php` |
| `app/Models/ParticipacionAtencion.php` | `app/Modulos/AgendaAtencion/Models/ParticipacionAtencion.php` |
| `app/Models/Permiso.php` | `app/Modulos/AdministracionSeguridad/Models/Permiso.php` |
| `app/Models/Persona.php` | `app/Modulos/ClientesMascotas/Models/Persona.php` |
| `app/Models/Procedimiento.php` | `app/Modulos/ServiciosEspeciales/Models/Procedimiento.php` |
| `app/Models/Producto.php` | `app/Modulos/InventarioProductos/Models/Producto.php` |
| `app/Models/Profesional.php` | `app/Modulos/ServiciosProfesionales/Models/Profesional.php` |
| `app/Models/ProfesionalServicio.php` | `app/Modulos/ServiciosProfesionales/Models/ProfesionalServicio.php` |
| `app/Models/Propietario.php` | `app/Modulos/ClientesMascotas/Models/Propietario.php` |
| `app/Models/Proveedor.php` | `app/Modulos/ComprasProveedores/Models/Proveedor.php` |
| `app/Models/Raza.php` | `app/Modulos/ClientesMascotas/Models/Raza.php` |
| `app/Models/Receta.php` | `app/Modulos/GestionClinica/Models/Receta.php` |
| `app/Models/Recordatorio.php` | `app/Modulos/AgendaAtencion/Models/Recordatorio.php` |
| `app/Models/RegistroAcceso.php` | `app/Modulos/AdministracionSeguridad/Models/RegistroAcceso.php` |
| `app/Models/RegistroSignosVital.php` | `app/Modulos/GestionClinica/Models/RegistroSignosVital.php` |
| `app/Models/Rol.php` | `app/Modulos/AdministracionSeguridad/Models/Rol.php` |
| `app/Models/RolPermiso.php` | `app/Modulos/AdministracionSeguridad/Models/RolPermiso.php` |
| `app/Models/SeguimientoInternacion.php` | `app/Modulos/ServiciosEspeciales/Models/SeguimientoInternacion.php` |
| `app/Models/Servicio.php` | `app/Modulos/ServiciosProfesionales/Models/Servicio.php` |
| `app/Models/ServicioDomicilio.php` | `app/Modulos/ServiciosEspeciales/Models/ServicioDomicilio.php` |
| `app/Models/Suscripcion.php` | `app/Modulos/ServiciosEspeciales/Models/Suscripcion.php` |
| `app/Models/TiempoEstimado.php` | `app/Modulos/ServiciosProfesionales/Models/TiempoEstimado.php` |
| `app/Models/Tratamiento.php` | `app/Modulos/GestionClinica/Models/Tratamiento.php` |
| `app/Models/User.php` | `app/Modulos/AdministracionSeguridad/Models/User.php` |
| `app/Models/UsoProductoAtencion.php` | `app/Modulos/InventarioProductos/Models/UsoProductoAtencion.php` |
| `app/Models/Usuario.php` | `app/Modulos/AdministracionSeguridad/Models/Usuario.php` |
| `app/Models/Vacunacion.php` | `app/Modulos/GestionClinica/Models/Vacunacion.php` |
| `app/Models/Venta.php` | `app/Modulos/InventarioProductos/Models/Venta.php` |
