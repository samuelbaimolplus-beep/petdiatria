---
tipo: evidencia-de-entrega
actualizado: 2026-11-02
origen: plan-aprobado-codigo-y-pruebas-locales
---

# Inventario y catálogos: nueve casos completados

Entrega del 02-11-2026 a las 00:52:17 de Bolivia. Se completaron **CU12, CU19, CU20, CU23, CU24, CU25, CU38, CU39 y CU40 de la lista del usuario**, aprovechando sus módulos existentes. No se desplegó en AWS.

**Resultado:** 162 pruebas y 875 comprobaciones aprobadas, sin omitidas, en PHP 8.3.36. La suite combina pruebas HTTP/SQLite con **15 ensayos PostgreSQL 18.6**, incluidos simultaneidad y compatibilidad de triggers. Navegador Edge local con datos ficticios: flujo principal y rechazo de los nueve casos, consulta restringida de recepción y presentación móvil de 390 px. Esto no acredita la versión desplegada ni un pago externo de PayPal.

## Alcance y trazabilidad

Documento: [[Documento de trabajo]], paginación impresa. Las precisiones aprobadas conservan **precio base en CU20** y **solo catálogo en CU25**; tarifas diferenciadas y RF44 de suscripciones no se declaran completados. Un producto puede ser MEDICO, PETSHOP o AMBOS con una sola existencia. CU38–CU40 originales siguen siendo reportes; aquí se usan los nombres de la lista del usuario con respaldo en los RF de inventario, sin renumerar el original.

| Caso | Referencia | Resultado y comprobación local |
| --- | --- | --- |
| CU12 | §1.7.4, RF15–19/RNF10–12, pp. 16–17; CU12 pp. 88–89 | Alta/edición/ficha, datos médicos, lote obligatorio de medicamento, apertura atómica y clasificación. Navegador registró producto compartido; rechazo de medicamento con apertura sin lote. |
| CU19 | §1.7.7, RF30–33, p. 19; CU19 pp. 96–97 | Precio de compra/venta, destino comercial, stock inicial, estados y búsqueda. Recepción consulta sin precio de compra y no puede crear/editar. Precio negativo rechazado en formulario y cubierto en servidor. |
| CU20 | §1.7.8, RF34–36, pp. 19–20; CU20 pp. 97–99 | Precio base, edición de duración/especie/peso/raza, rechazo de cruces. Navegador conservó duración 35; HTTP comprueba precio histórico de cita/atención y desactivación. Sin tarifas diferenciadas por decisión del usuario. |
| CU23 | §1.7.10, RF40, pp. 20–21; CU23 pp. 101–102 | Proveedor, tipo de productos, NIT normalizado único, estado e historial. Navegador guardó proveedor y rechazó NIT equivalente; NIT histórico sin resolver impide compras nuevas. |
| CU24 | §1.7.10, RF41–42/RNF21–22, pp. 20–21; CU24 pp. 102–103 | Confirmación completa, lotes, total exacto, reintentos y movimientos. Navegador confirmó diez unidades por Bs 55 y rechazó falta de lote. Sin edición de compra confirmada ni egreso automático de caja. |
| CU25 | §1.7.11, RF43, p. 21; CU25 p. 104 | Catálogo con servicios, cantidades, total calculado de asistencias, costo y estado. Guardado/recarga de paquete de tres asistencias y rechazo de servicios repetidos. Suscripciones conservadas; RF44 fuera de alcance. |
| CU38 de la lista | §1.7.4, RF17–19/RNF12, pp. 16–17 | Listado/ficha/corrección de lotes, saldo y vencimientos. Navegador corrigió identificación conservando saldo seis y rechazó desactivar lote con saldo. HTTP cubre ayer/hoy/30/31 días y regularización histórica. |
| CU39 de la lista | §1.7.7, RF31–32, p. 19; §1.7.10 | Entradas/salidas y trazabilidad del Pet Shop. Venta real del carrito local disminuyó de diez a ocho; sobreventa rechazada. Pruebas verifican varios lotes, reenvíos y recibo único. |
| CU40 de la lista | §1.7.4, RF16/RF19/RNF10–11, pp. 16–17 | Consumo clínico y movimientos/ajustes/bajas médicos. Navegador registró consumo y baja; exceso rechazado. Se conserva el cobro clínico de Bs 100 y la autoría del movimiento. |

## Dónde consultar cada tema

- [[02 Requisitos y alcance]]: requisito, equivalencias y límites acordados.
- [[03 Estado del código]]: estado actual frente a cortes históricos.
- [[04 Arquitectura y rutas]]: servicios, rutas y contratos web/API.
- [[05 Modelo de datos]] y [[09 Base de datos y respaldo]]: campos, operaciones, migración y triggers.
- [[06 Flujos y roles]]: permisos y secuencia de negocio.
- [[07 Brechas y verificaciones]] y [[12 Continuidad del chat]]: pendientes, paquete y continuación.

## Pruebas y evidencia

Base anterior: 118 aprobadas, 4 omitidas y 566 comprobaciones. Suite de esta entrega: **162/875, cero omitidas**. Las cuatro pruebas PostgreSQL antes omitidas se ejecutaron ahora junto con once nuevas. El PHP habitual 8.5.12 continúa sin pdo_pgsql; se preparó PHP oficial 8.3.36 aislado en `output/revision9/runtime/`, verificado por SHA-256 según el manifiesto oficial. No se instaló en el sistema ni se incorpora al ZIP. No se probó PHP 8.2 de AWS.

