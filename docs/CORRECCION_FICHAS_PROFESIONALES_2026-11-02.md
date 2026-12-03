# Corrección de fichas profesionales

## Fichas de profesionales con cuenta vinculada (02-11-2026)

El usuario informó que no podía abrir las fichas de Pedro y Sofía desde el icono del ojo del listado de Profesionales. La captura muestra que ambos tienen una cuenta de acceso vinculada. Se reprodujo localmente con datos ficticios equivalentes: `Undefined variable $currentUser` en `Codigo app web/resources/views/profesionales/show.blade.php`, en el bloque de gestión de la cuenta vinculada. La variable se usaba en la vista, pero no se enviaba desde el controlador. El bloque no se ejecuta para un profesional sin cuenta, lo que explica la diferencia entre fichas.

**Corrección:** `Codigo app web/app/Modulos/ServiciosProfesionales/Http/Controllers/Web/ProfesionalWebController.php`, método `show`, envía el usuario autenticado como `currentUser` al renderizar `profesionales.show`. Se conservan los permisos, las relaciones y las rutas. No se modifican cuentas, roles, profesionales ni esquema. La consulta no realiza ninguna eliminación.

**Verificación HTTP:** `Codigo app web/tests/Feature/FichaProfesionalTest.php`, cuatro pruebas: superadministración consulta profesionales con cuentas de estética/veterinaria; administración y recepción consultan sin botón de eliminación; ficha sin cuenta sigue abriendo; la ficha del usuario actual no ofrece eliminar su propia cuenta. Antes de corregir se reprodujeron tres fallos por la variable no definida. Después, suite completa: **161 aprobadas / 868 comprobaciones y 15 omitidas de PostgreSQL**, sobre 176 descubiertas, PHP8.3.36 y SQLite en memoria. No se atribuye a esta entrega ejecución PostgreSQL. Sintaxis y Pint aprobados. No se recompilan CSS/JS: esta reparación solo modifica el envío de datos PHP; se incluyen los compilados de la entrega anterior.

**Verificación en navegador:** Edge aislado y copia ficticia local, sin la sesión ni la base de la clínica. Se pulsó el ojo desde el listado para `pedro_prueba` y `sofia_prueba`; ambas fichas abrieron y mostraron sus cuentas. Recepción consulta sin acción de eliminación; móvil390 sin desbordamiento horizontal. Cero errores JavaScript. Evidencia en `output/fichas-profesionales/`: `antes.txt`, `pruebas.txt`, `pruebas.xml`, `navegador.json`, `pedro_prueba.png`, `sofia_prueba.png` y `movil.png`. Los auxiliares y datos ficticios no se incluyen en el paquete.

**Estado:** corregido y verificado localmente. No desplegado ni comprobado con las fichas reales de Pedro/Sofía en AWS. Para verificar allí tras un despliegue autorizado: Profesionales → ojo de la fila de Pedro o Sofía → ficha con datos y cuenta de acceso.

Esta reparación no modifica los estados de atención ni las validaciones pendientes del CU33 mencionadas anteriormente; sus pendientes se conservan. Tampoco certifica íntegramente el CU27: repara el fallo concreto de consulta de ficha.
