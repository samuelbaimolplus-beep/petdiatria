# Asistente de voz: cobertura local

Fecha: 23-11-2026. Origen: ampliación solicitada por el usuario sobre el código editable. Esta guía describe implementación y pruebas locales; no acredita despliegue ni funcionamiento en AWS.

## Navegación y sinónimos

El vocabulario determinista de `app/Services/VoiceVocabulary.php` cubre los 40 destinos siguientes. Se puede decir el nombre corto, «abre…», «ve a…» o una frase que contenga un nombre inequívoco. Los destinos se cotejan en el servidor con los permisos de la cuenta; una coincidencia no concede acceso. Roles y permisos abre la pestaña correspondiente de Usuarios.

| Área | Destinos y palabras útiles |
| --- | --- |
| Inicio | inicio, panel principal, resumen |
| Agenda | agenda, citas, calendario; disponibilidad, horarios disponibles |
| Clientes | clientes, mascotas, propietarios, pacientes |
| Atención | atenciones, consultas, atención |
| Clínica | historial, historia clínica; cirugías, quirófano; internación, hospitalización |
| Personal | profesionales, veterinarios, personal médico |
| Domicilio | domicilios, visitas, traslados; unidades móviles, vehículos, transporte |
| Avisos | recordatorios; notificaciones |
| Caja | caja, cobros, ingresos, pagos, movimientos de caja; nuevo cobro; cierre de caja, arqueo; cargos; deudas; PayPal |
| Inventario | inventario, medicamentos, insumos, productos veterinarios; alertas de inventario, stock bajo; lotes, vencimientos, productos próximos a vencer; movimientos médicos, movimientos de inventario |
| Tienda | pet shop, petshop, tienda, productos; movimientos del pet shop; ventas, historial de ventas |
| Compras | compras; proveedores |
| Catálogos | servicios, tarifas; paquetes, combos, ofertas; especies, razas |
| Informes | reportes, informes, estadísticas; vacunaciones, vacunas; pacientes atendidos |
| Administración | usuarios, roles, permisos; accesos; auditoría, bitácora; configuración, ajustes; plantillas |
| Cuenta | mi perfil, mi cuenta, seguridad de mi cuenta |

## Acciones por pantalla

- «Qué puedo decir aquí»: ayuda con formularios, campos y opciones de filtro que realmente están visibles. También hay un botón para obtenerla.
- «Atrás», «vuelve», «regresa», «retrocede»: historial de navegación del navegador.
- «Agenda de hoy», «citas de mañana», «movimientos de caja de hoy», «atenciones en curso»: abre el módulo y aplica los controles GET disponibles. Hoy/mañana/ayer, esta semana/este mes y «desde AAAA-MM-DD hasta AAAA-MM-DD» se calculan en el servidor. Una pantalla con fecha única no acepta silenciosamente un rango.
- «Solo pendientes», «filtra por efectivo», «todos los estados», «quitar filtros»: selecciona opciones existentes en los filtros GET, sin tocar formularios de edición. Efectivo usa el identificador real de la opción de pago, no un identificador supuesto.
- «Productos con stock bajo»: abre Alertas. «Productos próximos a vencer»: abre lotes y selecciona POR_VENCER (hoy a 30 días, según la pantalla).
- «Busca [nombre]», «abre ficha de [nombre]», «abre historial de Luna», «abre vacunas de Luna»: usa el buscador autorizado; historial/vacunas limita los resultados a mascotas con el enlace correspondiente. Abre una coincidencia única; muestra hasta cinco y permite «abre el segundo resultado». «Sus vacunas» usa el acceso o pestaña existente de la mascota abierta.
- «Nueva consulta», «nueva estética», «nueva visita», «nueva mascota», «nuevo servicio», «nueva compra», «nuevo recordatorio», «nuevo medicamento/insumo», «nuevo producto», «nuevo paquete/combo»: abre los formularios dedicados autorizados. La consulta exige escritura clínica.
- «Nueva cita», «nuevo cliente/usuario/rol/profesional», «nueva cirugía/internación», «nuevo proveedor/lote/vehículo/unidad/especie/raza/bloqueo/egreso»: navega a su pantalla y busca un control de creación visible, o enfoca el formulario de alta que ya esté visible. Si no hay un control inequívoco, explica que debe elegirse en pantalla.
- «Siguiente campo», «campo anterior»: recorre campos visibles y habilitados. Conserva el último campo aunque se pulse Escuchar entre órdenes.
- «En observaciones escribe [texto]», «en precio base escribe 10»: identifica un campo por su nombre o etiqueta, emite input/change y deja revisar el valor. Selectores aceptan el texto o valor exacto de una opción real; casillas aceptan sí/no. Excluye contraseñas, archivos, campos ocultos y de solo lectura. Campos ambiguos requieren elegir/enfocar el formulario.
- «Revisa qué falta»: enumera errores de validación del navegador. El servidor conserva su validación definitiva.
- «Guarda el formulario»: comprueba un formulario visible único o enfocado y pide **Confirmar guardado**. No envía hasta pulsarlo; conserva los eventos de envío existentes. Cancelar, anular, eliminar, cobrar, vender, cerrar caja y dar de alta usan su confirmación propia en pantalla.

