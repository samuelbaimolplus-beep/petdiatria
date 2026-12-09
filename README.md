# Código de la app web

Para desplegar esta versión IMP01 con **Render y Neon**, sigue [la guía de despliegue](docs/DESPLIEGUE_RENDER_NEON.md). La configuración de producción está en [.env.render.example](.env.render.example) y [render.yaml](render.yaml).

La rama `main` sirve para desarrollo local y producción. Consulta [LEEME_LOCAL.md](LEEME_LOCAL.md) para iniciar Laravel y Vite con tu PostgreSQL local y [DESPLIEGUE_RENDER_NEON.md](docs/DESPLIEGUE_RENDER_NEON.md) para desplegar o actualizar Render.

El repositorio incluye los datos ficticios en [database/respaldos/petdiatria-demo.backup](database/respaldos/petdiatria-demo.backup). Para instalar en otra computadora y restaurarlos, sigue la sección **Instalar desde GitHub con los datos de prueba** de [LEEME_LOCAL.md](LEEME_LOCAL.md). La configuración privada `.env`, las dependencias y los datos físicos de PostgreSQL permanecen fuera del repositorio.

Esta carpeta es la **copia editable** de la aplicación Laravel de La Petdiatria. Fue extraída de `90 Fuentes/Aplicacion-ciclo-3.zip` el 30-10-2026. Cuando pidas modificar el sistema, indica que se trabaje aquí.

Puntos de entrada: `routes/web.php` (pantallas), `routes/api.php` (API), `app/Modulos/` (paquetes funcionales: modelos, controladores web/API, recursos y servicios), `app/Modulos/*/Models/` (datos), `resources/views/` (vistas), `database/migrations/` (esquema), `tests/` (pruebas).

El ZIP original es una copia de referencia. Las notas de la bóveda empiezan en [[00 Inicio]].

Para estructura y estado del respaldo, consulta [[05 Modelo de datos]] y [[09 Base de datos y respaldo]] antes de cambiar la base de datos.

Para cambios posteriores al ZIP: [[11 Ruta de correcciones]] · [[07 Brechas y verificaciones]] · [[04 Arquitectura y rutas]].

Organización solicitada en diez paquetes: [mapa y archivos](docs/ORGANIZACION_PAQUETES.md).