Pruebas: `Codigo app web/tests/Feature/NueveCasosInventarioTest.php`, `NueveMigracionCompatibilidadTest.php`, `NueveConcurrenciaPostgresTest.php` y `OnceConcurrenciaPostgresTest.php` (las tres últimas en la misma carpeta). El worker nuevo es `Codigo app web/tests/Support/InventarioConcurrentWorker.php`. Las pruebas PostgreSQL exigen nombre de base desechable con prefijo `petdiatria_revision11_` y recrean su esquema; no ejecutar contra la base de la clínica. Se usó una instancia local separada en puerto 55439; no se restauró el respaldo histórico.

Concurrencia verificada: dos ventas sobre la última unidad; venta/consumo compartidos; salidas del mismo lote; compra repetida; alta simultánea de lote y NIT; desactivación concurrente de producto/proveedor; venta/cierre; además reservas/bloqueos y cierres/anulación de la etapa anterior. Se instalaron los tres triggers antiguos de compra/venta/consumo en demostración, se aplicó la migración y se comprobó un solo movimiento por operación. Un automatismo desconocido se rechaza antes de cambiar el esquema.

Escenario integrado persistido: compra 10 → venta 2 → consumo 1 → baja 1 = **6 unidades**, tanto en inventario médico como en Pet Shop. Quedan una compra, una venta, un pago, un consumo, un paquete y cuatro movimientos del producto. Compra Bs 55; venta/pago Bs 30; atención conserva Bs 100. Los escenarios de rechazo no añadieron documentos ni existencias. Resultado en `output/revision9/datos-verificados.json`.

Recorridos en `output/revision9/navegador-resultado.json` y `navegador-rechazos.json`: sin errores de JavaScript. Las sesiones ficticias se establecieron con un router temporal de loopback, fuera del código distribuido; no se volvió a probar login/2FA ni se usó la sesión de Edge de la clínica. Presentación móvil y anchos en `output/revision9/movil.json`; tablas extensas permiten desplazamiento horizontal. Capturas principales:

| Evidencia | Archivo dentro de output/revision9/navegador/ |
| --- | --- |
| Producto y consulta de recepción | cu12-cu19-ficha-inicial.png; cu19-consulta-recepcion.png |
| Proveedor y compra confirmada | cu23-proveedor.png; cu24-compra-confirmada.png |
| Venta, consumo y existencia final | cu39-venta-stock-ocho.png; cu40-consumo-clinico.png; cu40-ficha-seis.png |
| Lote y paquete | cu38-lote-historial.png; cu25-paquete.png |
| Servicio y rechazo de cruce | cu20-servicio-duracion.png; cu20-rechazo-cruce.png |
| Rechazos restantes | cu12-rechazo-lote.png; cu19-rechazo-precio.png; cu23-rechazo-nit.png; cu24-rechazo-lote.png; cu38-rechazo-saldo.png; cu39-rechazo-stock.png; cu40-rechazo-consumo.png; cu25-rechazo-repetido.png |
| Móvil | producto-movil.png; lote-movil.png; petshop-movil.png; paquetes-movil.png; servicios-movil.png; proveedores-movil.png; compra-movil.png; compra-formulario-movil.png; consumo-movil.png |

Se conservan también diagnósticos de intentos anteriores fallidos; sus archivos `fallo*` no son evidencia final. La corrección del campo de cantidad decimal de compras y de las rutas ausentes del Pet Shop surgió de esos recorridos.

Rendimiento final: diez búsquedas HTTP locales con 500 productos, 1.000 lotes y 10.000 movimientos adicionales; mínimo **318 ms**, mediana **332 ms**, máximo **566 ms**. Es medición HTTP/SQLite en loopback sin tiempo de renderizado; no se extrapola a AWS. Datos en `output/revision9/rendimiento.json`.

Formato y sintaxis: 50 archivos PHP sin errores. Compilación Vite, vistas y rutas comprobadas. Vite mantiene un aviso por fragmento JS superior a 500 kB; la compilación terminó correctamente. Resultados en `suite-final.txt`, `sintaxis.json`, `compilacion-final.txt` y `rutas.json` dentro de `output/revision9/`.

## Entrega, aplicación y límites

Paquete acumulativo: [[CodigoAppWebZip/CodigoAppWeb_2026-11-02_00-52-17_Bolivia.zip]]. Raíz Laravel, extensiones AWS, migración, pruebas, SQL auxiliar corregido y compilados. Evidencia local, bases, perfil Edge, servidor, runtime PHP y scripts auxiliares quedan fuera del paquete, junto con dependencias locales, secretos, .env, logs, sesiones y cachés.

La migración nueva es `Codigo app web/database/migrations/2026_11_02_000000_completar_catalogos_inventario.php`. El despliegue existente incluye `.ebextensions/03_migrate.config` con migrate --force: un futuro despliegue autorizado intentará aplicarla. Revisar primero respaldo, versión y automatismos del destino. El down técnico no reinstala triggers que duplican stock; no sustituye un procedimiento de recuperación con respaldo.

Históricos pendientes de clasificación, NIT/lotes conflictivos, stock sin lote y saldos negativos permanecen visibles para revisión; no se inventaron costos ni se fusionaron registros. Las correcciones se justifican y auditan. Consultar las reglas en [[05 Modelo de datos]] y [[06 Flujos y roles]].

Fuera de esta aceptación: tarifas diferenciadas de CU20; RF44 de suscripciones; pagos PayPal de productos; devoluciones automáticas; configuración/verificación de AWS y transacción externa PayPal. Se conservan los pendientes anteriores ajenos a estos nueve casos. Ningún resultado local demuestra que petdiatria.lat ya tenga este paquete.
