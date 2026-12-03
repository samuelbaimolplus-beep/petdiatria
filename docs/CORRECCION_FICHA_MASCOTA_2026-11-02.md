# Corrección de la ficha de mascota

## Error 500 en ficha de mascota e historial de servicios (02-11-2026)

El usuario mostró en `https://petdiatria.lat/mascotas/1` una captura de `RelationNotFoundException`: se intentaba cargar `citas.servicio`, relación inexistente en Cita. La captura usa el namespace anterior `App\Models`; no acredita la versión desplegada actual.

La reproducción HTTP local con citas confirmó el mismo error. En `Codigo app web/app/Modulos/ClientesMascotas/Http/Controllers/Web/ClienteWebController.php`, `showMascota` conserva `citas.detalles.servicio`, elimina la relación inexistente y carga los profesionales y sus personas para citas y atenciones. No se añade una relación ficticia ni se modifica la base.

En `Codigo app web/resources/views/clientes/mascota.blade.php`, una cita sin detalles muestra «Servicio no registrado» y «Sin categoría»; el historial de servicios se identifica como CU07 y el expediente como CU08 de la lista del usuario. Los estados usan la propiedad `value` del componente existente.

Prueba nueva: `Codigo app web/tests/Feature/FichaMascotaHistorialTest.php`. Verifica ficha vacía, cita con servicio y estado persistidos, y consulta desde recepción de una cita sin detalles. Los tres escenarios pasan. Suite actual: **151 aprobadas, 809 comprobaciones y 15 omitidas de PostgreSQL**, sobre 166 descubiertas, PHP 8.3.36 y SQLite en memoria. Evidencia en `output/ficha-mascota/pruebas.txt` y `pruebas.xml`. Sintaxis y estilo de los PHP modificados aprobados. Se reutilizan recursos compilados: no cambió CSS/JavaScript.

Esto corrige la apertura local y la presentación de esa ficha; no certifica el cumplimiento integral del CU07 contra el documento. No se repitió navegador ni PostgreSQL ni se modificó AWS. Para comprobar la corrección en el dominio debe desplegarse el código corregido con autorización y repetirse Clientes y Mascotas → propietario → Ver Ficha Completa → Historial de Servicios (CU07).
