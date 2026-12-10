# Fase QA de lectura original Ventas — 10 de diciembre de 2026

**No autoriza corte ni altera el dashboard productivo.** La lista BI_Ventas y su flujo permanecen intactos.

## Hallazgos verificados con copias delegadas

- Ventas 2026.xlsx, 10/12/2026 18:01 UTC: 712 filas en DASHBOARD (511 Semanal y 201 Mensual). Diciembre: 2,936,654 MXN, sin cantidades por tipo capturadas. La hoja UI reporta 9 servicios y 306,636 MXN; contrastar con la fuente operativa antes de cambiar el KPI. No sumar las dos granularidades de Ventas.
- CONTRATOS.xlsx, 10/12/2026 18:03 UTC: 1,220 filas Transaccion en DASHBOARD, 9 claves duplicadas de agosto. Las hojas originales tienen 20 registros de diciembre con fecha válida e importe numérico: LOTES 2 (238,120.00), CHURUBUSCO 10 (361,294.20), AGUA FRIA 8 (300,919.06). La hoja auxiliar contiene solo 12, sin los 8 de Agua Fría. Total de valor contractual identificado: 900,333.26; no confundir con el KPI comercial. Una fila adicional de LOTES tiene año/mes diciembre pero falta el día: no contar hasta validar.
- El campo Tipo_Contrato identifica hoja o sucursal, no modalidad. La hoja auxiliar carece de una columna sistemática UI/Previsión. La lista Solicitudes_Venta sí registra modalidad, pero los 44 registros inspeccionados no tienen vínculo confirmado con contrato definitivo de ProcaP (estatus NO CAPTURADO y NO GENERADO). No inferir por mensualidad, fallecido, sustituto, nombre o ausencia de servicio.
- En los 12 contratos de diciembre de la hoja auxiliar, 4 coinciden exactamente con UI en Eventos Capillas. Entre los 8 adicionales de Agua Fría, 4 coinciden con UI al normalizar el sufijo 4398AF/4398-AF. No eliminar delimitadores internos, ceros ni otros sufijos. Las restantes modalidades requieren evidencia explícita; no clasificar automáticamente.
- El índice Fila_Origen de numerosos registros apunta a una fila que ya no corresponde a su número de contrato. El auditor cruza hoja, número y referencia completos, y verifica mes/importe. Las fechas de AF alternan AA:AC y AC:AE; no asumir una sola disposición.

## Implementación de esta fase

`qa/ventas-excel-directo/lector-ventas-qa.php` audita los originales, sus controles y las tablas auxiliares, sin exportar datos personales o claves individuales. Reutiliza el cliente Graph y lector XLSX privados. Verifica identidad, eTag, tamaño y SHA-256, rechaza versiones alternativas y cambios concurrentes; elimina temporal en finally. No escribe cachés ni modifica fuentes.

`qa/ventas-excel-directo/ventas-excel-auditoria-20261210.php` es un candidato de diagnóstico administrativo, independiente de la navegación y autorizado únicamente al administrador de Dashboard. Para una instalación de QA, publicar únicamente este endpoint y el lector con nombre `lector-ventas-qa-20261210.php`, sin sustituir index, app, graph ni otras herramientas.

## Controles antes de integrar

1. Confirmar permisos de aplicación (la lectura delegada no los acredita). Ejecutar auditoría de ambos libros con token del Portal, resolver 403 si persiste mediante permiso seleccionado mínimo.
2. Conciliar originales vs hoja auxiliar vs BI_Ventas por periodo, claves, bajas/cancelaciones, importes, unidades y asesor. Obtener origen histórico 2025 y conservar metas oficiales (PPTO) separadas de metas por asesor y controles de UI.
3. Definir una modalidad de origen explícita o vinculación final de ProcaP a Solicitudes_Venta. Usar coincidencias exactas de Operaciones sin inventar clasificaciones.
4. Construir caché privada por fuente/mes (etag y huella), refrescar cada 15 min cuando cambie la versión, conservar última validada y distinguir ausencias de cero; QA comparativa de todas las vistas.
5. Solo cuando se concilie y apruebe el corte, sustituir BI_Ventas sin cambiar Ingresos/Egresos/Servicios; respaldo y rollback. Power Automate se mantiene hasta confirmar el corte.


