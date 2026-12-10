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
