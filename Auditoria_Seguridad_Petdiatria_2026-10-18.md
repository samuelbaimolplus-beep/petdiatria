# Auditoría de seguridad de Petdiatria

**Aplicación:** [https://petdiatria.lat](https://petdiatria.lat)  
**Fecha del informe:** 18 de octubre de 2026  
**Finalidad:** documentar vulnerabilidades y debilidades para corregirlas posteriormente.  
**Resultado:** riesgo global **alto**, con dos vías de impacto potencial crítico identificadas en el código.  
**Alcance de esta entrega:** análisis y recomendaciones. No se modificó el código de la aplicación ni se desplegaron correcciones.

> Este informe distingue defectos confirmados en el código, comprobaciones realizadas contra la web publicada y pruebas todavía pendientes. No constituye una garantía de haber encontrado todas las vulnerabilidades. Tampoco afirma que la aplicación haya sido atacada o que se hayan robado datos.

## 1. Resumen ejecutivo

Se documentan **24 hallazgos de seguridad**: **2 críticos, 10 altos, 11 medios y 1 bajo**. Son unidades de corrección, no 24 ataques ejecutados ni 24 problemas completamente independientes: algunos se combinan o comparten una causa.

Los problemas prioritarios son:

1. **Escalada de privilegios:** un usuario con acceso a Profesionales, como Recepción, puede llegar a crear una cuenta con un rol superior enviando directamente una petición que la interfaz no ofrece.
2. **Recuperación de cuentas manipulable:** el correo utilizado para recuperar contraseñas está en la misma entidad `Persona` que pueden editar módulos operativos. Cambiar ese correo puede redirigir la recuperación de otra cuenta. El acceso completo posterior depende, entre otras condiciones, de si la cuenta tiene 2FA activo.
3. **Inyección de JavaScript:** hay datos introducidos en expresiones de Alpine mediante escape HTML, insuficiente para ese contexto. Se reprodujo localmente la ejecución de un marcador inocuo en tres puntos de las plantillas.
4. **Permisos distintos entre web y API:** algunas restricciones clínicas y de inventario de los controladores web no se aplican a sus equivalentes API. La API exige sesión; el defecto afecta a usuarios autenticados con privilegios insuficientes.
5. **Sesiones y despliegue:** se confirmó en producción una cookie de sesión sin `Secure`, redirecciones de HTTPS a HTTP y respuestas de error con traza interna. El código tampoco revoca de forma integral las sesiones ante cambios de contraseña o desactivación de cuentas.

Hay controles positivos: autenticación en la API, comprobación CSRF, contraseñas normalmente cifradas mediante hash, OTP de recuperación con hash y caducidad, cierre por inactividad implementado, regeneración de sesión y restricciones de tipo/tamaño para archivos. Deben conservarse al corregir los problemas.

## 2. Alcance, versión y método

### 2.1 Material revisado

| Elemento | Identificación |
|---|---|
| Archivo de código | `deploy_corregido.zip` |
| SHA-256 del ZIP | `e0aae1699b14a66aa537fe4851a77cd4277251ff9b9e88c2e1185080095aa8aa` |
| Copia de trabajo | `/workspace/scratch/ac17fdde4d55/app_review` |
| Framework del archivo de dependencias | Laravel `v12.69.2` |
| Controladores revisados en el inventario | 27 web y 62 API |
| Modelos / vistas Blade / migraciones | 70 / 94 / 30 |
| Dependencias PHP declaradas en el lock | 82 de ejecución y 44 de desarrollo |
| Dependencias contadas por npm audit | 182 |
| Infraestructura indicada por el propietario | AWS Elastic Beanstalk y PostgreSQL RDS |
| Capa visible en respuestas HTTP | Cloudflare |

La copia analizada se contrastó con los archivos del ZIP. **No se obtuvo una huella del código desplegado en AWS**: los hallazgos estáticos corresponden a este ZIP y no demuestran, por sí solos, que cada archivo sea idéntico al que está ejecutándose en producción.

Las ubicaciones posteriores son rutas desde la raíz del proyecto. Los números de línea corresponden a esta versión y cambiarán cuando se edite. Se incluyen también nombres de métodos para facilitar su localización.

### 2.2 Trabajo realizado

- Revisión de rutas, middleware, autenticación, roles, validadores, controladores, modelos, vistas, almacenamiento, configuración y migraciones.
- Seguimiento del recorrido de datos desde entradas HTTP hasta operaciones sensibles y expresiones JavaScript.
- Comprobaciones HTTP públicas, individuales y de bajo volumen, sin sesión autenticada.
- Inspección de las pantallas públicas de acceso, recuperación y activación en el navegador. Al retomar la revisión, la pestaña seguía mostrando el inicio de sesión.
- Prueba local aislada de las expresiones vulnerables a XSS, usando únicamente un marcador en memoria.
- Consulta de avisos de dependencias npm y Packagist, y de documentación oficial para las recomendaciones.

**Primera ventana HTTP:** 18/10/2026, aproximadamente 03:46–03:52 UTC, equivalente a 17/10/2026, 23:46–23:52 en Bolivia.  
**Recomprobación HTTP:** 18/10/2026, 16:41:41–16:41:55 UTC, equivalente a 12:41:41–12:41:55 en Bolivia.

No se crearon usuarios privilegiados, no se cambiaron correos o contraseñas reales, no se descargaron expedientes clínicos y no se realizaron fuerza bruta, pruebas de carga ni modificaciones financieras. Las reproducciones que requieren alterar datos se especifican para un **entorno de pruebas con datos ficticios**.

### 2.3 Límites de la revisión

No hubo una sesión autenticada disponible para recorrer y probar los módulos internos con varios roles. Tampoco hubo acceso a la consola AWS, parámetros efectivos de RDS, variables de producción, registros del servidor ni esquema real de la base de datos. No estaban disponibles PHP ni Composer para ejecutar Laravel o su suite de pruebas en este entorno.

Por ello, quedan pendientes la reproducción integral de los hallazgos estáticos, las pruebas de concurrencia, la configuración privada de AWS y la comprobación funcional de operaciones como guardar Configuración. Este informe no atribuye ese error histórico a una causa no observada.

### 2.4 Cómo interpretar las evidencias

| Código | Significado |
|---|---|
| **C** | Defecto localizado mediante revisión del código y de su recorrido de autorización/datos. No explotado en producción. |
| **L** | Se añade una reproducción local aislada. No equivale a una prueba completa en Laravel y navegador. |
| **P** | Comportamiento observado mediante peticiones a la web publicada. |

La severidad es cualitativa, basada en impacto y condiciones necesarias; no se presenta una puntuación CVSS calculada. La prioridad de corrección también considera facilidad de exposición y dependencias entre cambios.

## 3. Índice de hallazgos

| ID | Severidad | Evidencia | Hallazgo | Apartados afectados |
|---|---|---|---|---|
| SEC-01 | Crítica | C | Asignación de roles superiores desde Profesionales | Profesionales, Usuarios |
| SEC-02 | Crítica, si permite completar acceso sin 2FA | C | Correo de recuperación editable desde datos operativos | Personas, Clientes, Profesionales, Perfil, recuperación |
| SEC-03 | Alta | C + L | XSS reflejado en la creación de recordatorios | Recordatorios |
| SEC-04 | Alta | C + L | XSS almacenado en acciones de usuarios y visor clínico | Usuarios, Historial clínico |
| SEC-05 | Alta | C | La API y algunas vistas eluden restricciones clínicas y de inventario | Atenciones, API, Inventario |
| SEC-06 | Alta | C | Permisos por módulo sin separar acciones; revocación incompleta | Roles y permisos, todos los módulos |
| SEC-07 | Alta | C | Roles inactivos todavía válidos y rol ADMIN por defecto | Autorización, documentos y portal |
| SEC-08 | Alta | C | Ruta antigua permite comprobar códigos de activación sin límite propio | Activación de cuentas |
| SEC-09 | Alta | C | Sesiones no revocadas integralmente ante cambios de seguridad | Sesiones, Perfil, Usuarios, 2FA |
| SEC-10 | Alta | P + C | Cookie sin Secure y redirecciones de HTTPS a HTTP | Despliegue, inicio de sesión |
| SEC-11 | Alta | C | Estudios clínicos almacenados en disco público | Historial, archivos adjuntos |
| SEC-12 | Alta | C | API financiera y de inventario permite eludir operaciones de negocio | Caja, ventas, inventario |
| SEC-13 | Media | C | Estados finales y límites de descuento no impuestos consistentemente | Atenciones, Caja, Pet Shop |
| SEC-14 | Media | C | Anulaciones y cierres vulnerables a condiciones de carrera | Caja |
| SEC-15 | Media | C | Secretos 2FA y códigos de recuperación almacenados en claro | Perfil, autenticación, base de datos |
| SEC-16 | Media | C | Reutilización de TOTP y ciclo de vida de 2FA incompleto | Inicio de sesión, Perfil |
| SEC-17 | Media | C | Enumeración de cuentas y exposición de correo en recuperación | Activación, recuperación |
| SEC-18 | Media | C | Recuperación ambigua cuando varias cuentas comparten correo | Personas, Usuarios, recuperación |
| SEC-19 | Media | C | Contraseñas con reglas distintas y API que recibe password_hash | Usuarios, Profesionales, activación |
| SEC-20 | Media | C | Limitación de intentos incompleta y comprobaciones costosas antes del límite | Autenticación, Perfil |
| SEC-21 | Media | C | Buscador y notificaciones devuelven datos sin filtrar por módulo | Búsqueda, notificaciones |
| SEC-22 | Media | P + C | Errores públicos con traza y detalles internos | Despliegue, Inventario |
| SEC-23 | Media | C | Cobertura incompleta de la bitácora de seguridad | API y operaciones de cuenta |
| SEC-24 | Baja | P + C | CSP permisiva reduce la defensa frente a inyección | Cabeceras y frontend |

## 4. Hallazgos detallados

### SEC-01 — Asignación de roles superiores desde Profesionales

**Severidad: crítica. Evidencia: C. Prioridad: P0.**

**Dónde:** `app/Models/Usuario.php:203–223`; `app/Http/Controllers/Web/ProfesionalWebController.php:106–141,197–210,314–359`; grupo de Profesionales en `routes/web.php`.

La matriz concede acceso a `profesionales` a `RECEPCION`, `ADMIN` y `ADMINISTRADOR`. En `store()` y `storeUsuario()` se valida que `id_rol` exista, pero no que el usuario actual tenga derecho a asignarlo. Después se ejecuta `roles()->sync()` con el identificador recibido. La comprobación de `storeUsuario()` permite continuar si se tiene acceso a Profesionales **o** a Usuarios.

La variable `isReadOnly` utilizada para Recepción limita la presentación, pero no bloquea estas peticiones en el servidor. Por tanto, ocultar el botón no protege la operación.

**Impacto y condiciones:** una cuenta operativa con acceso a Profesionales puede solicitar la creación de una cuenta con un rol superior, incluido un `SUPER_ADMIN` existente. Si el atacante aporta un correo que controla y completa la activación normal, puede obtener una cuenta privilegiada. No necesita adivinar contraseñas de otros usuarios. No se creó ninguna cuenta para demostrarlo en producción.

**Reproducción en pruebas:** utilizar una cuenta Recepción y un profesional ficticio sin usuario; enviar la operación de creación de usuario con el identificador real del rol de prueba SUPER_ADMIN. Comprobar la autorización antes de enviar correo. No asumir que el ID del rol en las semillas sea el mismo de producción.

**Corrección:** políticas independientes para registrar profesionales, crear cuentas y asignar roles; jerarquía de roles validada en el backend; lista permitida de roles derivada del actor autenticado; autorización común para las dos vías de creación y sus equivalentes API.

**Criterio de cierre:** Recepción no puede crear usuarios ni asignar roles fuera de su atribución; un administrador ordinario no puede crear un superadministrador; las peticiones rechazadas no crean Persona, Profesional, Usuario ni relaciones parciales. La acción legítima del rol autorizado sigue funcionando.

### SEC-02 — El correo operativo también controla la recuperación de cuentas

**Severidad: crítica para cuentas sin 2FA; impacto condicionado para las demás. Evidencia: C. Prioridad: P0.**

**Dónde:** `app/Http/Middleware/CheckApiModuleAccess.php:17–19`; `app/Http/Controllers/Api/PersonaController.php:18–34,60–74`; `app/Http/Controllers/Web/ClienteWebController.php`, métodos `store()` y `update()`; `ProfesionalWebController.php:150–173,189–190` y `update()`; `PasswordResetController.php:54–60,74–97,205–217`; `PerfilWebController.php:59–85`.

El recurso API `personas` pertenece a `clientes`, accesible por varios roles operativos. Su listado no se limita a propietarios de mascotas y su actualización no protege las personas vinculadas a cuentas del personal. Permite cambiar `email` de la Persona seleccionada. La recuperación de contraseña usa precisamente ese correo para enviar el OTP y localizar el usuario cuya contraseña se sustituye.

Hay vías web relacionadas: Clientes reutiliza personas existentes por documento; Profesionales puede actualizar el correo de una persona vinculada a un usuario. Además, Perfil cambia el correo de seguridad de la propia cuenta sin contraseña actual ni confirmación del nuevo correo.

**Impacto:** un usuario de menor privilegio puede intentar sustituir el destino de recuperación de otra cuenta. Si consigue recibir el código y la cuenta no exige 2FA, la cadena puede terminar en toma de cuenta. Con 2FA activo no se ha demostrado que se supere el segundo factor; aun así se puede alterar la contraseña y el canal de recuperación. Una sesión robada también podría consolidar su control cambiando el correo desde Perfil.

**Reproducción en pruebas:** preparar un empleado ficticio y una cuenta operativa. Intentar modificar el correo de ese empleado por API y por coincidencia de documento en Clientes; después comprobar a qué buzón de pruebas se dirige la recuperación. Probar también un cambio de correo propio sin reautenticación. No usar cuentas reales.

**Corrección:** separar el correo de autenticación del contacto comercial, o proteger explícitamente los campos de seguridad de Persona; políticas por objeto y campo; cambio propio con reautenticación y verificación del nuevo correo; aviso al correo anterior; no conservar como verificada una dirección nueva sin validarla.

**Criterio de cierre:** ningún rol operativo modifica el correo de acceso de otros empleados por ninguna ruta; una actualización normal del teléfono de un cliente sigue siendo posible; los cambios propios requieren el proceso de seguridad y no redirigen OTP antes de completarlo.

### SEC-03 — XSS reflejado en Recordatorios

**Severidad: alta. Evidencia: C + L. Prioridad: P0.**

**Dónde:** `app/Http/Controllers/Web/RecordatorioWebController.php:107–124`; `resources/views/recordatorios/create.blade.php:6–31`, especialmente línea 13.

`create()` copia `id_paciente` desde la petición sin validarlo como entero. La plantilla lo inserta como una cadena JavaScript dentro de `x-data`:

```blade
idPaciente: '{{ $pacientePreseleccionado ?? $pacientes->first()?->id_paciente ?? "" }}',
```

Blade escapa HTML, pero el navegador decodifica entidades al interpretar el atributo. Alpine evalúa su contenido como JavaScript. Una comilla procedente del dato puede volver a actuar como delimitador de la expresión.

**Prueba realizada:** en una evaluación local aislada se reprodujo el escape/decodificación de la expresión con el valor inocuo `'+(auditMarker=1)+'`. El resultado fue `marker=1`, demostrando el cruce del límite entre datos y código. No hubo lectura de cookies, red ni datos de usuarios. Esta prueba no fue una ejecución completa del servidor Laravel y la página real.

**Impacto y condiciones:** un enlace manipulado a `/recordatorios/crear` puede ejecutar código cuando lo abre un usuario autenticado con acceso al módulo. El código tendría los permisos de esa sesión dentro de la aplicación; una cookie HttpOnly no impide realizar acciones desde la página comprometida.

**Corrección:** validar `id_paciente` como entero y comprobar existencia y autorización; serializar los datos JavaScript con `@js`/`Js::from` según el contexto, sin envolver el resultado en comillas manuales; evitar construir expresiones concatenando entradas.

**Criterio de cierre:** los identificadores inválidos son rechazados; comillas, barras y caracteres HTML se tratan como datos; el marcador permanece sin ejecutar; la preselección de un paciente válido sigue funcionando.

### SEC-04 — XSS almacenado en Usuarios e Historial clínico

**Severidad: alta. Evidencia: C + L. Prioridad: P0.**

**Dónde:** `resources/views/usuarios/index.blade.php:406–415,424–433`; `resources/views/historial/show.blade.php:349`; validadores de nombres en `Api/PersonaController.php` y de `tipo_estudio` en `HistorialClinicoWebController.php` / `Api/EstudioLaboratorioController.php`.

Los nombres de usuario/persona se incorporan a una cadena JavaScript dentro de un evento `@click` que abre la confirmación de desactivación o reactivación. El tipo de estudio se incorpora del mismo modo al evento `openLightbox(...)`. Son campos almacenados cuya validación permite comillas.

**Prueba realizada:** se reprodujo localmente la ejecución del mismo marcador inocuo en ambos contextos. No se introdujeron valores de prueba en registros reales. La prueba cubre la composición de la expresión, no una explotación en el navegador de un administrador.

**Impacto y condiciones:** alguien que pueda modificar el dato almacenado puede afectar a quien lo consulte y pulse el control correspondiente. En Usuarios, el código se evaluaría al abrir la confirmación, antes de confirmar la desactivación. La posibilidad de modificar nombres de empleados mediante Personas, descrita en SEC-02, aumenta la exposición de esa vista privilegiada. En Historial se requiere abrir el adjunto o visor afectado.

**Corrección:** serialización segura para cada dato de los manejadores Alpine, o atributos de datos que no se interpreten como código; revisión del mismo patrón en componentes reutilizables. No basta sustituir `<` o confiar exclusivamente en el escape HTML.

**Criterio de cierre:** nombres y tipos de estudio con comillas, saltos y caracteres especiales se muestran literalmente y no ejecutan expresiones; abrir los modales y el visor funciona con datos legítimos. No se contabilizan como hallazgos adicionales los componentes donde no se demostró una entrada controlable.

### SEC-05 — Restricciones de la web que no se aplican en la API

**Severidad: alta. Evidencia: C. Prioridad: P1.**

**Dónde:** `routes/api.php:69–133`; `app/Http/Middleware/CheckApiModuleAccess.php:27–41,48–52`; `app/Models/Usuario.php:209–215`; `Api/DiagnosticoController.php`, operaciones de escritura; `Web/AtencionWebController.php:431–479,525–530`; `Web/InventarioWebController.php:27–38`; `resources/views/atenciones/show.blade.php:157–225`.

La API exige `web`, `auth`, `api.module` y limitación de frecuencia. Sin embargo, agrupa diagnósticos, recetas, fichas médicas y otros recursos bajo `atenciones`, módulo accesible por Recepción y SPA. Sus CRUD no repiten la restricción que en la web reserva la escritura clínica a Veterinario y SUPER_ADMIN.

También hay una diferencia en Inventario: la web distingue quién puede editar, mientras que los CRUD API de productos y movimientos se conforman con el acceso al módulo, que incluye Veterinario.

En lectura, `AtencionWebController::show()` y la vista asociada muestran detalles clínicos con permiso de Atenciones. La condición clínica limita ciertos botones, pero no todo el contenido, aunque la matriz reserva `historial_clinico` a los roles médicos y SUPER_ADMIN.

**Impacto:** modificación o consulta de información fuera de las atribuciones previstas. No significa que un visitante anónimo pueda usar la API: los recursos públicos comprobados devolvieron 401.

**Reproducción en pruebas:** con Recepción intentar crear o editar un diagnóstico ficticio vía API y comparar con la ruta web; con Veterinario intentar editar un producto vía API; revisar los campos de la atención entregados a SPA/Recepción.

**Corrección:** políticas compartidas por acción y registro, aplicadas a web y API; separar datos administrativos de datos clínicos; autorizar también los campos que se devuelven. Revisar los recursos listados, no solo el diagnóstico de ejemplo.

**Criterio de cierre:** misma decisión de autorización en ambas superficies; 403 sin cambios para escritura clínica no autorizada; respuestas de lectura contienen únicamente campos permitidos; se mantienen las funciones administrativas legítimas.

### SEC-06 — Permisos que conceden el módulo completo y no se revocan realmente

**Severidad: alta. Evidencia: C. Prioridad: P1.**

**Dónde:** `app/Models/Usuario.php:226–250`; `app/Http/Middleware/CheckModuleAccess.php:21–61`; `CheckApiModuleAccess.php:80–90`.

`canAccessModule()` considera suficiente una coincidencia de módulo, de fragmento de código o de nombre como `VER_...` para permitir el módulo. No distingue consultar, crear, editar, eliminar o asignar roles. Las rutas de escritura que solo usan esta comprobación reciben el mismo permiso que las de lectura.

Además, si no encuentra un permiso dinámico, recurre a la matriz fija de roles. Retirar todos los permisos de un rol desde la administración no elimina necesariamente los accesos concedidos por esa matriz. La función `hasPermission()` existe, pero no se encontró su uso en los controladores/rutas/vistas revisados.

**Impacto:** un permiso presentado como consulta puede permitir modificaciones; la interfaz de administración puede comunicar una revocación que el backend no hace efectiva. Las coincidencias parciales de texto añaden ambigüedad.

**Reproducción en pruebas:** asignar a un rol ficticio solo permiso de lectura de Clientes y enviar una edición; después retirar permisos de un rol de la matriz y volver a acceder. No modificar permisos de usuarios reales durante la prueba.

**Corrección:** permisos exactos y separados por acción, por ejemplo `clientes.ver` y `clientes.editar`; una única fuente de decisión; utilizar semillas como valores iniciales, no como autorización de respaldo permanente. Reservar privilegios de seguridad mediante políticas explícitas.

**Criterio de cierre:** un permiso de lectura nunca permite escribir; retirar un permiso surte efecto según la política definida; códigos parecidos de otros módulos no conceden acceso.

### SEC-07 — Roles inactivos y asignación implícita de ADMIN

**Severidad: alta. Evidencia: C. Prioridad: P1.**

**Dónde:** `app/Models/Usuario.php:122–164,171–200,226–250`; `app/Http/Controllers/Web/UsuarioWebController.php`, método `toggleRolEstado()`; controles con `hasRole()` en `DocumentoPdfController.php` y `PortalWebController.php`.

La lista de roles usada para el SUPER_ADMIN y la matriz fija no excluye `roles.estado = INACTIVO`. El filtro de estado solo aparece en la consulta de permisos dinámicos. En consecuencia, desactivar un rol no elimina necesariamente sus facultades.

Por otra parte, `getRolPrincipalAttribute()` devuelve literalmente `ADMIN` cuando el usuario no tiene roles. Las comprobaciones `hasRole('ADMIN')` pueden tratar como administrador a una cuenta sin asignación. Esto afecta a rutas que usan ese método, como las comprobaciones de personal en documentos o portal.

**Límite del hallazgo:** una cuenta sin roles no obtiene automáticamente todos los módulos, porque `canAccessModule()` usa una lista de roles diferente. El defecto es la concesión incorrecta en los lugares que dependen del rol principal por defecto.

**Reproducción en pruebas:** comprobar que un rol Veterinario inactivo conserva actualmente decisiones positivas; crear una cuenta ficticia sin roles y evaluar los endpoints que aceptan ADMIN mediante `hasRole()`.

**Corrección:** filtrar roles activos en un punto común; ausencia de rol debe negar acceso; evitar que las funciones de autorización difieran en su interpretación. Proteger administrativamente la desactivación o eliminación del último SUPER_ADMIN legítimo.

**Criterio de cierre:** rol inactivo no concede privilegios por ninguna rama; usuario sin rol no es administrador; una cuenta con varios roles activos obtiene únicamente la unión de permisos expresamente concedidos.

### SEC-08 — Comprobación pública de códigos de activación por una ruta antigua

**Severidad: alta. Evidencia: C. Prioridad: P0.**

**Dónde:** ruta `GET /verificar-email/{token}` en `routes/web.php`; `app/Http/Controllers/Web/AuthController.php:397–415`; generación de códigos en `UsuarioWebController.php` y `ProfesionalWebController.php:144,347`.

La ruta GET busca directamente un usuario por `email_verification_token`. Si encuentra el código, redirige a Activación y coloca el nombre de usuario en la sesión; si no, responde de otra manera. No tiene el `throttle` que sí protege el POST de activación.

Los tokens actuales son códigos numéricos de seis dígitos con vigencia de 24 horas. Esta ruta permite consultar si un código corresponde a alguna cuenta pendiente, sin conocer previamente el nombre de usuario. También revela el usuario asociado a códigos caducados que aún estén almacenados.

**Precisión importante:** el GET ya no verifica automáticamente el correo. El fallo es que actúa como comprobador de validez y proporciona información útil para completar después el formulario normal. No se realizó búsqueda de códigos contra producción. Pueden existir límites externos en Cloudflare que no se inspeccionaron; el código no los garantiza.

**Reproducción en pruebas:** con una cuenta ficticia pendiente, comparar una única petición con su código conocido y otra con un valor inválido; observar las diferencias sin recorrer el espacio de códigos.

**Corrección:** retirar la ruta si ya no se utiliza, o convertirla en un flujo independiente con un token largo, aleatorio y de un solo uso; no reutilizar un OTP corto como token de búsqueda global. Vincular OTP a cuenta/desafío, reducir su vigencia según la política y limitar intentos por desafío, cuenta e IP.

**Criterio de cierre:** la ruta no permite determinar validez ni identidad de códigos cortos; los OTP requieren contexto y caducan/se consumen correctamente; los límites no dependen únicamente de un formulario.

### SEC-09 — Sesiones no revocadas ante cambios de seguridad

**Severidad: alta. Evidencia: C. Prioridad: P1.**

**Dónde:** `PasswordResetController.php:215–221`; `PerfilWebController.php:112–117`; `UsuarioWebController.php`, método `toggleEstado()`; `app/Http/Middleware/EnforceSessionSecurity.php:15–44`; `CheckModuleAccess.php:30–33`; `AuthController.php:230–261`; grupos autenticados en `routes/web.php`.

Restablecer la contraseña actualiza su hash y borra el OTP, pero no revoca las demás sesiones. Cambiarla desde Perfil solo regenera la sesión actual. No se encontró el middleware `auth.session` ni otra comprobación global equivalente de versión de credenciales.

Desactivar un usuario cambia su estado. El middleware de módulo sí rechaza usuarios inactivos, pero hay rutas autenticadas sin ese middleware: Perfil, buscador, notificaciones, portal e historial, entre otras. Sus comprobaciones particulares no sustituyen una validación global del estado. Algunas acciones del historial se basan en rol y pueden conservar acceso con una sesión previa.

El final del desafío 2FA vuelve a cargar el usuario, pero no comprueba de nuevo estado y verificación de correo antes de `Auth::login()`.

**Impacto:** una sesión obtenida antes de un restablecimiento o desactivación puede conservar capacidad de actuar. El cierre por inactividad existente no resuelve este caso: un atacante activo puede mantener actividad.

**Reproducción en pruebas:** abrir dos sesiones de una cuenta ficticia; cambiar/restablecer la contraseña en una y probar la otra; repetir con desactivación y con una cuenta desactivada mientras espera completar 2FA.

**Corrección:** revocación central de sesiones y tokens persistentes; versión de seguridad o comprobación de credenciales que invalide sesiones anteriores; estado y verificación comprobados en todo acceso autenticado y al finalizar 2FA. Adaptar la revocación al almacén real compartido de sesiones en AWS.

**Criterio de cierre:** la segunda sesión pierde acceso a todas las rutas tras la revocación; los desafíos pendientes tampoco permiten entrar; se conserva el cierre automático por inactividad.

### SEC-10 — Cookie sin Secure y redirecciones a HTTP

**Severidad: alta. Evidencia: P + C. Prioridad: P0.**

**Dónde:** respuesta pública de `/login`, redirecciones de `/dashboard`, `/configuracion` y `/login/2fa`; `config/session.php:172`; `bootstrap/app.php:19`.

En HTTPS, la cookie `la-petdiatra-session` se entregó con `HttpOnly` y `SameSite=Lax`, pero **sin `Secure`**. Tampoco se observó `Strict-Transport-Security`. Una petición sin autenticar a `https://petdiatria.lat/dashboard` devolvió:

```http
HTTP/1.1 302 Found
Location: http://petdiatria.lat/login
```

Estos comportamientos se repitieron el 18/10/2026 a las 16:41 UTC. La URL HTTP de login redirige a HTTPS, pero esa redirección ocurre después del contacto HTTP: no sustituye la protección de la cookie.

**Impacto y condiciones:** en un cliente que llegue a emitir HTTP y sin una protección previa de transporte, la cookie podría enviarse por un canal sin cifrar y ser interceptada por un adversario de red. No se interceptó ninguna sesión ni se comprobó una cookie autenticada. Lo observado evidencia la configuración de la cookie de sesión anónima y el downgrade de las redirecciones.

**Causa probable, no demostrada en AWS:** el código solo confía en proxies de loopback y `SESSION_SECURE_COOKIE` depende del entorno. Puede existir una interpretación incorrecta del esquema HTTPS a través de Cloudflare/ALB; es necesario comprobar la cadena real.

**Corrección:** configurar proxies y cabeceras confiables según el despliegue real; `APP_URL` con HTTPS; `SESSION_SECURE_COOKIE=true`; redirecciones siempre HTTPS; HSTS tras verificar el funcionamiento HTTPS del dominio. No confiar indiscriminadamente en cualquier proxy ni activar `includeSubDomains` sin revisar los subdominios.

**Criterio de cierre:** cookie de sesión anónima y autenticada con `Secure`; ninguna redirección HTTPS apunta a HTTP; HSTS efectivo; acceso y recuperación funcionan detrás de las capas reales de AWS/Cloudflare.

### SEC-11 — Estudios clínicos en almacenamiento público

**Severidad: alta. Evidencia: C. Prioridad: P1. Exposición efectiva pendiente de comprobar.**

**Dónde:** `app/Http/Controllers/Web/HistorialClinicoWebController.php:323–329,373–386`; `app/Models/EstudioLaboratorio.php:37–43`; disco `public` y enlace de almacenamiento en `config/filesystems.php`; configuración de despliegue que ejecuta `storage:link`.

Los estudios se guardan con `store(..., 'public')` y su URL se obtiene del mismo disco público. Esa arquitectura permite que el servidor web sirva el archivo directamente, sin pasar por la autorización del historial.

**Impacto y condiciones:** si el enlace público está operativo en producción, cualquier persona que conozca la URL podría recuperar el adjunto fuera de la aplicación. Un nombre aleatorio dificulta adivinarlo, pero no controla a quién se puede entregar, reenviar o revocar. No se descargó un estudio real ni se verificó una URL clínica concreta.

La validación de PDF/imágenes y límite de 10 MB es positiva; no corrige la confidencialidad del almacenamiento. Fotografías públicas o logotipos tienen requisitos diferentes y no deben mezclarse con documentos clínicos privados.

**Reproducción en pruebas:** subir un documento ficticio, copiar su URL y solicitarlo sin sesión. Comprobar también qué sucede después de revocar el permiso del usuario que lo abrió.

**Corrección:** disco privado o bucket S3 privado; descarga mediante controlador autorizado por paciente/registro, o URL firmada de corta duración emitida tras autorizar. Migrar los adjuntos existentes y retirar las copias públicas antiguas, manteniendo referencias y respaldo.

**Criterio de cierre:** solicitud directa sin permiso denegada; enlace temporal caduca; revocación coherente; archivos previos siguen disponibles para usuarios autorizados sin quedar expuestos públicamente.

### SEC-12 — CRUD API que elude operaciones financieras y de inventario

**Severidad: alta. Evidencia: C. Prioridad: P1.**

**Dónde:** `app/Http/Controllers/Api/PagoController.php:39–77`; `DetalleVentaController.php:39–67`; `MovimientoInventarioController.php:39–77`; recursos de Caja e Inventario en `routes/api.php` y `CheckApiModuleAccess.php`.

La API permite actualizar directamente `estado` e `id_cierre` de un pago y eliminarlo, en vez de ejecutar la operación controlada de anulación/devolución. Los detalles de venta aceptan cantidades, precios y descuentos enviados por el cliente, con validaciones numéricas sin los límites del flujo de venta. Los movimientos de inventario aceptan un `id_usuario` aportado por quien hace la petición, sin derivarlo siempre del actor autenticado.

**Impacto:** un usuario con acceso al módulo puede intentar alterar asientos, atribuir movimientos a otro operador o saltarse cálculos y estados del flujo web. Las claves foráneas pueden impedir ciertos borrados, pero no sustituyen la autorización ni garantizan las reglas de todas las actualizaciones. No se ejecutaron cambios financieros reales ni se verificaron los triggers efectivos de RDS.

**Reproducción en pruebas:** con datos ficticios, intentar modificar un pago cerrado mediante su CRUD; enviar precio/descuento fuera de política en un detalle de venta; enviar el identificador de otro operador en un movimiento de inventario. Verificar tanto respuesta como estado final de tablas relacionadas.

**Corrección:** si los CRUD no se usan, retirar sus operaciones de escritura; si se necesitan, hacer que web y API invoquen los mismos servicios de negocio con políticas, transacciones y validaciones. El operador se obtiene de la sesión. Usar comandos explícitos para cobrar, anular, devolver y cerrar, en lugar de actualizar arbitrariamente sus campos internos.

**Criterio de cierre:** los mismos invariantes se mantienen por web y API; no se modifican cierres ni identidades del operador desde entradas del cliente; la contabilidad y el stock permanecen consistentes y trazables.

### SEC-13 — Operaciones sobre estados finales y descuentos sin límites de autorización

**Severidad: media. Evidencia: C. Prioridad: P1.**

**Dónde:** `app/Http/Controllers/Web/AtencionWebController.php:670–746,879–932`; `CajaWebController.php:452–493`; operación de venta en `PetShopWebController.php`.

Agregar o quitar servicios de una atención no comprueba que siga `EN_CURSO`; también recalcula el total de la atención. Finalizar y cancelar tampoco validan todas las transiciones desde el estado anterior. En Caja, anular un pago comprueba si ya está anulado, pero no rechaza por sí mismo los pagos que ya pertenecen a un cierre.

Los descuentos se validan como no negativos, sin un límite asociado al rol ni autorización especial para convertir el total en cero. Un descuento del 100 % puede ser legítimo si así lo establece la clínica; el defecto a resolver es que esa política y sus límites no están expresados consistentemente en el servidor.

**Impacto:** discrepancias entre prestación, cobro y cierre; modificación posterior de registros que la interfaz presenta como terminados; descuentos fuera de las atribuciones previstas. Ocultar botones cuando una atención termina no impide la petición directa.

**Reproducción en pruebas:** intentar agregar y borrar servicios de una atención finalizada/cancelada; cancelar una atención ya cobrada; anular un pago cerrado; aplicar un descuento superior al permitido para el rol ficticio.

**Corrección:** definir transiciones de estado y verificarlas en el servidor; cerrar la edición ordinaria de registros contabilizados; usar ajustes/devoluciones trazables cuando se necesite corregirlos; establecer límites de descuento, motivo y autorización para excepciones.

**Criterio de cierre:** se rechazan transiciones inválidas sin cambios parciales; un cierre histórico no se altera silenciosamente; las excepciones autorizadas generan operaciones compensatorias y auditoría.

### SEC-14 — Condiciones de carrera en anulaciones y cierres

**Severidad: media. Evidencia: C. Prioridad: P1. Reproducción concurrente pendiente.**

**Dónde:** `app/Http/Controllers/Web/CajaWebController.php:395–436,464–485`.

La comprobación de que un pago no está `ANULADO` ocurre antes de la transacción y no bloquea el registro. Dos peticiones simultáneas podrían superar esa comprobación y crear dos devoluciones completas. La transacción por sí sola no hace que la lectura previa sea exclusiva.

En el cierre, se consultan pagos, se calculan sumas y después se actualizan todos los registros que continúan sin `id_cierre`. No se bloquea ni se fija un conjunto único de identificadores. Un pago nuevo o un segundo cierre concurrente puede producir diferencias entre lo sumado y lo asignado.

**Impacto y límite:** duplicación de devoluciones registradas o cierres inconsistentes; no se demostró salida real de dinero ni se ejecutó concurrencia sobre RDS. La reproducción debe considerar el aislamiento y restricciones efectivos de PostgreSQL. Las migraciones revisadas no proporcionan por sí solas una garantía que cierre estas carreras.

**Reproducción en pruebas:** dos solicitudes sincronizadas de anulación sobre un único pago ficticio; dos cierres simultáneos y un pago concurrente. Verificar número de devoluciones, importes y pertenencia a cierres.

**Corrección:** obtener y verificar el pago dentro de la transacción con bloqueo apropiado; idempotencia persistente para la operación; serializar el cierre o bloquear un registro de caja; calcular y actualizar exactamente el mismo conjunto. Las restricciones únicas deben corresponder al negocio: si hay devoluciones parciales, controlar también el acumulado permitido.

**Criterio de cierre:** una anulación lógica produce una sola devolución; cada pago pertenece a un único cierre coherente; repetir una petición no duplica efectos.

### SEC-15 — Secretos 2FA y códigos de recuperación en claro

**Severidad: media. Evidencia: C. Prioridad: P1.**

**Dónde:** `app/Http/Controllers/Web/PerfilWebController.php:146–151`; `AuthController.php:239–248`; `app/Models/Usuario.php:24–50`; almacenamiento del OTP de activación en los controladores de creación de usuarios.

El secreto TOTP se asigna directamente a `two_factor_secret`; los códigos de recuperación se guardan como una lista y se comparan en claro. El modelo usa un cast `array` para la lista, pero no cifrado de aplicación para el secreto. Los OTP de activación también se almacenan recuperables.

El atributo `$hidden` evita cierta serialización accidental, pero no protege los valores frente a lectura directa de la base de datos o de un respaldo. El cifrado de disco de RDS, si está habilitado, cubre otra capa y no cambia este hecho.

**Impacto y condiciones:** quien consiga leer esos campos puede conocer los segundos factores o sus alternativas. Este hallazgo presupone otro acceso a la base de datos; no se detectó una filtración de RDS.

**Reproducción en pruebas:** activar 2FA en una cuenta ficticia e inspeccionar únicamente sus campos de prueba; verificar que el secreto y los códigos son recuperables directamente en el esquema actual.

**Corrección:** cifrado autenticado del secreto TOTP mediante una clave de aplicación protegida; hash individual de códigos de recuperación, que solo se muestran una vez; protección del OTP de activación mediante hash/HMAC vinculado al desafío, expiración e intentos limitados. El secreto TOTP no puede sustituirse por un hash irreversible porque se necesita para verificar códigos.

**Criterio de cierre:** un volcado de esos campos no entrega secretos utilizables directamente; códigos de recuperación se verifican y consumen sin almacenarlos en claro. Migrar los valores existentes cuidadosamente; no rotar `APP_KEY` sin un plan para los datos ya cifrados.

### SEC-16 — Reutilización de códigos y ciclo de vida incompleto de 2FA

**Severidad: media. Evidencia: C. Prioridad: P1.**

**Dónde:** `app/Services/TotpService.php:45–61`; `app/Http/Controllers/Web/AuthController.php:176–181,216–262`; `PerfilWebController.php:164–185`.

El verificador TOTP acepta la ventana temporal actual y las adyacentes, pero no registra el intervalo ya utilizado. Por tanto, el mismo código válido puede aceptarse de nuevo dentro de la ventana. El RFC 6238 establece que un OTP aceptado no debe reutilizarse para otro intento de autenticación.

El desafío previo al login guarda el ID de usuario y la opción de recordar, sin una caducidad específica corta. La eliminación de un código de recuperación se hace con lectura y escritura separadas, sin consumo atómico. Desactivar 2FA exige la contraseña, pero no un segundo factor reciente ni una comprobación equivalente del factor que se está retirando.

**Impacto:** aumenta el margen para reutilizar un código capturado, completar desafíos antiguos o consumir simultáneamente un código de recuperación. No demuestra acceso sin contraseña y sin segundo factor: la cadena tiene condiciones previas. La falta de revalidación del estado del usuario se documenta en SEC-09.

**Reproducción en pruebas:** iniciar dos desafíos con credenciales ficticias y presentar el mismo TOTP dentro de su intervalo; repetir un código de recuperación con dos peticiones simultáneas; intentar completar un desafío tras la caducidad de seguridad propuesta.

**Corrección:** registrar y actualizar atómicamente el intervalo TOTP aceptado; caducidad explícita del desafío, por ejemplo cinco minutos; consumo transaccional de códigos de recuperación; reautenticación adecuada para desactivar o reemplazar el factor.

**Criterio de cierre:** un código ya usado no autentica una segunda vez; desafío vencido exige reiniciar el login; una carrera no consume exitosamente dos veces el mismo código; retirar 2FA exige la comprobación definida.

### SEC-17 — Enumeración de cuentas y exposición del correo de recuperación

**Severidad: media. Evidencia: C. Prioridad: P1.**

**Dónde:** `app/Http/Controllers/Web/PasswordResetController.php:54–84,112–143,250–286`; `resources/views/auth/reset-password-otp.blade.php:83`; `AuthController.php:299–315`.

Al solicitar recuperación mediante nombre de usuario, el backend resuelve el correo real y lo entrega al formulario de OTP. Aunque se muestre una versión enmascarada, el correo completo aparece en un campo oculto. Un campo oculto está disponible en el HTML; no es confidencial.

Para un usuario inexistente se usa un correo ficticio. Esta diferencia, y los mensajes distintos del reenvío o activación, permiten distinguir situaciones de cuenta. La respuesta genérica del primer mensaje no elimina las diferencias posteriores.

**Impacto:** posibilidad de asociar nombres de usuario con correos y preparar ataques dirigidos. Este hallazgo no permite por sí solo restablecer la contraseña: sigue haciendo falta un código válido. No se enviaron recuperaciones ni se enumeraron usuarios reales durante la revisión.

**Reproducción en pruebas:** solicitar recuperación para una cuenta ficticia por su nombre y para un nombre inexistente; comparar HTML y mensajes usando un buzón de pruebas. Comprobar que el supuesto enmascaramiento no exponga el correo original.

**Corrección:** usar un identificador opaco de desafío ligado en servidor al usuario; no entregar al navegador un correo resuelto que el solicitante no proporcionó; respuestas equivalentes para existencia/estado y reenvíos; revisar diferencias de tiempo sin introducir esperas que faciliten agotamiento de recursos.

**Criterio de cierre:** la respuesta y el HTML no revelan el correo ni la existencia de la cuenta; el flujo legítimo permite continuar con el desafío sin exponer datos internos.

### SEC-18 — Recuperación ligada a un correo que no es inequívoco

**Severidad: media. Evidencia: C. Prioridad: P1. Efecto condicionado a duplicados.**

**Dónde:** migración de `personas` en `database/migrations`; validadores de creación/actualización de Persona; `PasswordResetController.php:54–60,91–97,205–207`.

El esquema revisado permite correos repetidos en Personas y varias rutas no exigen unicidad. La restricción presente en Perfil no cubre las demás vías de entrada. La recuperación almacena el desafío por correo; al finalizar, busca el primer usuario cuyo correo coincide, en lugar de conservar inequívocamente el usuario que inició el proceso.

**Impacto:** si dos cuentas comparten correo, una recuperación puede sustituir la contraseña de una cuenta distinta de la esperada o sobrescribir el desafío de otra. No se comprobó que existan duplicados reales ni se afirma toma de cuenta externa sin controlar el canal de recuperación.

**Reproducción en pruebas:** preparar dos cuentas ficticias que compartan correo por una ruta que lo permite; solicitar recuperación para la segunda y comprobar qué identificador de usuario recibe finalmente el cambio.

**Corrección:** identidad de autenticación única y normalizada, respaldada por restricción en base de datos; desafío asociado a `id_usuario` y a una dirección verificada concreta. Los contactos comerciales pueden admitir correos compartidos, pero no deben decidir por sí solos qué identidad se recupera.

**Criterio de cierre:** no se recupera nunca una cuenta diferente de la vinculada al desafío; entradas duplicadas de autenticación se impiden en todas las rutas. Antes de añadir una restricción, inventariar y resolver duplicados existentes para evitar fallos de migración.

### SEC-19 — Política de contraseña inconsistente y aceptación de hash desde la API

**Severidad: media. Evidencia: C. Prioridad: P1.**

**Dónde:** `app/Http/Controllers/Api/UsuarioController.php:40–68`; `app/Models/Usuario.php:43–51`; `ProfesionalWebController.php:132,337`; `AuthController.php:324–329` y `setupPassword()`; política global en `app/Providers/AppServiceProvider.php`.

La API acepta `password_hash` como una cadena y lo almacena sin `Hash::make()`. No hay un cast de hash en el modelo que lo compense. Puede guardar un formato elegido por el solicitante o una cadena inválida; también permite saltarse la política de complejidad aplicada en otros flujos.

Profesionales permite contraseñas de seis caracteres, mientras otras rutas usan la política global. La activación marca el correo como verificado antes de terminar la elección de una contraseña personal; no se encontró un estado obligatorio de cambio que impida volver al login con la contraseña inicial.

**Impacto y condiciones:** cuentas con contraseñas por debajo de la política, inconsistencias y posibles errores al validar un hash no admitido. El CRUD de Usuarios está protegido por el módulo correspondiente; no es un formulario anónimo abierto.

**Reproducción en pruebas:** comparar las reglas de creación por Usuarios, Profesionales y API; comprobar que la API acepta actualmente el campo hash sin procesarlo; activar una cuenta ficticia y verificar si puede omitir el cambio de contraseña inicial.

**Corrección:** recibir `password`, validarla con una regla compartida y producir el hash exclusivamente en el servidor; retirar `password_hash` de entradas públicas; estado obligatorio de configuración inicial si la contraseña la asignó otra persona; aplicar las reglas en todos los puntos de creación y cambio.

**Criterio de cierre:** todas las vías rechazan una contraseña fuera de política; jamás se almacena una entrada del cliente como hash arbitrario; una cuenta pendiente de cambio inicial no accede a los módulos.

### SEC-20 — Límites de intentos incompletos

**Severidad: media. Evidencia: C. Prioridad: P1.**

**Dónde:** cálculo de claves de límite en `app/Http/Controllers/Web/AuthController.php`; `PasswordResetController.php:40–52,150–175`; rutas de Perfil y 2FA en `routes/web.php`; `PerfilWebController.php`, métodos `updatePassword()`, `confirmTwoFactor()` y `disableTwoFactor()`.

El login limita la combinación usuario/IP; no se encontró un límite agregado equivalente por cuenta y por origen que cubra intentos repartidos. Cambiar de usuario distribuye el contador desde una misma IP; cambiar de IP reparte los intentos contra una cuenta. En recuperación hay claves correo/IP y en otros formularios límites de ruta, pero no un presupuesto de intentos propio del código/desafío que se invalide al agotarse.

Las comprobaciones de contraseña en acciones de Perfil y la confirmación de 2FA no tienen una limitación específica comparable. En `resetPasswordWithOtp()` se valida la nueva contraseña con la política global —incluida la comprobación de contraseña comprometida— antes de revisar el límite de OTP.

**Impacto:** resistencia desigual a intentos automatizados y gasto evitable de recursos antes de rechazar solicitudes. No se realizó fuerza bruta ni prueba de saturación. Los controles existentes sí reducen intentos en sus condiciones actuales; no se afirma ausencia total de protección.

**Corrección:** combinar límites por cuenta, IP y desafío; invalidar códigos tras un presupuesto definido; limitar antes de operaciones costosas; aplicar controles a acciones sensibles de Perfil. Usar un almacén de límites compartido entre instancias y comprobar que la IP se interpreta correctamente detrás de los proxies.

**Criterio de cierre:** cambiar una sola dimensión no anula todas las defensas; un desafío agotado deja de funcionar; las peticiones bloqueadas no ejecutan validaciones externas costosas. Probar con presupuestos pequeños en staging, sin provocar bloqueo de usuarios reales.

### SEC-21 — Datos de otros módulos en buscador y notificaciones

**Severidad: media. Evidencia: C. Prioridad: P1.**

**Dónde:** rutas `/buscar` y `/notificaciones` en `routes/web.php`; `app/Http/Controllers/Web/BuscadorWebController.php:58–83`; `NotificacionWebController.php:18–148`.

El buscador condiciona Clientes y Citas a permisos, pero siempre consulta mascotas e incluye nombre del propietario, foto y estado. Esto afecta a cuentas autenticadas a las que no corresponde ese acceso, incluidos roles personalizados sin permiso de Clientes.

Las notificaciones reúnen citas, existencias, lotes y recordatorios sin filtrar cada categoría por permisos del usuario. Por ejemplo, Transporte no tiene acceso ordinario a Citas o Inventario según la matriz, pero el endpoint puede entregarle resúmenes de esas categorías.

**Impacto:** divulgación de información aunque el usuario no pueda abrir el módulo enlazado. El 403 en la página de destino no retira el dato que ya salió en el JSON. No se observaron datos reales de otro rol porque no hubo sesión de pruebas autenticada.

**Reproducción en pruebas:** consultar ambos endpoints con Transporte y con un rol ficticio sin Clientes; comparar las categorías recibidas con las autorizadas. No basta revisar qué enlaces muestra el menú.

**Corrección:** filtrar en el servidor antes de consultar y serializar cada grupo; aplicar la misma política de objeto y datos que en el módulo original; incluir el control global de estado de cuenta descrito en SEC-09.

**Criterio de cierre:** el JSON no contiene nombres, contadores, fotografías ni resúmenes de categorías no autorizadas; las categorías permitidas siguen apareciendo.

### SEC-22 — Divulgación de detalles internos mediante errores

**Severidad: media. Evidencia: P + C. Prioridad: P0 por su exposición pública y corrección inmediata.**

**Dónde:** respuesta JSON de `POST /login`; `config/app.php`, opción `debug`; `app/Http/Controllers/Web/InventarioWebController.php:209,274`.

Una petición sin cookie ni token CSRF, con `Accept: application/json`, recibió correctamente un **419**, pero también el tipo de excepción, ruta interna, línea y **44 entradas de traza**. Se repitió el mismo resultado en la recomprobación de las 16:41 UTC.

Extracto sanitizado:

```json
{
  "message": "CSRF token mismatch.",
  "exception": "Symfony\\Component\\HttpKernel\\Exception\\HttpException",
  "file": "/var/app/current/vendor/laravel/framework/src/Illuminate/Foundation/Exceptions/Handler.php",
  "line": 673,
  "trace_count": 44
}
```

**Interpretación:** el rechazo CSRF funciona. El fallo es la respuesta detallada para un visitante sin autenticar. Es compatible con `APP_DEBUG=true` o un renderizado de errores equivalente; no se tuvo acceso al valor efectivo del entorno. No se observaron credenciales de base de datos en esta respuesta.

Inventario presenta además mensajes derivados directamente de `$e->getMessage()`. Desactivar debug no elimina esas salidas explícitas, que pueden mostrar detalles SQL cuando se produce un error.

**Corrección:** desactivar debug efectivo en producción y renovar de forma controlada la configuración cacheada; mensajes genéricos con identificador de incidente; detalles solo en registros privados; retirar las excepciones crudas de respuestas al usuario.

**Criterio de cierre:** respuestas HTML y JSON de errores 419, 422 inesperados y 500 no contienen traza, rutas internas ni SQL; los registros privados conservan información suficiente para diagnosticar el error. Una página 404 personalizada no basta para dar este punto por resuelto.

### SEC-23 — Bitácora incompleta para cambios sensibles

**Severidad: media. Evidencia: C. Prioridad: P1.**

**Dónde:** controladores en `app/Http/Controllers/Api`; operaciones de seguridad de `PerfilWebController.php` y `PasswordResetController.php`; `app/Services/AuditService.php`.

El inventario identificó **60 controladores API con operaciones de escritura sin llamadas a `AuditService`**. No se encontró un mecanismo general de observers/eventos en el proyecto que compensara esa ausencia. Tampoco todas las operaciones de correo, contraseña o segundo factor dejan un evento de seguridad equivalente.

Sí hay auditoría en varias acciones web y en accesos denegados por módulo. El problema es la cobertura desigual, especialmente porque la API ofrece vías alternativas de modificación. No se inspeccionaron posibles registros adicionales de RDS o infraestructura.

**Impacto:** dificultad para atribuir y reconstruir modificaciones, incluidas las realizadas a través de los hallazgos anteriores. No demuestra que alguien haya borrado evidencias ni que no exista ningún registro operativo.

**Reproducción en pruebas:** ejecutar una modificación web y su equivalente API con datos ficticios; comprobar actor, acción, objeto, fecha y resultado en la bitácora. Repetir con cambio de correo, contraseña y 2FA.

**Corrección:** eventos de dominio/seguridad compartidos; registro del actor obtenido de la sesión, objeto afectado y resultado; cambios relevantes antes/después con exclusión de secretos; acceso restringido, retención e integridad del registro; alerta ante fallos de escritura de auditoría. No registrar contraseñas, OTP, semillas TOTP ni cookies.

**Criterio de cierre:** toda operación sensible tiene trazabilidad tanto por API como por web; los rechazos relevantes también se registran; una falla de auditoría se detecta. No es necesario hacer caer todas las operaciones ordinarias si falla un registro: la estrategia debe definirse según su criticidad.

### SEC-24 — Política CSP demasiado permisiva

**Severidad: baja como debilidad independiente. Evidencia: P + C. Prioridad: P2.**

**Dónde:** `app/Http/Middleware/SecurityHeadersMiddleware.php:33–34`; cabecera observada en `GET /login`.

La política permite `script-src 'unsafe-inline' 'unsafe-eval' https://cdn.jsdelivr.net`, además de scripts del mismo origen. Esto reduce la capacidad del navegador para contener inyecciones como SEC-03 y SEC-04. También contiene `connect-src 'self' ws:` sin una necesidad productiva comprobada.

**Límite:** una CSP permisiva no demuestra por sí sola que exista XSS; los XSS se documentaron separadamente con sus entradas concretas. Tampoco se afirma que se haya ejecutado código malicioso desde el CDN.

**Corrección:** corregir primero las interpolaciones; inventariar scripts y eventos inline; considerar la variante de Alpine compatible con CSP o una adaptación de las expresiones; empaquetar dependencias necesarias y usar nonces/hashes donde corresponda; definir explícitamente las restricciones de objetos, base, formularios y frames según las funciones reales.

No eliminar `unsafe-eval` a ciegas: la configuración actual de Alpine puede depender de ello y se podría romper la interfaz. Desplegar una política de observación cuando resulte útil y revisar sus resultados antes de bloquear.

**Criterio de cierre:** una política más estricta permite los flujos legítimos sin errores; el origen de scripts se limita a lo necesario; se bloquea una prueba inocua de script no autorizado; login, formularios, modales, QR y gráficos mantienen su funcionamiento.

## 5. Evidencias de la web publicada

Las siguientes respuestas proceden de solicitudes sin sesión autenticada. No incluyen valores de cookies, credenciales ni datos de pacientes.

| Solicitud | Resultado observado | Interpretación y límite |
|---|---|---|
| `GET https://petdiatria.lat/login` | 200; cookie de sesión sin `Secure`; sin HSTS | Confirma SEC-10 para la respuesta observada. Repetido a las 16:41 UTC. |
| `GET http://petdiatria.lat/login` | 301 a HTTPS | Hay redirección HTTP→HTTPS; no compensa una cookie enviada antes por HTTP. |
| `GET https://petdiatria.lat/dashboard` | 302 a `http://petdiatria.lat/login` | Exige login, pero baja a HTTP. Repetido a las 16:41 UTC. |
| `GET https://petdiatria.lat/configuracion` | 302 al login HTTP | Protege la entrada anónima. No prueba el guardado de configuración. |
| `GET https://petdiatria.lat/api/v1/usuarios` con respuesta JSON | 401, `Unauthenticated.` | El recurso no quedó abierto de forma anónima en esta prueba. |
| `GET https://petdiatria.lat/api/v1/pacientes` con respuesta JSON | 401 | Igual límite: no valida la autorización entre usuarios autenticados. |
| `GET https://petdiatria.lat/notificaciones` con respuesta JSON | 401 | Exige sesión; el filtrado por rol es otra comprobación. |
| `GET https://petdiatria.lat/login/2fa` sin desafío | 302 al login HTTP | No mostró el paso 2FA sin contexto previo. |
| `GET https://petdiatria.lat/activar-cuenta` | 200 | Formulario accesible; no se verificó un código real. |
| `HEAD https://petdiatria.lat/.env` | 404 | No se sirvió esa ruta en esta solicitud. No demuestra ausencia de otras exposiciones. |
| `HEAD https://petdiatria.lat/composer.json` | 404 | No se sirvió esa ruta en esta solicitud. |
| GET de una ruta inexistente de auditoría | 404 personalizado | No mostró traza en HTML; no cubre otros formatos de error. |
| `POST https://petdiatria.lat/login` sin CSRF y con `Accept: application/json` | 419 con excepción, archivo, línea y 44 elementos de traza | CSRF rechazado correctamente; divulgación confirmada. Repetido a las 16:41 UTC. |

La cookie de sesión observada tenía `HttpOnly`, `SameSite=Lax`, `Path=/` y duración de 1800 segundos. Se omitió deliberadamente su valor. **No se considera un defecto que la cookie XSRF-TOKEN carezca de HttpOnly**, porque puede necesitar ser leída por el cliente para enviar la cabecera CSRF.

Cabeceras positivas presentes: `X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff`, política de referente `strict-origin-when-cross-origin` y restricciones de cámara, micrófono y geolocalización. La CSP existe, con las limitaciones de SEC-24.

## 6. Dependencias y controles que ya existen

### 6.1 Resultado de dependencias

| Revisión | Resultado | Alcance real |
|---|---|---|
| `npm audit --json` | 0 avisos reportados, 182 dependencias | Resultado de la consulta durante esta auditoría; no garantiza ausencia de fallos desconocidos. |
| Paquetes de `composer.lock` frente a la API de avisos de Packagist | Ninguna versión afectada identificada | Se consultaron 126 paquetes; 141 rangos se evaluaron mediante comparación de versiones estables y uno se revisó manualmente. |
| `composer audit` | No ejecutado | PHP y Composer no estaban disponibles aquí. Pendiente de ejecutar en un entorno compatible. |

La comparación de Composer utilizó los avisos disponibles en `https://packagist.org/api/security-advisories/`. Un rango antiguo de Guzzle contenía una versión preliminar y no fue interpretado por el comparador: `>=6,<6.2.1|>=4.0.0-rc2,<4.2.4|>=5,<5.3.1`. La versión instalada, **7.15.5**, queda fuera de sus tres ramas; se descartó manualmente, sin presentarlo como un resultado automático.

Versiones relevantes del lock revisado: Laravel `v12.69.2`, Dompdf `v3.1.6`, integración Laravel-Dompdf `v3.1.2`, Guzzle `7.15.5`. No se ejecutó `npm audit fix`, ni se actualizaron dependencias.

Antes del siguiente despliegue, ejecutar en staging con las herramientas oficiales:

```bash
composer audit --locked --no-dev
npm audit
```

Los avisos cambian con el tiempo. Este resultado de dependencias no contradice los defectos encontrados en el código de la aplicación.

### 6.2 Protecciones observadas que deben conservarse

- API interna bajo autenticación, middleware web y comprobación por módulo; no se confirmó una API pública sin protección.
- Rechazo CSRF observado en producción. La inspección de formularios no encontró formularios POST sin la directiva esperada en la revisión realizada.
- `Hash::make()` en los flujos web normales y OTP de recuperación almacenado como hash, con expiración de 15 minutos.
- Generación de OTP mediante `random_int()` y exigencia actual de introducir el código para activar la cuenta. El GET antiguo no activa por sí solo.
- Regeneración de sesión al autenticar y cierre con invalidación al salir; middleware de inactividad y rotación. Su funcionamiento integral con navegador, recordatorios de sesión y varias instancias requiere pruebas.
- Campos sensibles ocultos en el modelo Usuario y ausentes de la representación API ordinaria revisada.
- Tipos y tamaños permitidos para adjuntos clínicos; generación de QR 2FA en el cliente mediante la biblioteca local, sin enviar el secreto a un servicio externo de QR en el flujo revisado.
- Semillas de demostración protegidas frente al entorno de producción en el código revisado. No se probaron credenciales de semillas contra la web.
- Mitigación de fórmulas en CSV mediante `csvSafe()` en los recorridos examinados.

No se confirmó una inyección SQL ni ejecución remota de comandos en los recorridos revisados. Las consultas parametrizadas, validaciones y APIs de proceso empleadas deben mantenerse. Esta afirmación se limita a lo inspeccionado y no es una certificación de ausencia total.

## 7. Observaciones adicionales y verificaciones pendientes

Estos puntos **no se suman a los 24 hallazgos confirmados por el tipo de evidencia indicado**, porque requieren conocer el despliegue real, resolver una regla de negocio o reproducir una condición funcional.

| ID | Observación | Evidencia disponible | Qué falta y acción propuesta |
|---|---|---|---|
| OBS-01 | TLS entre Laravel y RDS | `config/database.php:101` usa `DB_SSLMODE` con valor de respaldo `prefer`. | Verificar valor efectivo, `rds.force_ssl`, CA y validación del nombre del servidor. No se afirma que RDS esté comunicándose sin cifrado. Configurar verificación de certificado apropiada y probar la conexión antes de desplegar. |
| OBS-02 | Aislamiento y configuración AWS | No se tuvo acceso a consola ni políticas efectivas. | Revisar exposición pública de RDS, grupos de seguridad, subredes, IAM, Secrets Manager/variables, cifrado de respaldos, retención, restauración, TLS de origen y parches. No presentar ninguno como mal configurado sin evidencia. |
| OBS-03 | “Recordar sesión” y esquema de Usuario | Login pasa `$remember` a `Auth::login()`. La tabla de autenticación es `usuarios`; no se localizó `remember_token` en sus migraciones ni una adaptación del modelo. La tabla Laravel `users` es distinta. | Comprobar esquema real. Puede producir un error al marcar Recordar sesión. Si se implementa, verificar que no reabra acceso tras revocación o eluda la política de 2FA/inactividad. No probado con una cuenta real. |
| OBS-04 | Portal de propietarios todavía presente | `routes/web.php:331–337` mantiene `/portal` y `/portal/mascota/{id}` bajo autenticación. | El propietario indicó que la aplicación es para personal, no para clientes. Decidir si se retira esta superficie. Su mera existencia no es una exposición anónima demostrada. |
| OBS-05 | Relación paciente/estudio al eliminar | `HistorialClinicoWebController::destroyEstudio()` localiza paciente y estudio de forma separada. | Verificar y exigir que el estudio pertenezca al paciente de la ruta. Se considera un problema de integridad por comprobar; no se demostró cruce entre organizaciones o pacientes fuera de una autorización médica global. |
| OBS-06 | Stock y posibles efectos duplicados de SQL | Hay lógica de movimientos en la aplicación y scripts SQL con triggers de venta. | Determinar qué triggers están realmente instalados en RDS y si duplican movimientos. Revisar bloqueo de stock y ventas concurrentes. No asumir que todos los scripts incluidos se ejecutaron. |
| OBS-07 | Archivos locales en Elastic Beanstalk | El código guarda archivos en discos locales de Laravel. | Verificar persistencia ante reemplazo de instancia y coherencia con varias instancias. Para adjuntos privados considerar S3 privado con control de acceso; para contenido público, almacenamiento separado según su necesidad. |
| OBS-08 | Exportaciones y consumo de recursos | Algunos informes cargan conjuntos con `get()` y procesan fechas sin límites uniformes. | Establecer rango máximo, validación y procesamiento por lotes/cola cuando corresponda. No se midió saturación ni se calificó como DoS confirmado. |
| OBS-09 | Pruebas automatizadas ausentes en el ZIP | No se encontró un directorio de pruebas con casos del proyecto, aunque existe dependencia de PHPUnit. | Añadir pruebas de regresión centradas en autorización, identidad y operaciones críticas. No es una vulnerabilidad explotable por sí sola. |
| OBS-10 | Cuentas de demostración antiguas | Las semillas actuales tienen protección de producción. | Verificar con el administrador si persisten cuentas de pruebas creadas anteriormente. La presencia de una contraseña de semilla no demuestra que sirva en producción; no se intentó iniciar sesión con ella. |
| OBS-11 | Error al guardar Configuración | Existe el antecedente comunicado por el usuario. | Reproducir autenticado con valores ficticios en staging y revisar registros privados sanitizados. No adjudicar la causa a CSRF, RDS, QR o migraciones sin la respuesta concreta de esa operación. |

### 7.1 Comprobaciones de AWS que requieren acceso de administración

Estas comprobaciones deben realizarse con lectura de configuración, sin publicar secretos en el chat ni incorporarlos al informe:

- Confirmar entorno de producción y debug efectivo; comprobar el origen de `APP_URL` y las opciones de cookie/proxy.
- Revisar que PostgreSQL no sea accesible desde redes innecesarias y que la conexión valide TLS con la CA adecuada.
- Confirmar que sesiones, caché y límites de intentos funcionen de forma compartida si hay varias instancias.
- Verificar scheduler/trabajos de limpieza, registros de seguridad y alertas de fallos de correo.
- Confirmar copias de seguridad y una restauración probada antes de las migraciones de identidad, secretos o archivos.
- Revisar permisos del usuario de base de datos y de los roles IAM según las operaciones necesarias, sin dar por hecho que actualmente sean excesivos.

## 8. Orden propuesto de corrección

### P0 — Exposición inmediata y vías de mayor impacto

1. Corregir transporte y errores públicos: **SEC-10 y SEC-22**. Son configuraciones visibles hoy; validar redirecciones, cookies y errores JSON tras el cambio.
2. Cerrar asignación de roles y edición de correos de seguridad: **SEC-01 y SEC-02**. Revisar ambas vías de Profesionales y todas las entradas a Persona, no solo el formulario principal.
3. Corregir las interpolaciones XSS: **SEC-03 y SEC-04**, con pruebas de comillas y caracteres especiales.
4. Retirar o rediseñar la comprobación antigua del OTP: **SEC-08**, conservando la activación manual solicitada por el propietario.

### P1 — Autorización, identidad e integridad del negocio

5. Unificar políticas web/API, acciones, roles activos y revocación: **SEC-05, SEC-06, SEC-07, SEC-09 y SEC-21**.
6. Proteger almacenamiento y ciclo de vida de autenticación: **SEC-11 y SEC-15 a SEC-20**. Planificar las migraciones de datos existentes antes de aplicarlas.
7. Sustituir los CRUD sensibles por operaciones controladas y probar estados/concurrencia: **SEC-12, SEC-13 y SEC-14**.
8. Completar la bitácora: **SEC-23**, junto con cada operación corregida.

### P2 — Refuerzo y validación del despliegue

9. Endurecer CSP manteniendo compatibilidad funcional: **SEC-24**.
10. Resolver las observaciones condicionadas mediante comprobaciones de staging y AWS, especialmente TLS de RDS, Recordar sesión y persistencia de archivos.

No es necesario rehacer toda la aplicación para empezar. La corrección debe concentrarse en políticas reutilizables, servicios de operaciones críticas y configuración, conservando los módulos y la documentación académica que ya existen. Organizar rutas por casos de uso facilita la defensa, pero no sustituye autorización por acción ni pruebas del servidor.

## 9. Matriz mínima de pruebas de aceptación

Preparar una base de datos de staging con datos ficticios y cuentas de SUPER_ADMIN, ADMIN/ADMINISTRADOR, Recepción, Veterinario, SPA, Transporte, un rol personalizado de solo lectura, una cuenta sin roles y una inactiva. Usar además cuentas con y sin 2FA. Esta matriz es una **propuesta para verificar correcciones**, no una relación de pruebas ya ejecutadas.

| Prueba | Resultado esperado |
|---|---|
| Recepción intenta crear SUPER_ADMIN por ambas rutas de Profesionales | 403 y ninguna escritura parcial. |
| Rol operativo intenta cambiar correo de un empleado por Personas, Clientes y Profesionales | Rechazo; el destino de recuperación no cambia. |
| Cambio propio de correo sin reautenticación o sin confirmar dirección nueva | No se sustituye el correo de seguridad. |
| Datos con comillas en Recordatorios, nombres y estudios | No hay ejecución de JavaScript; el dato válido se visualiza correctamente. |
| Recepción/SPA escribe diagnóstico por web y API | Ambas vías rechazan. |
| Veterinario sin permiso de edición intenta modificar Inventario por API | Rechazo coherente con la política web. |
| Permiso de lectura, permiso retirado, rol inactivo y cuenta sin roles | No se obtiene escritura ni privilegio implícito. |
| Restablecimiento de contraseña con dos sesiones abiertas | Todas las sesiones que corresponda revocar pierden acceso. |
| Desactivar cuenta durante desafío 2FA o con sesión previa | No puede completar login ni usar rutas auxiliares. |
| Reutilizar TOTP o código de recuperación y completar desafío vencido | Rechazo, incluso con dos peticiones simultáneas. |
| Activación correcta, errónea, caducada y presupuesto de intentos agotado | Solo la correcta dentro de condiciones activa la cuenta; no hay oráculo alternativo. |
| Recuperación para cuenta real ficticia e inexistente | Respuesta sin diferencias de identidad ni correo completo resuelto. |
| Dos cuentas intentan compartir identidad de recuperación | Restricción y asociación de desafío inequívocas. |
| Cookie anónima/autenticada y todas las redirecciones de autenticación | `Secure`, HTTPS y política HSTS verificadas. |
| Archivo clínico sin sesión o con URL caducada | Acceso denegado; acceso legítimo conserva el documento. |
| Edición de atención terminada, pago cerrado y descuento fuera de atribución | Rechazo o ajuste formal autorizado y auditado. |
| Dos anulaciones/cierres concurrentes | Un único efecto lógico y totales consistentes. |
| Error HTML/JSON y fallo de guardado controlado | Mensaje útil sin rutas, SQL ni secretos; registro privado correlacionable. |
| Cambios sensibles por web y API | Auditoría equivalente, actor correcto y ausencia de secretos en logs. |
| Login, QR, modo oscuro, móvil, Configuración y módulos principales | Sin regresiones funcionales tras las correcciones de seguridad. |

Para cada prueba, guardar versión del código, rol, petición sanitizada, respuesta y estado antes/después. Evitar usar una cuenta SUPER_ADMIN para validar restricciones destinadas a roles de menor privilegio: ese recorrido no ejercita el control que se quiere probar.

## 10. Referencias técnicas

Las vulnerabilidades se fundamentan principalmente en el código y las respuestas observadas. Las siguientes fuentes primarias respaldan los criterios de corrección; no se utilizan como evidencia de que una configuración concreta de Petdiatria esté mal:

1. [OWASP — Authorization Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Authorization_Cheat_Sheet.html): autorización por operación y comprobaciones en servidor.
2. [OWASP — Authentication Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Authentication_Cheat_Sheet.html): reautenticación y cambios del correo registrado.
3. [OWASP — Forgot Password Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Forgot_Password_Cheat_Sheet.html): identidad del desafío, respuestas y consumo de tokens.
4. [OWASP — Cross Site Scripting Prevention Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Cross_Site_Scripting_Prevention_Cheat_Sheet.html): codificación según contexto y separación de datos/código.
5. [OWASP — Session Management Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Session_Management_Cheat_Sheet.html): cookies y ciclo de vida de sesión.
6. [OWASP — Multifactor Authentication Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Multifactor_Authentication_Cheat_Sheet.html): protección y sustitución de factores.
7. [OWASP — File Upload Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/File_Upload_Cheat_Sheet.html): almacenamiento y acceso a archivos.
8. [RFC 6238, sección 5.2](https://www.rfc-editor.org/rfc/rfc6238#section-5.2): aceptación de códigos TOTP y prevención de reutilización.
9. [Laravel 12 — Trusted Proxies](https://laravel.com/docs/12.x/requests#configuring-trusted-proxies): configuración tras balanceadores/proxies.
10. [Laravel 12 — Deployment / Debug Mode](https://laravel.com/docs/12.x/deployment#debug-mode): tratamiento de debug en producción.
11. [AWS RDS — SSL con PostgreSQL](https://docs.aws.amazon.com/AmazonRDS/latest/UserGuide/PostgreSQL.Concepts.General.SSL.html): cifrado de conexión, certificados y `rds.force_ssl`.

## 11. Estado de entrega

**La auditoría queda documentada para la versión identificada, con las limitaciones y pruebas pendientes expresadas. Las correcciones están propuestas, no aplicadas.**

El siguiente trabajo puede ejecutarse por prioridades y marcar cada hallazgo como corregido únicamente después de comprobar su criterio de cierre. Tras una nueva versión o cambios de AWS, deben repetirse las comprobaciones afectadas; no basta con que desaparezca el botón o deje de verse el error en una sola pantalla.