## Reportes y prioridad de descarga

«Busca los reportes» conserva su significado de navegación. «Descárgame reportes», «descárgame todos los reportes» y «exporta todos los informes» solicitan **todas las fuentes autorizadas**, independientemente del módulo o fuente abierta. Con Super Admin son 23 fuentes; otra cuenta recibe únicamente su catálogo permitido. El lote usa las columnas iniciales disponibles de cada fuente y no arrastra filtros de otra fuente. Son archivos separados, no un ZIP.

«Descárgame reporte de citas/ventas/vacunas/inventario/caja/auditoría en CSV» descarga solo la fuente identificada. Una fuente explícita desconocida o no disponible no se transforma en una descarga general. PDF es el predeterminado por su lectura e impresión; Excel→XLSX y Word→DOCX. También se respetan las extensiones ofrecidas por la instalación (CSV, TSV, JSON, HTML, TXT, XML, XLS, ODS, PNG/JPG cuando disponibles). Un formato explícito no admitido pide corrección.

El navegador puede pedir permiso para varias descargas. Se informa cuántos archivos se generaron, cuáles quedaron en segundo plano y cuáles fallaron. El lote evita consultas de vista previa redundantes. Los límites de filas, tamaño y cola son los del exportador existente: puede ser necesario acotar fuentes grandes y tener un trabajador de la cola `reportes`. No se afirma que un archivo en cola ya se haya descargado.

En el diseñador: «ventas de este mes», «compara con el mes pasado», «agrupa por semana/mes/día», «gráfico de barras/líneas/área/circular/dona», «solo pendientes» y «filtra por efectivo» usan los campos autorizados de la fuente. Se incorporó Ventas del Pet Shop como fuente real. La semana comienza el lunes; «mes pasado» compara con el mes calendario completo. Agrupar/gráfico usa conteo por defecto y la fecha disponible de la fuente. Los detalles de un grupo semanal/mensual conservan todo su rango. La agrupación y comparación se conservan también en exportaciones en cola.

## Respuestas habladas de citas (23-11-2026)

Preguntas que responden directamente en el panel, sin navegar:

Corrección por la prueba local del usuario: su navegador transcribió «dime que citas tengo», omitiendo «hoy». Esa variante y «dime mis citas» ahora consultan hoy, con fecha explícita en la respuesta. Las preguntas de lectura no reconocidas piden aclaración en lugar de abrir la agenda; «abre citas» conserva la navegación. Se reprodujo la variante observada tanto por HTTP como en el navegador con datos ficticios.

