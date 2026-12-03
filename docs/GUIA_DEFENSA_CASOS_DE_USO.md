# Guía de navegación del código por casos de uso

> Actualización 02-11-2026: inventario y catálogos, evidencia y límites en `docs/ALINEACION_9_CASOS_2026-11-02.md`. CU38–CU40 de la lista del usuario se respaldan en RF de inventario; los CU originales de reportes conservan su numeración.

> Actualización 01-11-2026: para CU04, CU09, CU11, CU14, CU15, CU16, CU18, CU28, CU29, CU30 y el CU37 de la lista del usuario, consultar `docs/ALINEACION_11_CASOS_2026-11-01.md`. Esta guía es navegación, no prueba de funcionamiento. El CU37 original es reporte de ingresos; el CU37 del plan aprobado corresponde a PayPal Sandbox por acuerdo explícito. No se renumera el documento original.

**Proyecto:** Petdiatria — aplicación interna de gestión veterinaria.  
**Base de correspondencia:** `Proy_9_SI1_CORREGIDO_petdiatria_completo.docx`, casos CU1–CU40.  
**Propósito:** permitir que durante la defensa se pase desde el caso del documento a las rutas, controlador, vista y, cuando corresponda, al modelo/migración de datos.

## Cómo seguir un caso en el código

1. Abrir `routes/web.php` y buscar el nombre de ruta indicado en la tabla. Las rutas web están agrupadas por módulo y protegidas por autenticación/permisos.
2. Abrir el método señalado en `app/Http/Controllers/Web/`.
3. En ese método, revisar el `return view(...)` indicado. Las plantillas están en `resources/views/`.
4. Para persistencia, seguir las relaciones desde el modelo del controlador en `app/Modulos/*/Models/` y luego revisar las migraciones de `database/migrations/`.
5. Las rutas de API están en `routes/api.php`; su acceso también se comprueba en `app/Http/Middleware/CheckApiModuleAccess.php`.

El código existente ya separa los controladores y las vistas por módulo funcional. Este índice hace explícita su relación con los CU del documento sin mover clases ni cambiar namespaces, lo que preserva las referencias existentes de Laravel.

## Matriz CU → código

