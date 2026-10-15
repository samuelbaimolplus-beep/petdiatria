# Instalar Petdiatria en Windows

El instalador levanta Laravel con Docker Compose y Laravel Sail. La aplicación usa el PostgreSQL ya instalado en Windows: base `petdiatria`, puerto `5432`. No crea otra instancia de PostgreSQL. La web queda en el puerto `8000`.

## Primera instalación

1. Abre PowerShell como administrador en la raíz del proyecto.
2. Ejecuta:

```powershell
Set-ExecutionPolicy -Scope Process Bypass
.\instalar.ps1
```

El instalador prepara Git, Docker Desktop y WSL/Ubuntu si hacen falta. Si instala herramientas o WSL solicita reiniciar Windows, reinicia, abre Docker Desktop, espera a que el motor esté listo y continúa desde una PowerShell nueva:

```powershell
.\instalar.ps1 -SkipTools
```

Activa la integración de Ubuntu en **Docker Desktop > Settings > Resources > WSL Integration**. Si `.env` no tiene una contraseña PostgreSQL configurada, el instalador la solicita sin mostrarla en pantalla.

El instalador instala dependencias, genera `APP_KEY` solo si falta, compila el frontend, comprueba la conexión PostgreSQL, aplica migraciones y solo ejecuta seeders si no encuentra usuarios, personas ni pacientes.

Abre <http://localhost:8000>. En DBeaver, la base sigue disponible en `127.0.0.1:5432`, base `petdiatria`, esquema `public`.

## PostgreSQL del host

El archivo `.env` usa `DB_HOST=host.docker.internal` porque Laravel se ejecuta dentro de Docker. La conexión llega al puerto `5432` del PostgreSQL de Windows. DBeaver sigue conectándose desde Windows a `127.0.0.1:5432`.

PostgreSQL debe aceptar conexiones desde Docker Desktop. Si `db:show` falla aunque la conexión desde Windows funcione, revisa que PostgreSQL escuche en una interfaz accesible desde Docker Desktop y que `pg_hba.conf` permita ese origen para el usuario de la aplicación. No cambies el puerto ni apuntes a otra base para corregir ese error.

## Uso diario

Desde la raíz del proyecto:

```powershell
.\iniciar.cmd
```

Para detener el contenedor web sin borrar datos:

```powershell
.\detener.cmd
```

No ejecutes `docker compose down -v`: eliminaría volúmenes de Docker si se agregan en el futuro.