- «Dime qué citas tengo hoy», «léeme las citas de hoy» o «qué citas tengo para hoy»: día de Bolivia, paciente, hora, servicios y estado. Se leen hasta cinco citas por bloque; «siguientes citas» continúa, con orden estable por hora e identificador.
- «Dime la última cita del paciente 6274» o «dime la última cita del paciente con seis dos setenta y cuatro»: día de la semana, fecha, hora y servicios de la cita pasada más reciente de ese identificador exacto. También admite dígitos separados y «seis mil doscientos setenta y cuatro». No busca coincidencias de nombre ni usa el número como identificador de cita.

`app/Services/VoiceAppointmentQueryService.php` reconoce estas consultas antes del intérprete general y consulta la base internamente; no usa OpenAI para interpretar la pregunta ni redactar la respuesta. La auditoría registra la intención, sin nombres, identificadores ni texto de la respuesta. El servidor requiere acceso al módulo de citas. Para VETERINARIO/SPA/ESTETICO sin rol de administración/recepción, la consulta hablada se limita a citas asignadas a su `id_persona`; sin una ficha vinculada no se amplía a otras agendas. Administración/recepción y cuentas con permiso explícito de agenda conservan el ámbito operativo compartido. Este alcance profesional es propio de estas nuevas preguntas; no modifica la pantalla de agenda compartida existente.

Las fechas de citas son horas locales sin zona, como las capturadas por los formularios. Se delimitan y pronuncian explícitamente en `America/La_Paz`, aunque PHP ejecute en UTC. «Última» excluye citas futuras; conserva cancelaciones e inasistencias y las explica. Los servicios de la cita se anuncian como **programados**. Solo se anuncian «servicios registrados en atención terminada» si hay registros en `atencion_servicios`, ligados al mismo paciente y cita, en una atención FINALIZADA/COMPLETADA, y la cuenta puede consultar atenciones. Una cita marcada completada por sí sola no prueba su realización. Si faltan datos, permisos de atención, citas pasadas o un identificador válido, la respuesta lo indica sin inventarlos.

La respuesta queda en el texto accesible del panel y se envía directamente a la síntesis del navegador si **Leer respuesta** está activado y el panel sigue abierto. Se conserva el idioma elegido. La lectura se divide en fragmentos breves; **Detener lectura**, desactivar **Leer respuesta**, cerrar el panel o iniciar otra escucha cancelan la cola. Cerrar impide que una respuesta tardía vuelva a hablar.

Verificación: `tests/Feature/VoiceAppointmentQueryTest.php` comprueba reconocimiento, números, límite del día en Bolivia con reloj UTC, servicios/estados, última cita exacta frente a otra mascota del mismo nombre y frente a citas futuras, agenda por rol, ausencia de ficha/permisos, continuación y acceso a los servicios de atención. Con una clave ficticia y bloqueo de llamadas externas se comprobó que no se contacta con OpenAI.

Edge local con datos ficticios comprobó las dos preguntas sin navegación, continuación de seis citas, entrega de fragmentos a la síntesis, idioma es-BO, detener, silenciar y conservar el texto. Evidencia: `tmp/voz-integral/resultado-citas-habladas.json` en la bóveda. El navegador de prueba ofreció la API de síntesis pero **cero voces instaladas**: se comprobó su invocación mediante un sustituto de prueba; no se verificó sonido físico ni el reconocimiento del micrófono. Pendientes voces/audio y transcripción de estas frases en el equipo del usuario, PostgreSQL y AWS. Sin ZIP ni despliegue; posterior al paquete de las 23:24.

## Interpretación flexible, sinónimos y autocorrecciones (24-11-2026)

1. **Lectura de frase completa frente a capturas locales prematuras:**
   Un comando con autocorrección hablada como «abre clientes… perdón, mascotas» o «abre citas... perdón, agenda de hoy» no es fragmentado ni interceptado por el prefijo inicial («clientes»). Se evalúa la frase entera y se resuelve la intención rectificada final («mascotas» -> `clientes.index`). La navegación solo procede si la cuenta tiene permiso explícito para dicho módulo (403 Forbidden si carece de él).