## Validación real con token de aplicación y conciliación de diciembre (19:10 UTC)

La ejecución administrativa de `ventas-excel-preview.php` confirmó ambos archivos con HTTP 200 y eTag, permisos seleccionados, y posteriormente `estado=auditado` en el motor instalado `20261113-metas-manuales-3`. Identidad y auditoría realizadas para ambos archivos. El estado `listoParaPublicar=false` es una barrera deliberada del modo paralelo, no un error de acceso.

La vista `?modo=datos&mes=2026-12` confirmó `validado=true`, `modo=PARALELO_NO_PRODUCTIVO`, `fuenteProductivaSinCambios=true` y versión ee7843c843ecd2555ef9a24bbcf4c592288d34ff98c0eb4d0d43c6526dc54295, validada 2026-12-10 19:10:21 UTC.

| Indicador | Excel directo validado | BI actual consultado |
| --- | ---: | ---: |
| Venta comercial mensual | 2,936,654.00 | 2,976,462.00 |
| Suma de semanas | 2,936,654.00 | 2,976,462.00 |
| Filas mensuales | 19 | 18 (17 claves distintas) |
| Contratos | 20 | 12 |
| Contratos LOTES / CH / AF | 2 / 10 / 8 | 2 / 10 / 0 |

La diferencia de 39,808.00 en cada granularidad de BI se explica por la misma clave de Ma Elena(NUEVA) duplicada en el registro mensual y la semana B. No sumar granularidades; el sobreconteo del indicador mensual es 39,808.00, no 79,616.00. El nuevo origen elimina el exceso sin modificar el Excel ni borrar filas BI. El valor nominal contractual de 900,333.26 corresponde a 20 contratos sin estado de vigencia confirmado, no a ventas adicionales. Ocho contratos AF por 300,919.06 no aparecen en BI. La ausencia de cantidades por tipo de servicio continúa en diciembre; no inferir unidades de importes positivos.

**Metas separadas:** el lector instalado obtiene 7,600,000.00 de metas por asesor (3 asesores/grupos sin meta). La lista productiva BI_Metas_Ventas, fuente Presupuesto ventas 2026, registra 5,049,615.00 Previsión y 542,160.00 UI (total 5,591,775.00). No sustituir las metas Dirección por el acumulado de asesores. La meta presupuestal directa debe reconciliarse con estas cifras antes del corte. El KPI UI productivo permanece con su regla operativa actual y no se sustituye por el resumen comercial UI sin equivalencia acreditada.

**Siguiente fase:** reutilizar el snapshot privado ya generado, evaluar la vista visual aislada anterior y preparar una nueva QA basada en main vigente, no fusionar la antigua rama completa. La normalización AF se limita a la variante comprobada de sufijo; modalidad sin evidencia sigue sin clasificar. El motor no necesita permisos más amplios para los dos libros 2026. Pendientes: meses cerrados, histórico 2025, metas Dirección, detalle de unidades, QA visual y frescura del cron de 15 minutos. No se modifica producción.

## Comparación de las dos páginas autenticadas (10/12/2026, 13:27 Monterrey)

Se verificó diciembre en ambas pestañas. El QA de noviembre no es apto para corte: usa una versión de aplicación anterior a las correcciones de diciembre.

| Indicador | Producción | QA antiguo |
| --- | ---: | ---: |
| Ingresos | 2,077,930.10 | 2,077,930.10 |
| Egresos | 1,876,430.44 | 1,876,430.44 |
| Flujo neto | 201,499.66 | 201,499.66 |
| Previsión | 2,976,462.00 | 2,936,654.00 |
| UI | 395,986.00 | 306,636.00 |
| Tarjeta ventas totales | 3,372,448.00 | 2,936,654.00 |
| Meta Dirección Previsión | 5,049,615.00 | 5,049,615.00 |
| Meta Dirección UI | 542,160.00 | 542,160.00 |
| Contratos | 12 | 20 |
| Capillas | 17 | 16 |
| Parque | 12 | 12 |

QA usa el resumen comercial UI, que difiere en 89,350.00 del criterio operativo productivo. No reemplazar este último sin conciliación. Producción también muestra unidades inferidas (1 por fila con monto positivo); la ausencia de unidades en el Excel debe distinguirse. La comparación diaria productiva usa contratos fechados como aproximación a Previsión y no es equivalente a la columna mensual G. La referencia 2025 del Excel es un mes completo; no calcular una variación interanual contra un corte parcial o una metodología UI diferente.