| CU | Caso del documento | Punto de entrada para la defensa | Estado observado en el código |
|---|---|---|---|
| CU1 | Iniciar sesión | `login.post` → `AuthController@login` → `auth/login.blade.php` | Implementado; incluye verificación de cuenta/2FA según configuración. |
| CU2 | Cerrar sesión | `logout` → `AuthController@logout` | Implementado por POST y CSRF. |
| CU3 | Gestionar usuarios | `usuarios.*` → `UsuarioWebController` → `usuarios/index.blade.php` | Implementado. |
| CU4 | Gestionar roles y permisos | `roles.*` → `UsuarioWebController` → `usuarios/index.blade.php` | Implementado. |
| CU5 | Gestionar clientes | `clientes.*` → `ClienteWebController` → `clientes/index`, `clientes/show` | Implementado. |
| CU6 | Gestionar mascotas | `clientes.mascotas.*`, `mascotas.*` → `ClienteWebController` → `clientes/mascota` | Implementado. |
| CU7 | Consultar historial de servicios | `historial.index`, `historial.show` → `HistorialClinicoWebController` → `historial/*` | Disponible dentro de la vista de historial de la mascota; revisar correspondencia exacta con la ficha del documento. |
| CU8 | Gestionar historia clínica | `historial.*` → `HistorialClinicoWebController` → `historial/show.blade.php` | Implementado. |
| CU9 | Gestionar diagnósticos y tratamientos | `atenciones.*` → `AtencionWebController` → `atenciones/*` | Implementado dentro del flujo de atención veterinaria. |
| CU10 | Gestionar estudios y procedimientos | `historial.estudios.*` / rutas de atención → `HistorialClinicoWebController` y `AtencionWebController` → `historial/show` y `atenciones/*` | Implementado en los flujos clínicos. |
| CU11 | Gestionar cirugías y controles | `cirugias.*` → `CirugiaWebController` → `cirugia/*` | Implementado. |
| CU12 | Gestionar medicamentos e insumos | `inventario.*` → `InventarioWebController` → `inventario/*` | Implementado para inventario; la administración clínica de medicamento se relaciona con CU9/CU10. |
| CU13 | Gestionar citas | `citas.*` → `CitaWebController` → `citas/index.blade.php` | Implementado. |
| CU14 | Consultar disponibilidad | `citas.*` y `profesionales.*` → `CitaWebController`, `ProfesionalWebController` | Hay datos de horarios y disponibilidad en los módulos de agenda/profesionales; verificar el flujo concreto que se presenta en el documento. |
| CU15 | Registrar atención urgente | `atenciones.*` → `AtencionWebController` → `atenciones/*` | Implementado como origen/tipo de atención de urgencia. |
| CU16 | Gestionar cobros | `caja.cobro*` → `CajaWebController` → `caja/cobro.blade.php` | Implementado. |
| CU17 | Gestionar pagos | `caja.*` → `CajaWebController` → `caja/*` | Implementado como cobro y registro/anulación de pagos. |
| CU18 | Cerrar caja | `caja.cierre*` → `CajaWebController` → `caja/cierre.blade.php` | Implementado. |
| CU19 | Gestionar productos del Pet Shop | `petshop.*` → `PetShopWebController` → `petshop/*` | Implementado, incluye registro/edición y venta. |
| CU20 | Gestionar servicios | `servicios.*` → `ServicioWebController` → `servicios/*` | Implementado. |
| CU21 | Gestionar solicitudes de servicio | `domicilios.*` → `ServicioDomicilioWebController` → `domicilios/*` | Implementado para solicitudes a domicilio. |
| CU22 | Gestionar vehículos | No se encontró ruta, controlador, modelo ni vista de vehículos en la revisión del código | **Pendiente/no localizado.** No presentarlo como implementado hasta incorporar la función o corregir el alcance del CU en el documento. |
| CU23 | Gestionar proveedores | `compras.proveedores*` → `CompraWebController@proveedores/storeProveedor/updateProveedor` → `compras/proveedores.blade.php` | Controlador y vista existentes. Se añadieron las tres rutas web que faltaban para que la vista pueda funcionar. |
| CU24 | Gestionar compras | `compras.*` → `CompraWebController` → `compras/*` | Implementado. |
| CU25 | Gestionar paquetes de servicios | `paquetes.*` → `PaqueteWebController` → `paquetes/*` | Implementado. |
| CU26 | Gestionar recordatorios | `recordatorios.*` → `RecordatorioWebController` → `recordatorios/*` | Implementado. |
| CU27 | Gestionar profesionales | `profesionales.*` → `ProfesionalWebController` → `profesionales/*` | Implementado. |
| CU28 | Gestionar asignaciones de servicios a profesionales | `profesionales.update-servicios` → `ProfesionalWebController@updateServicios` → `profesionales/*` | Implementado. |
| CU29 | Gestionar horarios de profesionales | `profesionales.store-horario`, `profesionales.delete-horario` → `ProfesionalWebController` | Implementado. |
| CU30 | Gestionar disponibilidad de profesionales | `profesionales.*` y `citas.*` → `ProfesionalWebController`, `CitaWebController` | La disponibilidad se apoya en horarios y agenda; mostrar el flujo y sus restricciones al defenderlo. |
| CU31 | Registrar atención | `atenciones.store` y `atenciones.*` → `AtencionWebController` → `atenciones/*` | Implementado. |
| CU32 | Registrar servicios realizados | `atenciones.servicios.*` → `AtencionWebController@storeServicio/deleteServicio` → `atenciones/show` | Implementado. |
| CU33 | Registrar profesionales participantes | `atenciones.participantes.*` / `atenciones.profesionales.*` → `AtencionWebController@storeParticipante/deleteParticipante` | Implementado. |
| CU34 | Registrar observaciones | `atenciones.observaciones.store` → `AtencionWebController@storeObservacion` → `atenciones/show` | Implementado. |
| CU35 | Registrar atención estética | `atenciones.*` → `AtencionWebController` → `atenciones/*` | La atención estética está integrada en el flujo de atenciones; verificar ficha y campos exactos. |
| CU36 | Generar reporte de ventas | `petshop.venta.store` registra ventas; no se encontró un reporte dedicado de ventas en `ReporteWebController` | **Parcial/no localizado como reporte.** La venta operativa existe, pero no equivale a un reporte consolidado de ventas. |
| CU37 | Generar reporte de ingresos | `reportes.index`, `reportes.exportar` con tipo `ingresos` → `ReporteWebController` → `reportes/index.blade.php` | Implementado en panel y exportación CSV. |
| CU38 | Generar reporte de vacunaciones | `reportes.vacunaciones`, exportación tipo `vacunaciones` → `ReporteWebController@vacunaciones` → `reportes/vacunaciones.blade.php` | Implementado. |
| CU39 | Generar reporte de pacientes atendidos | `reportes.pacientes-atendidos`, exportación tipo `pacientes_atendidos` → `ReporteWebController@pacientesAtendidos` → `reportes/pacientes_atendidos.blade.php` | Implementado. |
| CU40 | Generar reporte de productos | `reportes.exportar` con tipo `inventario` → `ReporteWebController@exportar` | Exportación CSV de productos implementada; documentar que el tipo disponible se llama “inventario” en la URL/código. |

