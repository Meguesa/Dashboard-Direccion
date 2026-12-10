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