### QA V2 (candidato sin publicar)

- Constructor `tools/build_ventas_qa_v2.py` parte de index, app, graph y comparativo actuales, con guardas de contexto. Cambia exclusivamente la ruta comercial de BI_Ventas por la API QA autenticada existente, sin instalar otro motor. Mantiene los recursos vigentes de Capillas, agenda y estilos, lógica de UI operativa y metas Dirección.
- Lector `qa/ventas-excel-directo/ventas-qa-v2.js`: valida manifiesto, versión antes/después, filas y montos comerciales, claves y expedientes no aditivos, disponibilidad mensual, antigüedad. No usa BI_Ventas ni guarda las ventas en caché del navegador. Namespaces de caché y alertas QA separados.
- Objetivo diciembre con el mismo corte observado: Previsión 2,936,654.00 + UI operativo 395,986.00 = 3,332,640.00. 20 contratos nominales. 17 Capillas. Metas y otros indicadores sin cambios. Es un objetivo de conciliación, no un resultado publicado.
- Contratos: conservar valor nominal separado, modalidad explícita o referencia exacta con variante AF normalizada. No inferir previsión de ausencia de servicio. Ticket promedio queda pendiente de reconciliar categorías y unidades contractuales originales (LOTES incluye TS/TSC); no sustituir por promedio de todos los expedientes.
- Comparativo 2025: mostrar referencia mensual completa diferenciando UI comercial de UI operativo, sin variación engañosa. Detalle original de años anteriores y equivalencia diaria no acreditados.
- Revalidación manual en QA con CSRF de sesión; **no** equivale a cron privado de 15 minutos. No modificar cron, Power Automate, permisos o archivos productivos.
- Validar construcción, simulación y regresiones automatizadas. Solo después instalar una URL QA V2 independiente a partir de los activos reales, con hashes y prueba de autenticación. No hacer merge ni publicación productiva del PR.

## Validación visual real QA V2 y producción (10/12/2026, 14:01 y 13:57 Monterrey)

QA V2 publicado por workflow 48629896531, con aviso "12/12 meses validados". Se inspeccionaron ambas páginas autenticadas con diciembre seleccionado. Prueba de aceptación de Ventas del mes: **aprobada**.

| Indicador | Producción | QA V2 |
| --- | ---: | ---: |
| Previsión | 2,976,462.00 | 2,936,654.00 |
| UI | 395,986.00 | 395,986.00 |
| Ventas totales | 3,372,448.00 | 3,332,640.00 |
| Meta Previsión | 5,049,615.00 | 5,049,615.00 |
| Meta UI | 542,160.00 | 542,160.00 |
| Contratos | 12 | 20 |
| Modalidad UI / Previsión / sin clasificar (contratos) | 4 / 0 / 8 | 8 / 0 / 12 |
| Capillas | 17 | 17 |
| Parque | 12 | 12 |
| Servicios recientes Capillas (UI / Previsión) | 11 / 6 | 11 / 6 |
| Ingresos | 2,077,930.10 | 2,088,730.10 |
| Egresos | 1,881,480.75 | 1,889,830.68 |
| Flujo neto | 196,449.35 | 198,899.42 |

Las tablas UI por responsable coinciden; hay 11 UI Capillas por 395,986.00 y 4 UI Parque mostrados con importe cero, pendiente acreditar importe Parque en origen; no confundir conteo con valor. Las cifras financieras de ambas pestañas corresponden a distintas horas de carga (14:01 vs 13:57); no certificar igualdad de Ingresos/Egresos hasta comparar el mismo corte. No se alteró su lógica ni sus fuentes.

### Auditoría independiente de archivos guardados en SharePoint

Versiones descargadas con acceso delegado: Ventas 2026.xlsx 20:00:35 UTC; CONTRATOS.xlsx 20:02:34 UTC. Se leyeron los valores guardados, sin recalcular ni escribir en los libros.

