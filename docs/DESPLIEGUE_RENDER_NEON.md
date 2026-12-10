# Desplegar La Petdiatria en Render con Neon

El código ya incluye la imagen Docker, el Blueprint de Render, Apache, HTTPS, sesiones y caché en PostgreSQL, almacenamiento persistente y el programador de tareas. La rama oficial de despliegue es **main**. Para el despliegue actual, la base de trabajo verificada es **petdiatria_recuperacion_20261208_143444** y el proyecto Neon de destino es **pet_vet**. La configuración local `.env` se conserva.

La restauración crea una copia independiente en Neon. PostgreSQL local conserva sus registros y sigue siendo el origen de trabajo para la instalación local. A partir de la copia inicial, cada base recibe sus propios cambios. El proyecto carece de sincronización automática entre bases. Render recibe su conexión en **Environment**. Laravel local mantiene su `.env`, sus archivos, sesiones, caché y tareas. Consulta [cómo iniciar en local](../LEEME_LOCAL.md).

## 1. Importar la base de trabajo en Neon

En **pet_vet → Connect**, selecciona la base vacía de destino, desactiva **Connection pooling** y copia la cadena directa, con `sslmode=require`. Debe tener esta forma:

```text
postgresql://USUARIO:CONTRASENA@ep-ENDPOINT.REGION.aws.neon.tech/neondb?sslmode=require
```

La base en Neon puede llamarse `neondb` o conservar el nombre de IMP01. Lo que debe coincidir es el esquema y los datos, no el nombre del servidor de destino. La herramienta exige un host de Neon y rechaza las conexiones `-pooler` para restaurar.

Desde la raíz de esta carpeta, en PowerShell:

```powershell
Copy-Item deploy/neon.env.example .env.neon
```

Completa **NEON_DB_URL** en `.env.neon`. Este archivo queda fuera de Git y de la imagen Docker. No cambies `.env` para exportar.

Usa el respaldo completo de la base de trabajo generado y verificado para este despliegue:

```text
storage/app/despliegue/actual-20261208/petdiatria_recuperacion_20261208_143444.backup
```

Para importarlo y verificar los recuentos:

```powershell
php deploy/neon.php restaurar storage/app/despliegue/actual-20261208/petdiatria_recuperacion_20261208_143444.backup
php deploy/neon.php verificar
```

La restauración exige una base vacía y usa una sola transacción. El respaldo incluye registros, funciones, disparadores, secuencias e historial de migraciones. Los propietarios y privilegios locales se omiten al restaurar. Este respaldo completo incluye sesiones, tokens y caché. Revisa su traslado y acuerda cualquier exclusión antes de importar. Usa clientes PostgreSQL compatibles con la versión que creó el respaldo. Si no están en PATH, completa `PG_BIN` en `.env.neon`. El subcomando histórico `exportar` de `deploy/neon.php` está limitado a la base de una revisión anterior.

**No uses el respaldo antiguo `petdiatria-demo.backup` para este despliegue ni ejecutes `migrate:fresh` o seeders sobre la copia IMP01.** El respaldo actual ya contiene las migraciones aplicadas y las correcciones de IMP01. La importación se realiza una sola vez sobre un destino vacío.