## Observaciones para sincronizar el documento

- La aplicación es un panel interno. El propietario/cliente no debe describirse como usuario que inicia sesión si no se amplía expresamente el portal; el módulo portal existente no sustituye autenticación ni debe confundirse con los actores del panel.
- CU22 no tiene una implementación localizable en el ZIP. Debe desarrollarse o declararse fuera del alcance en el documento.
- CU36 debe distinguir entre **registrar una venta** (Pet Shop) y **generar un reporte de ventas**. El segundo no se encontró como reporte dedicado.
- CU23 tenía métodos y vista, pero las rutas estaban ausentes; esa brecha se corrigió.
- Las rutas quedan agrupadas por módulo de dominio para mantener middleware, permisos y convenciones de nombres coherentes. La matriz anterior hace explícita la relación con los casos del documento para la defensa.

## Cierre automático de sesiones por inactividad

- `config/session.php`: la duración configurada es de 30 minutos y el almacenamiento de sesión es de base de datos.
- `EnforceSessionSecurity`: actualiza la última actividad del usuario en cada petición autenticada y cierra el registro de acceso cuando una petición llega después del límite.
- `CloseIdleSessions` (`sessions:close-idle`): cada minuto marca como `CERRADA` la sesión y elimina la fila expirada de la tabla `sessions` de PostgreSQL/RDS.
- `routes/console.php`: registra la tarea cada minuto con exclusión mutua compartida (`onOneServer`).
- `.ebextensions/04_scheduler.config`: instala la invocación de Laravel Scheduler en Elastic Beanstalk. El caché compartido en la base de datos coordina las instancias.
- `layouts/app.blade.php`: el navegador vuelve a la pantalla de inicio de sesión al cumplirse el mismo período sin actividad local.
- `database/migrations/2026_10_17_000002_add_idle_tracking_to_registro_accesos.php`: añade el identificador de sesión y la marca de última actividad al historial de accesos.

El trabajo del scheduler requiere que el despliegue de Elastic Beanstalk aplique las migraciones y mantenga el archivo cron activo. No se ejecutó ni se cambió el entorno productivo desde esta revisión.