| Mes | Columna G original, MXN | Diferencia suma filas vs G | Diferencia semanas B:F vs G | Asesores con monto positivo sin unidades |
| --- | ---: | ---: | ---: | ---: |
| Enero | 6,275,702.00 | 0 | 0 | 0 |
| Febrero | 5,385,960.75 | 0 | 0 | 0 |
| Marzo | 7,128,360.00 | 0 | -4,302.00 | 0 |
| Abril | 6,742,668.00 | 0 | 0 | 0 |
| Mayo | 7,423,115.44 | 0 | 0 | 0 |
| Junio | 8,090,699.60 | 0 | 0 | 0 |
| Julio | 7,363,638.00 | 0 | 0 | 0 |
| Agosto | 7,320,112.00 | 0 | 0 | 0 |
| Septiembre | 9,869,734.00 | 0 | 0 | 0 |
| Octubre | 5,698,224.00 | 0 | 0 | 5 |
| Noviembre | 9,785,931.00 | 0 | 0 | 1 |
| Diciembre | 2,936,654.00 | 0 | 0 | 14 |
| Total | 84,020,798.79 | 0 | -4,302.00 | 20 filas |

Los 12 totales mensuales de DASHBOARD Comercial coinciden con columna G. No se encontraron asesores duplicados en el control mensual original. Se conserva la advertencia de marzo (no forzar diferencia semanal a cero), y la falta de unidades de octubre a diciembre.

### Tickets nominales e histórico

Diciembre: hojas originales confirman LOTES 2 contratos por 238,120.00 (uno TS Platino, otro TSC Platino); CHURUBUSCO 10 por 361,294.20; AGUA FRIA 8 por 300,919.06 (incluye 1 renta de capilla). Los 1,220 registros de la hoja auxiliar CONTRACTOS DASHBOARD mapean LOTES a Propiedades, CHURUBUSCO a Servicios_CH y AGUA FRIA a Servicios_AF, con una unidad. El indicador productivo de propiedades 119,060.00 incluye TS/TSC; el ticket servicios 36,129.42 excluye los ocho faltantes AF. Bajo el mismo criterio nominal por hoja y una unidad por expediente (sin confirmar vigencia), los resultados serían LOTES 119,060.00 y servicios CH+AF 36,789.63. No afirmar que TS/TSC son propiedades puras, ni decidir exclusión de renta/cancelaciones sin criterio comercial confirmado. Mantener tickets QA no disponibles hasta definir etiqueta/criterio.

La hoja PPTO PREVISIÓN 2026 contiene 12 referencias mensuales 2025 (total 74,659,400.00 de Previsión) y UI contiene los 12 totales mensuales 2025. No se encontró un libro Ventas 2025.xlsx mediante búsqueda indexada en Comercial; esto no acredita su inexistencia. En CONTRATOS original, LOTES registra filas con fecha 2025 válida enero-agosto y cuatro en septiembre; CHURUBUSCO enero-agosto y una en octubre; AGUA FRIA los 12 meses. No certificar detalle contractual 2025 ni comparativo diario completo. Mantener la referencia mensual explícita y no calcular variación no comparable.

### Siguiente fase de automatización

El cron versionado dashboard_excel_cron.php invoca hsRun() y egRun(), pero no veRun(). El motor Ventas instalado 20261113-metas-manuales-3 ya ofrece veRun(false) con lock exclusivo, verificación eTag y escritura de snapshots; su versión conserva fuente productiva sin cambios. Antes de habilitar, verificar cron real de cPanel, ruta y binario PHP, equivalencia de motor/caché usados por QA. No confundir el refresco de interfaz de 15 minutos con regeneración de snapshot en servidor. Programar un proceso independiente de Ventas en QA cada 15 minutos, observar al menos dos ciclos y comprobar ausencia de regresiones, sin editar Ingresos/Egresos ni publicar corte. Producción y Power Automate siguen sin cambios.

### Primera ejecución automática de Ventas QA (10/12/2026)

cPanel: se conservó el trabajo existente de Ingresos/Egresos `*/15 * * * *`. Se agregó un trabajo independiente de Ventas QA `5,20,35,50 * * * *`, con PHP 8.2, resolución del document root mediante UAPI y ejecución de veRun(false) del motor QA. El nuevo comando se verificó en el listado de cron de cPanel. Registro privado: /home/juanpab1/bi-ingresos-privado/cron_ventas_qa.log.

