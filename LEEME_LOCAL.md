# Ejecutar en local

Desde `main`, conserva tu `.env` y la instancia PostgreSQL de trabajo. En la instalación actual con Docker, Laravel se conecta a `127.0.0.1:5443` y usa `petdiatria_recuperacion_20261208_143444`.

Con PostgreSQL ya iniciado, ejecuta desde la raíz del proyecto en dos terminales:

```sh
php artisan serve --host=127.0.0.1 --port=8000
```

```sh
npm run dev
```

Abre http://127.0.0.1:8000. Para usar recursos compilados, ejecuta `npm run build` y sirve Laravel sin el proceso de Vite. Tras actualizar dependencias en `main`, usa `composer install` y `npm ci` según corresponda. Si hay migraciones nuevas, confirma la conexión con `php artisan migrate:status` y respalda la base local antes de aplicar `php artisan migrate`.

Conserva el workflow, las credenciales y la URL local en tu instalación de n8n. Los archivos de trabajo permanecen en `storage/app` y, en la instalación actual, las sesiones y el caché usan `storage/framework`. El programador de Render se ejecuta dentro de su contenedor. Si usas `php artisan schedule:work` en local, se rige por el `.env` local.

En Windows, abre `INICIAR_LOCAL.cmd` y entra a http://127.0.0.1:8000.
También puedes ejecutar `powershell -ExecutionPolicy Bypass -File .\iniciar-local.ps1`.
Usa `-Puerto 8001` si el puerto 8000 está ocupado.

## Instalar desde GitHub con los datos de prueba

El repositorio incluye `database/respaldos/petdiatria-demo.backup`, exportado el 03/12/2026 con PostgreSQL 18. Contiene el esquema y los datos ficticios para facilitar la migración: 15 usuarios, 15 mascotas, 31 citas, 21 atenciones, 6 ventas y 3 suscripciones. Conserva las cuentas y contraseñas de esos usuarios. Se omiten sesiones, caché, colas y tokens de recuperación de contraseñas.

Requisitos: PostgreSQL 18, PHP 8.2 o posterior con PDO PostgreSQL, GD, ZIP, XML, mbstring e intl; Composer y Node.js compatible con Vite 7. En una copia recién clonada, ejecuta desde la raíz del proyecto:

```powershell
Copy-Item .env.example .env
$env:PHP_INI_SCAN_DIR = (Resolve-Path storage/php-qa-conf).Path
composer install
php artisan key:generate

& 'C:/Program Files/PostgreSQL/18/bin/initdb.exe' -D storage/pgsql-local -U postgres -A trust --encoding=UTF8 --locale=C
& 'C:/Program Files/PostgreSQL/18/bin/pg_ctl.exe' -D storage/pgsql-local -l storage/pgsql-local.log -o '-h 127.0.0.1 -p 5443' -w start
& 'C:/Program Files/PostgreSQL/18/bin/createdb.exe' -h 127.0.0.1 -p 5443 -U postgres petdiatria_local
& 'C:/Program Files/PostgreSQL/18/bin/pg_restore.exe' -h 127.0.0.1 -p 5443 -U postgres --no-owner --no-privileges --single-transaction --exit-on-error -d petdiatria_local database/respaldos/petdiatria-demo.backup

php artisan migrate
php artisan storage:link
npm.cmd ci
npm.cmd run build
.\INICIAR_LOCAL.cmd
```

Estos pasos usan `petdiatria_local`, como indica `.env.example`. Restaura siempre en una base vacía; para otro servidor, ajusta host, puerto, nombre y credenciales tanto en `.env` como en los comandos de PostgreSQL. No es necesario copiar `.env` ni la carpeta de datos físicos de otra computadora.

SHA-256 del respaldo: `8c019d8a5976320b59300de2feacaedc7915d699f99c1a5fe71beea37d027c6e`.

## Configuración de la copia original

La aplicación usa **`veterinaria_backup_c4`**, restaurada desde `C:/Users/Samuel/Downloads/VeterinariaC4.backup` (respaldo del 22/11/2026). Tu usuario **Samuel** está activo y conserva su contraseña del respaldo.
Datos comprobados: 15 usuarios, 32 personas, 15 mascotas, 30 citas, 20 atenciones, 6 ventas y 3 suscripciones.
La base de demostración `petdiatria_local` permanece separada de las pruebas.
PostgreSQL 18 escucha solo en `127.0.0.1:5443`; su directorio es `storage/pgsql-local`.
El acceso sin contraseña está limitado a esta instancia de desarrollo en esta computadora.

El servidor se detiene con Ctrl+C. Para detener también la base:

```powershell
& 'C:/Program Files/PostgreSQL/18/bin/pg_ctl.exe' -D storage/pgsql-local -m fast -w stop
```

## Preparar otra copia