Referencia: [migrar PostgreSQL a Neon](https://neon.com/docs/import/migrate-from-postgres) y [conectar Laravel con Neon](https://neon.com/docs/guides/laravel).

## 2. Completar las variables de Render

El archivo [.env.render.example](../.env.render.example) sirve como lista para el panel **Environment** de Render. No debe reemplazar tu `.env` local.

| Variable | Valor que debes introducir |
| --- | --- |
| `APP_URL` | URL HTTPS real del servicio, por ejemplo `https://petdiatria-xxxx.onrender.com` |
| `APP_KEY` | Clave Laravel estable; puedes conservar la actual o generar una para el nuevo entorno con `php artisan key:generate --show` |
| `DB_URL` | Cadena directa de Neon usada en el paso anterior |
| `MAIL_HOST` | Servidor SMTP del proveedor de correo |
| `MAIL_USERNAME` | Usuario SMTP |
| `MAIL_PASSWORD` | Contraseña o contraseña de aplicación SMTP |
| `MAIL_FROM_ADDRESS` | Remitente autorizado por el proveedor |

El comando `key:generate --show` solo muestra una clave nueva; no modifica `.env`. Guarda la clave elegida y no la regeneres en cada despliegue. Si migras datos cifrados, conserva la clave que los cifró.

El Blueprint define el resto: producción, depuración desactivada, zona horaria Bolivia, español, cookies seguras, TLS, sesiones y caché en Neon, logs en Render y ejecución síncrona de trabajos. El correo está preparado para SMTP con STARTTLS en el puerto 587. Si tu proveedor exige TLS implícito en 465, cambia `MAIL_SCHEME=smtps` y `MAIL_PORT=465`. El correo debe funcionar para enviar los códigos de verificación y recuperación.

Opcionales:

- `OPENAI_API_KEY`: dictado mediante el proveedor en la nube, cuando se utilice.
- `PAYPAL_ENABLED`, `PAYPAL_CLIENT_ID`, `PAYPAL_CLIENT_SECRET`, `PAYPAL_WEBHOOK_ID`, `PAYPAL_BOB_PER_USD`: integración **Sandbox** existente. Está desactivada por defecto. Para activarla, configura también el webhook de PayPal hacia `https://TU-DOMINIO/pagos/paypal/webhook`.
- `DB_SSLROOTCERT`: si eliges `sslmode=verify-full`, el certificado raíz del sistema está en `/etc/ssl/certs/ca-certificates.crt` dentro del contenedor.

No copies `DB_HOST=127.0.0.1`, credenciales locales ni rutas de Windows a Render. En las variables del panel no añadas comillas alrededor de los valores.

## 3. Crear el servicio en Render

Sube el código a un repositorio privado de GitHub/GitLab/Bitbucket, incluyendo `Dockerfile`, `.dockerignore`, `render.yaml`, `deploy/` y `.env.render.example`. Los secretos, respaldos y archivos de `storage/app` quedan excluidos de Git y Docker.

En Render selecciona **New → Blueprint**, conecta el repositorio y usa `render.yaml` desde **main**. Confirma la región del servicio de Vida Salud antes de crear el servicio nuevo. El Blueprint pedirá las siete variables de la tabla. Si Render asigna una URL distinta a la prevista, corrige `APP_URL` en Environment y vuelve a desplegar.

Si reutilizas un servicio existente de Petdiatría, conserva su dominio y selecciona `main`. Configura el servicio para construir `./Dockerfile`, usa `/health` como Health Check Path y verifica el montaje de `/var/www/html/storage/app`. Para este despliegue, configura `DB_URL` con la cadena verificada de **pet_vet** una vez restaurada la copia y comprueba `APP_KEY` antes de importar valores adicionales de `.env.render`.

El plan configurado es **Starter, de pago**, con un disco persistente de **1 GB** en `/var/www/html/storage/app`. Esto conserva fotos y documentos entre reinicios y despliegues. No se ha creado ni contratado ningún recurso. Render solo permite discos persistentes en servicios de pago; no cambies a Free manteniendo este Blueprint. Fuente: [discos persistentes de Render](https://render.com/docs/disks).

El primer despliegue construye los recursos con Node 22, instala las dependencias PHP de producción y sirve únicamente `public/` mediante PHP 8.4 y Apache. El puerto se toma de `PORT`. El chequeo de salud usa `/health`. `deploy/start.sh` valida la configuración y el esquema antes de arrancar; si falta algo, deja un mensaje concreto en los logs y termina.

No hace falta escribir Build Command o Start Command en Render: se usan los del Dockerfile. La sincronización automática de nuevos commits está desactivada; para actualizar usa **Manual Deploy → Deploy latest commit**. Referencias: [Docker en Render](https://render.com/docs/docker) y [Blueprint](https://render.com/docs/blueprint-spec).

## 4. Verificar después de desplegar

Abre `/health`: debe responder `OK`. Comprueba después el inicio de sesión, citas, lista de estéticos, carga de una foto y correo de verificación. En **Shell** de Render puedes ejecutar:

```sh
php artisan deploy:check
php artisan migrate:status
php artisan schedule:list
```

`deploy:check` no modifica registros. Supervisor ejecuta `schedule:work` dentro del contenedor para cerrar sesiones inactivas y preparar renovaciones. El Blueprint deja desactivada la rutina clínica de correo mediante `AGENDA_RUTINA_CLINICA_ACTIVA=false` y también desactiva los recordatorios, eventos, chat y OTP por correo de n8n. Para pruebas sin salida de correo puedes configurar `MAIL_MAILER=array`. `QUEUE_CONNECTION=sync` procesa los trabajos en la petición.

Telegram requiere un despliegue independiente de n8n. Para conectarlo después, configura un workflow separado, un bot de pruebas y el prefijo `https://TU-DOMINIO/api/integraciones/n8n`. Configura `N8N_API_TOKEN` en Laravel y el mismo valor como credencial Bearer en n8n. Mantén la configuración local y las automatizaciones de producción sin cambios durante esta prueba.

## 5. Desplegar futuras actualizaciones

1. Verifica la actualización de `main` en local. Compila los recursos con `npm run build` y ejecuta las pruebas PostgreSQL solo en `petdiatria_test` con `petdiatria_test_runner`.
2. Si la actualización incluye migraciones, comprueba el nombre de la base Neon del servicio, genera un respaldo recuperable y ejecuta `php artisan migrate:status` con la nueva imagen. Configura `php artisan migrate --force` como **Pre-Deploy Command** del servicio Starter cuando las migraciones sean compatibles con el código que sigue atendiendo tráfico. El arranque valida el esquema y cada entorno aplica las migraciones a su propia base.
3. Ejecuta **Manual Deploy → Deploy latest commit** para desplegar `main`. Valida `/health`, revisa los logs y confirma las funciones que cambió la actualización.

## 6. Archivos adjuntos y respaldos

Las fotos, logos y adjuntos existentes son archivos separados del respaldo PostgreSQL. Si necesitas trasladarlos, copia `storage/app/public` y `storage/app/private` al mismo lugar del disco persistente de Render mediante un canal privado; Neon no almacena estos archivos. Las cargas nuevas se guardarán automáticamente en ese disco.

En esta copia se detectó una referencia a un PDF de laboratorio que no está en los archivos locales: `estudios/1/w1NZnt3du8UksXeLLec1gvveYi1WGW35Y5TsblvA.pdf`. Si necesitas conservar ese documento, recupéralo del servidor o respaldo que lo contiene. La referencia se conserva en la base exportada.

La herramienta `php deploy/neon.php` requiere los clientes de PostgreSQL en la computadora desde la que hagas la importación. La imagen web no incluye `pg_dump`; para respaldar Neon usa una exportación desde esa computadora o las funciones de recuperación disponibles en tu proyecto Neon.

## Separación de cuentas internas y de clientes

La migración `2026_12_09_150000_separar_cuentas_internas_y_clientes` conserva `usuarios.id_usuario` y su vínculo a `personas`. Agrega `tipo_cuenta`, restringe su valor a `INTERNO` o `CLIENTE` y sustituye `UNIQUE (id_persona)` por `UNIQUE (id_persona, tipo_cuenta)`. Mantiene `nombre_usuario` único. El correo de seguridad se inicializa a partir del correo existente para preservar la recuperación de cada cuenta cuando se corrijan posteriormente los datos de contacto compartidos.

El personal conserva su cuenta y sus roles. Una cuenta con rol de cliente debe tener ficha de propietario. Un propietario sin roles y sin perfil profesional se clasifica como cliente. Una cuenta sin rol ni ficha de propietario conserva el tipo interno y sus permisos actuales. Si existen roles de cliente e internos en la misma cuenta, un rol de cliente sin propietario o una identidad con ambos perfiles y sin rol, la migración se detiene para que se revise el caso. No crea segundas cuentas.

### Orden de aplicación

1. Con autorización para la base concreta, verificar el proyecto, la base, el rol y las restricciones efectivas de `usuarios`. Confirmar la clasificación de cuentas antes de modificar registros.
2. Durante una ventana de mantenimiento, crear un respaldo completo en un directorio privado fuera de Git usando un cliente `pg_dump` compatible con la versión del servidor. Usar un servicio PostgreSQL local cuya contraseña se almacene en un archivo privado, con TLS en Neon.
3. Validar el respaldo con `pg_restore --list` y registrar su SHA-256. Verificar la recuperación en una base separada y autorizada, con una restauración transaccional. Mantener el respaldo y su verificación en el mismo directorio privado.
4. Ejecutar solo la migración indicada mediante `php artisan migrate --path=database/migrations/2026_12_09_150000_separar_cuentas_internas_y_clientes.php --force`, con la conexión efectiva ya verificada. PostgreSQL aplica esta migración en una transacción.
5. Verificar tipos, claves, cantidades de usuarios, personas y propietarios, y estado del historial de migraciones. Desplegar entonces el commit de Laravel en `petdiatria-1` y revisar `/health`. Los servicios web y n8n conservan sus conexiones independientes.

Si falla la migración, comprobar que se revirtió la transacción. Si surge un problema después de confirmarla, pausar el alta de cuentas mientras se aplica una corrección hacia adelante. Si se necesita recuperar una copia, restaurar en una base separada y comparar los cambios posteriores al respaldo antes de autorizar cualquier cambio de conexión. No intentar reponer la restricción anterior eliminando cuentas nuevas ni revertir el código a una versión que desconozca los tipos después de habilitar el portal.

En Render, el remitente de pruebas de Resend `onboarding@resend.dev` requiere que el destinatario coincida con `N8N_OTP_ALLOWED_EMAIL`. La activación por enlace usa el correo de la cuenta. Una entrega no disponible deja la cuenta pendiente. Conserva la configuración existente de Telegram y n8n.

## Stock, sesiones de caja y estética móvil

La entrega añade tres migraciones, posteriores a la separación de cuentas.

- `2026_12_09_160000_crear_sesiones_de_caja` añade una sesión de caja general con un índice único parcial para permitir una sola apertura y claves foráneas opcionales para pagos, egresos, devoluciones y cierres. Cada sesión admite un solo cierre. Los cierres anteriores conservan sus importes y se muestran como históricos.
- `2026_12_09_161000_planificar_estetica_movil` añade bloques de trabajo, relaciones de integrantes y servicios con claves compuestas, y vincula opcionalmente cada visita con un bloque. Los estados, horas reales e incidencias se registran en el recorrido y las visitas. Las solicitudes anteriores se conservan con su flujo original.

- `2026_12_09_162000_registrar_ejecutores_de_estetica_movil` vincula el profesional que realizó cada servicio con su línea de atención. El vínculo es opcional en registros históricos.

Verificar destino, respaldar, comprobar el archivo y ensayar una restauración separada antes de cada aplicación autorizada. Seguir el procedimiento de separación de cuentas. Aplicar en orden cronológico, comprobar las migraciones y luego desplegar Laravel. El arranque del contenedor realiza comprobaciones y cachés. Las migraciones se ejecutan por separado.

Para actualizar el servicio existente **petdiatria-1**, confirma **Settings → Auto-Deploy → Off** antes de publicar. Con el esquema de Neon verificado y el commit confirmado en `main`, usa **Manual Deploy → Deploy a specific commit**. Conserva la configuración de Docker y las variables del servicio existente. El Blueprint del repositorio declara otro servicio, con almacenamiento persistente y plan de pago.

### Primera operación de caja

Revisar los movimientos sin sesión desde **Caja → Arqueos y cierres → Revisar períodos históricos y pagos fuera de sesión**. Acordar el corte con administración. La primera apertura inicia el control obligatorio del efectivo. El saldo inicial representa solo efectivo físico disponible para ese turno. Los pagos electrónicos pueden registrarse entre turnos. Los movimientos históricos sin sesión se mantienen en la conciliación por período y no se incorporan retroactivamente a la apertura.

1. Antes de confirmar un cierre histórico, consultar el período sin solaparlo con cierres anteriores. Comparar el resumen por método de pago, los egresos y las devoluciones con sus comprobantes. El total histórico calculado es una referencia de conciliación.
2. Mantener el período pendiente si faltan comprobantes o si administración todavía debe autorizarlo. El flujo de apertura permite iniciar una sesión independiente sin asignarle los movimientos pendientes.
3. Al iniciar el turno, contar el efectivo físico que quedará a cargo de esa sesión y registrarlo como monto inicial, incluso si es cero. Los ingresos del turno empiezan con el primer cobro vinculado a la sesión.
4. En el primer arqueo, comprobar por separado el monto de apertura, los cobros por método y las salidas de efectivo. Los movimientos sin sesión seguirán disponibles en la conciliación histórica, con sus fechas e identificadores originales.

### Primera planificación de estética móvil

Activar el rol existente `TRANSPORTE` en la gestión de roles, si está inactivo. Administración puede habilitarlo desde la ficha profesional y mantener el rol habitual en la misma cuenta. Confirmar turnos, servicios habilitados y unidades disponibles. Al crear la primera planificación, las nuevas solicitudes a domicilio utilizan la disponibilidad de los equipos. Recepción establece el tiempo de traslado por bloque y ordena las visitas por el horario confirmado. Las reservas existentes se conservan. La integración de Telegram mantiene la verificación OTP y no añade opciones públicas al bot.

Si falla una migración, comprobar la reversión de la transacción. Si surge un problema después de aplicarla y registrar nuevas operaciones, corregir hacia adelante o restaurar y contrastar en una base separada. Conservar las nuevas sesiones, movimientos, equipos y visitas al preparar cualquier recuperación.