Manifiesto autenticado `ventas-excel.php?modo=manifest`, consultado después del ciclo de las 14:20 (Monterrey):
- build: 20261118-presupuestos-ui-historico-qa-1.
- verificadoUTC: 2026-12-10T20:20:12+00:00; valor anterior 2026-12-10T20:01:06+00:00.
- version: ec6e3c97ed7471269d90f099cc1d5e8ea72c1468176af6e92a4ba00857a89b8b (distinta de la anterior).
- validado: true, 12/12 meses con caché disponible y auditoría válida.
- Diciembre: 293665400 centavos, suma semanal igual, 20 contratos únicos no repetidos. Metas Dirección 504961500 y 54216000 centavos.
- Primera actualización automática observada en el horario del cron (sin solicitar revalidación manual); falta revisar al menos otro ciclo y, si es necesario, el log privado. No se ha cambiado producción, Power Automate ni el cron previo. No autoriza corte todavía.

## QA V3: tickets nominales y comparativo comercial
Se construyó un candidato adicional, independiente de QA V2 y de producción. Pruebas automatizadas V2/V3 y lector PHP exitosas (48645023872). El candidato usa el mismo snapshot autenticado y conserva la regla operativa del KPI UI, metas de Dirección y funciones de Capillas, Ingresos y Egresos.

- Ticket nominal LOTES: valor contractual positivo por expediente, conforme al mapeo histórico, no propiedad pura. Conserva exclusión de complementos identificados explícitamente mediante la función histórica; TS/TSC pueden figurar como LOTES según ese mapeo. Ticket nominal servicios CH + AF: valor contractual positivo por expediente en ambas hojas, incluida renta de capilla. No certifica vigencia, cobro o unidades físicas. No añade montos de contratos a ventas comerciales. Si falta importe válido o conteo esperado, el ticket correspondiente no se acredita. Resultado esperado para diciembre con datos auditados: LOTES 119,060.00, servicios 36,789.63, sujeto a confirmar visualmente la clasificación del detalle.
- Comparativo separado: Previsión y UI comercial del Excel para ambos años; diferencia porcentual únicamente en meses cerrados con referencia completa. Diciembre 2026 acumulado comercial 3,243,290.00 vs diciembre 2025 completo 4,795,830.00, sin porcentaje comparable. Noviembre 2026: 10,908,717.00 vs noviembre 2025: 9,885,597.00 (+10.35%). Enero-noviembre 2026: 89,492,423.79 vs mismo periodo 2025: 77,525,090.00 (+15.44%). Manifiesto autenticado con verificación 2026-12-10 20:20:12 UTC. Histórico comercial 2025 completo: Previsión 74,659,400.00 + UI comercial 7,661,520.00 = 82,320,920.00. No acredita detalle de asesores o contratos de 2025 ni corte diario equivalente.
- Publicación QA V3 mediante marcador propio, sin fusionar PR ni alterar el cron, motor, flujo o producción. Falta validar visualmente tickets, noviembre, diciembre, rango de meses y la actualización automática consecutiva. Conservar histórico y metas antes de aprobar corte definitivo.

### Validación visual autenticada QA V3 — diciembre (10/12/2026, 14:59 Monterrey)