Requisitos: PHP 8.2 o posterior con PDO PostgreSQL, GD, ZIP, XML, mbstring e intl; Composer; Node.js compatible con Vite 7; PostgreSQL 18.
El lanzador carga ZIP mediante `storage/php-qa-conf/zip.ini` sin modificar la instalación global de PHP.

```powershell
$env:PHP_INI_SCAN_DIR = (Resolve-Path storage/php-qa-conf).Path
composer install
npm.cmd ci
npm.cmd run build
```

Para conservar los datos del respaldo, usa la configuración `.env` de esta copia y su `APP_KEY` existente. En una instalación nueva de PostgreSQL, prepara la instancia y restaura el respaldo en una base vacía:

```powershell
& 'C:/Program Files/PostgreSQL/18/bin/initdb.exe' -D storage/pgsql-local -U postgres -A trust --encoding=UTF8 --locale=C
& 'C:/Program Files/PostgreSQL/18/bin/pg_ctl.exe' -D storage/pgsql-local -l storage/pgsql-local.log -o '-h 127.0.0.1 -p 5443' -w start
& 'C:/Program Files/PostgreSQL/18/bin/createdb.exe' -h 127.0.0.1 -p 5443 -U postgres veterinaria_backup_c4
& 'C:/Program Files/PostgreSQL/18/bin/pg_restore.exe' -h 127.0.0.1 -p 5443 -U postgres --no-owner --no-privileges --single-transaction --exit-on-error -d veterinaria_backup_c4 'C:/Users/Samuel/Downloads/VeterinariaC4.backup'
php artisan migrate
```

No ejecutes `db:seed` ni `migrate:fresh` sobre la base restaurada. El archivo `.env.example` corresponde a una instalación de demostración; la configuración activa está en `.env`.
El lanzador habitual no reinstala, no borra y no vuelve a sembrar la base.
La configuración y base de demostración anteriores al cambio se guardaron en `storage/app/respaldo-restauracion/`. El archivo `VeterinariaC4.backup` original se conserva intacto.

El lanzador también activa OPcache mediante `storage/php-qa-conf/rendimiento.ini`. PHP comprueba los cambios de archivos en cada petición. Reinicia el servidor si cambias la configuración `.ini`.
Las lecturas de roles y permisos se reutilizan durante una sola petición y se invalidan si se modifican permisos o asignaciones. No se guardan entre peticiones.

## Verificación

```powershell
$env:PHP_INI_SCAN_DIR = (Resolve-Path storage/php-qa-conf).Path
php vendor/bin/phpunit -c phpunit.local.xml
npm.cmd run build
```

El perfil habitual `phpunit.xml` usa SQLite en memoria y requiere `pdo_sqlite`. Los perfiles `phpunit.local.xml` y `phpunit.pgsql.xml` usan exclusivamente PostgreSQL en `127.0.0.1:5443`, base descartable `petdiatria_test`, con el rol `petdiatria_test_runner`. Guarda las credenciales exclusivas de ese rol en `.env.testing`, que Git ignora. El rol debe carecer de permisos administrativos, membresías y acceso a las bases de trabajo.

El arranque de PHPUnit alinea las variables de entorno antes de cargar Laravel. Las pruebas y los comandos destructivos verifican el destino de la conexión SQL. Las bases operativas requieren migraciones incrementales.
El correo local se escribe en `storage/logs/laravel.log`.
Los comandos básicos de voz funcionan sin clave externa; la interpretación avanzada y la transcripción de servidor requieren configurar `OPENAI_API_KEY`.
El reconocimiento de audio necesita permiso del micrófono. PayPal requiere sus credenciales sandbox y acceso a Internet.

## Integración del ZIP del 24 de noviembre

Comparación revisada el 04/12/2026: el ZIP se contrastó con esta copia editable, que ya contiene la integración del 25/11. Se conservaron el filtro de profesionales por especie y servicio, el ingreso en espera con inicio manual, las mejoras de permisos, el portal y las suscripciones. Se incorporaron del ZIP la indicación de duración al programar una visita, la moneda Bs. en el listado y la carga compartida de sus atenciones para evitar consultas repetidas. El respaldo de datos de prueba se conserva.

Se incorporaron el diseñador de reportes y formatos de exportación, el asistente de voz, la disponibilidad de horarios, la duración general por especie, las validaciones de documentos duplicados y los controles de descuentos e importes.
Se conservaron suscripciones, portal y permisos operativos de domicilios. Se excluyó la migración que eliminaba la tabla de suscripciones.
Los originales de los archivos comparados y la configuración anterior están en `storage/app/comparacion-2026-11-24/originales`; esa carpeta es privada y no debe publicarse.

Verificado el 25/11/2026: compilación de Vite y requisitos PHP correctos; suite PostgreSQL con 264 pruebas aprobadas, 2821 aserciones y 16 omitidas. Las omitidas requieren una base desechable adicional con el prefijo exigido por las pruebas de concurrencia. Se comprobó el acceso por HTTP con la cuenta de demostración. La captura real de micrófono depende del navegador y de su permiso y no se probó con audio real.