2. **Distinción entre ver agenda y leer citas:**
   - «Muéstrame dónde están los turnos de hoy» (o «ver turnos de hoy», «llévame a la agenda de hoy»): intención de **navegación** a `citas.index` con rango de fecha `hoy` (`America/La_Paz`), verificando el permiso de citas; no emite lectura en voz alta.
   - «Dime qué turnos tengo hoy» o «cuéntame qué turnos hay hoy»: intención de **lectura de datos** en voz alta (`consultar_citas` -> `responder`), ejecutada internamente por `app/Services/VoiceAppointmentQueryService.php` respetando el ámbito (agenda propia para profesionales; agenda clínica para recepción/administración), sin enviar citas a OpenAI.
3. **Desambiguación de vacunas:**
   «Quiero ver las vacunas» (o «abre vacunas», «ver vacunas») sin contexto de paciente ni reporte explícito responde pidiendo precisión: «¿Quieres el reporte de vacunaciones o las vacunas de una mascota? Para una mascota, indica su ficha: «abre vacunas de Luna».». Con contexto explícito («abre vacunas de Luna» o «reporte de vacunaciones»), busca la ficha de la mascota o navega al reporte.
4. **Resiliencia y fallback seguro sin IA:**
   Si `OPENAI_API_KEY` no está configurada o si la llamada a la API falla (error 500, timeout), `app/Services/VoiceVocabulary.php::resolverCorreccionSegura` resuelve localmente aquellas correcciones cuya parte final es inequívoca. Si la corrección es ambigua, desconocida o contradictoria, pide aclaración (`aclarar`) sin tomar acciones imprevistas.
5. **Privacidad y minimización de datos:**
   A OpenAI únicamente se envían nombres de módulos autorizados, formularios, alias, fuentes de reportes y contexto de pantalla actual; nunca se transmiten esquemas internos de base de datos, joins ni datos privados de pacientes.
6. **Guardado protegido:**
   «Guarda el formulario» activa `guardar_formulario`, el cual requiere confirmación física del usuario en el botón en pantalla; nunca envía el formulario automáticamente.

## Evidencia

- `tests/Feature/VoiceCoverageTest.php`: destinos de navegación, descarga general frente a fuente actual, formato/fuente explícitos, permisos, fechas relativas, formularios, comparación mensual completa y consulta/exportación semanal con filas reales ficticias.
- `tests/Feature/VoiceAppointmentQueryTest.php`: reconocimiento de preguntas habladas de citas de hoy y última cita por identificador, ámbito por rol profesional frente a recepción, fechas en Bolivia y desambiguación.
- `tests/Feature/VoiceFlexibleInterpretationTest.php`: 13 pruebas específicas de autocorrecciones («abre clientes… perdón, mascotas»), permisos 403, resolución segura sin IA, desambiguación de vacunas sin contexto, distinción entre navegación a turnos de hoy y lectura hablada, simulación de respuestas OpenAI (`Http::fake()`), manejo de fallas 500 de API, confirmación de guardado y minimización de carga a OpenAI.
- Suite local de voz: **32 pruebas aprobadas y 482 comprobaciones**.
- Suite completa del sistema: **238 pruebas aprobadas, 2032 comprobaciones y 16 omitidas** (concurrencia PostgreSQL documentada). Cero regresiones en el sistema.
- Vite compilado. Sigue el aviso de tamaño de recursos del modelo de voz; no bloqueó la compilación.
- Pendientes: micrófono físico en navegador con HTTPS, prueba real con OpenAI en nube (requiere configurar `OPENAI_API_KEY` en AWS Elastic Beanstalk si se desea), y comprobación en AWS. No se generó paquete ZIP ni se realizó despliegue.