Workflow de publicación 48645145674 completó verificación de los activos reales, publicación de la URL independiente y control HTTP de autenticación; index productivo intacto. Pestañas QA V3 (14:59) y producción (14:57), ambas diciembre de 2026:
- QA V3: 12/12 meses validados, Previsión 2,936,654.00, UI operativo 395,986.00, total 3,332,640.00, metas 5,049,615.00 y 542,160.00, 20 contratos (8 UI y 12 sin clasificar), tickets nominales LOTES 119,060.00 y servicios CH+AF 36,789.63. Los tickets se verificaron en la página real.
- Producción: Previsión 2,976,462.00, UI 395,986.00, total 3,372,448.00, 12 contratos, tickets 119,060.00 y 36,129.42. Metas iguales.
- Coinciden Ingresos 2,088,730.10, Egresos 1,889,830.68, flujo 198,899.42, Capillas 17, Parque 12. Producción muestra aviso de última versión validada de Ingresos con incidencia/actualización pendiente diciembre; no atribuirlo a Ventas, no cambiar otros motores.
- Comparativo real QA diciembre comercial acumulado 3,243,290.00 vs diciembre 2025 completo 4,795,830.00; "No comparable" correctamente. UI comercial del Excel no sustituye KPI UI operativo. En producción, comparativo diario contractual mostraba 958,300.19 vs 62,600.00 (+1430.8%); criterio distinto.
- Unidades comerciales diciembre pendientes de captura en ambos ambientes. No inferir unidades de importe. Vigencia de expedientes no certificada.
- QA V3 abrió con caché válida posterior a la primera ejecución registrada (14:20); falta evidencia de timestamp exacto de segundo ciclo del cron en manifiesto. Falta validar visualmente noviembre y rango enero-noviembre.
- Inspección directa carpeta Comercial/VENTAS: contiene Ventas 2026.xlsx y dos cortes de 2026, sin libro detallado de 2025. Búsquedas globales no localizaron original completo de ventas 2025 (cobertura parcial global). En Cobranza/1. Conciliacion Bancos/ENTRADAS/PROCAP se encontró únicamente ReporteGeneraldeVentas03092025-112331.csv, fechado 03/09/2025; no acredita cierre anual. Se requiere original comercial detallado 2025 o exportación integral ProcaP conciliada con totales mensuales para reemplazar histórico; no inventar ni confundir cobranza con venta. No activar producción ni deshabilitar BI_Ventas hasta preservar histórico, autorización y conciliación final.

### Validación visual noviembre 2026 y corrección de unidades (10/12/2026)

Pestañas autenticadas QA V3 y producción, ambas noviembre. Previsión 9,785,931.00, UI operativo 1,072,972.00, total 10,858,903.00 y metas 9,812,730.00 / 722,880.00 coinciden. Ingresos 7,409,388.29, egresos 7,501,289.69, flujo -91,901.40 y Parque 15 coinciden. Contratos QA 183 vs producción 115: las referencias de producción están incluidas en QA; 68 adicionales son servicios (51 velación inhumación con opción cremación, 7 cremación directa, 8 velación cremación con opción inhumación, 2 cremación directa con opción velación). Tickets nominales LOTES 110,455.56 ambos; servicios QA 37,133.83 vs 36,725.60. Capillas QA 43 vs producción 42: servicio 0700 (lista Eventos Capillas, item 735, 25/11/2026, modalidad PREVISIÓN, ModoPrueba=false), cremación directa real, ausente de la pestaña productiva. No cambiar módulos de Operaciones por esta sola diferencia.

Comparativo comercial auténtico QA: 10,908,717.00 vs 9,885,597.00, diferencia 1,023,120.00, +10.3496% (visible +10.3%). Producción compara importes contractuales/operativos de cobertura desigual y muestra +1664.6%; no es equivalente. Diciembre previamente validado como no comparable.

Libro guardado Ventas 2026.xlsx: noviembre filas 4:22, TOTAL fila 23. H=58 AF, I=41 CH, J=0, K:O=30, P=15 nichos, Q:T=10 complementos, V=55 subtotal TS/TSC (fórmulas V=SUM(J:T)), W=154 unidades (W=SUM(U:V)). La hoja DASHBOARD auxiliar duplica el subtotal V y desagrega 30 propiedades y 25 nichos (incluye complementos); sumar las categorías productivas da 209, en V3 da 169. Ninguna es el total W correcto. El monto 172,078.00 en una fila de asesor no tiene unidades capturadas. La asignación por categoría es una estimación proporcional, no venta real por producto. En otros meses hay inconsistencias por fila en las fórmulas originales; conservar W y reportar diferencias, sin imputar unidades ni corregir el libro.

QA V4 candidato: separar categorías aditivas H/I/V de detalles J/P ya incluidos; mostrar total W, no sumar detalles ni asignarles doble importe. Etiquetar Monto estimado y omitir porcentaje/estimación si hay filas con discrepancia entre subtotales y W. Preservar detalle expandible por asesor. No cambiar KPI comercial, UI, metas, tickets, histórico, motor, cron ni producción. Pruebas automatizadas y validación visual pendientes antes de corte. El histórico detallado 2025 y soporte de transición 2027 requieren tratamiento antes de eliminar completamente la dependencia histórica de BI_Ventas.
