# Transición anual 2027+ — QA, 10 de diciembre de 2026

## Catálogo y alcance

Inspección delegada de las carpetas de SharePoint el 10/12/2026: Cobranza / 2. Reportes contiene 2024, 2025, 2026; no 2027. Finanzas / RELACION DE PAGOS contiene libros 2022, 2024, 2025, 2026; no 2027. Comercial / VENTAS contiene Ventas 2026.xlsx y dos cortes 2026; no Ventas 2027.xlsx. No se crean carpetas ni archivos vacíos.

- Ingresos: hsSources() ya descubre carpetas de cuatro dígitos y archivos exactos MES AAAA.xlsx, con caché de catálogo de 900 s; hsRun() prioriza mes corriente/anterior, además de históricos. hsCacheName() usa YYYY-MM. No reemplazar el motor ni cron actuales. Comprobar que la aplicación Graph puede enumerar la nueva carpeta y leer sus libros por permisos heredados. Mantener nombres exactos en mayúsculas.
- Egresos: egSources() ya enumera libros RELACION DE PAGOS AAAA.xlsx desde la carpeta del libro 2026; egRun() ordena años descendentes, procesa por eTag y guarda cachés por YYYY-MM. Conservar 2026 y anteriores, en particular el archivo ancla de 2026. EG_MIN_YEAR=2024; no se amplía cobertura 2022 por este cambio. Mantener hojas ENERO 2027, FEBRERO 2027, etc. y tabla/columnas existentes.
- Ventas: motor de QA 2026 instalado 20261118-presupuestos-ui-historico-qa-1 usa VE_YEAR, item y snapshot fijos. Nuevo motor anual separado descubre Ventas AAAA.xlsx en la carpeta autorizada del libro 2026; usa funciones privadas Graph y lector contractual original, sin reemplazar VE_BUILD o datos de 2026. No se presupone otra carpeta, permisos más amplios, una nueva versión del archivo de contratos ni plantilla no inspeccionada.
- El selector del Dashboard vigente ya contempla años/meses dinámicos. Sin embargo, el consumidor Ventas QA V4 sigue limitado a 2026; integrar la API anual antes de activar la vista de 2027. No hacer que un año pendiente se muestre como cero.

## Código de preparación

En qa/ejercicios-anuales:
- motor-ejercicios.php: catálogo de las tres fuentes con guardas de identidad, paginación y duplicados. Lectura de Ventas por ejercicio >=2027: hojas mensuales y encabezados comparados con 2026, control de columna G, semanas, unidades originales, metas ancladas explícitamente al año, contratos de hojas originales con fecha y deduplicación. Metas Dirección y UI comercial de 2027 quedan pendientes de validar el formato real; no reutilizar el 90% de proyección UI de 2026. No duplicar contratos como ventas. No acreditar meses futuros o plantillas con cero no confirmado. Un ejercicio fallido no escribe archivos de 2026 ni elimina la caché válida del nuevo año. eTags inicial/final, SHA, bloqueo, archivos privados por año y estado/versión separados.
- cron-ventas-anuales.php: envoltura CLI que ejecuta veRun(false) de 2026 y jaRun() del nuevo ejercicio; no escribe Excel ni modifica fuentes productivas. Se instala dentro de ventas-qa-private/ejercicios-anuales, con acceso HTTP denegado. Antes del año nuevo no procesa plantillas. Mantener intervalo 5,20,35,50. Activar la envoltura solo después de validar instalación, catálogo Graph y verificar cron. Ingresos/Egresos mantienen cron */15.
- ejercicios-anuales-qa.php: endpoint administrativo autenticado. GET estado: catálogos con token app, sin escribir; manifest&anio=2027 y detalle&mes=2027-01: solo snapshots validados (no publicar fuera de sesión). No expone credenciales, enlaces de descarga ni identificadores de Graph en estado.
- tests/test_ejercicios_anuales.php y workflow validar-ejercicios-anuales.yml: datos sintéticos, catálogo presente/ausente/duplicado/incompleto, separación de años, control de G, unidades, metas, hojas y ceros no certificados.

## Criterios de aceptación previos al cambio de año

1. Verificar catálogo con token de aplicación (la inspección delegada no acredita permisos del motor). Si faltan permisos de Comercial/VENTAS, conceder únicamente lectura a esa carpeta o a los originales nuevos, no Sites.Read.All. Comprobar herencia real de Cobranza/2. Reportes y Finanzas/RELACION DE PAGOS al crearse los archivos.
2. Mantener producción, Power Automate, archivos originales y QA V4 intactos. Publicación exclusivamente en rutas QA nuevas; comprobar protección del subdirectorio antes de subir PHP privado.
3. Activar el cron combinado de Ventas, observar ejecución de 2026 y espera normal del nuevo ejercicio; comprobar al menos dos ciclos, ausencia de regresión.
4. Cuando existan originales 2027, validar identidad, contenido guardado, estructura, carátula/tabla mensual, totales exactos, unidades y presupuestos, sin forzar cero. Validar diciembre 2026 y enero 2027, continuidad histórica e intervalos. Integrar API anual al consumidor QA de Ventas; el histórico detallado 2025 aún no certificado sigue pendiente. No autorizar corte definitivo de Ventas ni eliminar BI_Ventas hasta conciliar.

## Diagnóstico real con token de aplicación, 10/12/2026 21:23:48 UTC

El endpoint autenticado ejercicios-anuales-qa.php?modo=estado devolvió build 20261210-ejercicios-2027-1, soloLectura=true y fuenteProductivaSinCambios=true.

- Ingresos: catálogo validado, años 2024–2027. La carpeta 2027 se detectó y no contiene aún ningún libro mensual con nombre reconocido. Esto acredita acceso de aplicación al catálogo y a la enumeración de esa carpeta, no lectura de futuros archivos.
- Egresos: catálogo validado, años 2024–2026, aún sin RELACION DE PAGOS 2027.xlsx. Permisos de contenido del futuro archivo por comprobar al crearse.
- Ventas: catálogo no certificado. Acceso al archivo 2026 ya acreditado por QA V4, pero no se ha demostrado enumeración de la carpeta con token de aplicación. La inspección delegada del conector sí localiza la carpeta Comercial/VENTAS y los tres libros de 2026, incluido el ancla. No inferir permisos de aplicación a partir de permisos delegados.
- Se agregó un diagnóstico administrativo de solo lectura permisos-ventas-anuales-qa.php que discrimina metadata del ancla, identidad de carpeta, enumeración de archivos y regla del motor; reporta HTTP/códigos de error acotados sin exponer tokens ni datos comerciales. Publicación independiente, sin modificar el cron. No conceder permisos antes de confirmar causa; si se acredita HTTP 403 en la carpeta, limitar el permiso de lectura a Comercial/VENTAS.

### Diagnóstico específico de Comercial/VENTAS — 21:27:01 UTC
La página administrativa permisos-ventas-anuales-qa.php (build 20261210-permisos-ventas-anuales-1, workflow 48651272912) devuelve HTTP 200 para el archivo ancla Ventas 2026.xlsx, con parentReference, carpeta y drive coincidentes. Tanto metadata de carpeta como enumeración y regla del motor devuelven HTTP 404 con token de aplicación. La carpeta existe y es accesible por conexión delegada; esto apunta a falta de permiso de aplicación sobre la carpeta, no a un nombre incorrecto ni a archivo 2027 inexistente. Siguiente acción: asignar exclusivamente rol read a Portal Interno JJP en el driveItem carpeta VENTAS con POST /drives/{drive-id}/items/{folder-id}/permissions y grantedToV2.application.id. No cambiar scopes generales ni permisos de escritura. Verificar primero si hay asignación previa y después repetir el diagnóstico con token de aplicación; confirmar herencia al crearse el nuevo libro. No se han modificado permisos ni cron.

### Validación posterior a asignación de permiso — 21:30:19 UTC
El usuario realizó el cambio de permiso y abrió el diagnóstico nuevamente. Resultado real con token de aplicación: archivo ancla HTTP 200, identidad/parent/drive correctos; carpeta VENTAS HTTP 200; enumeración HTTP 200, catálogo completo, ancla 2026 detectada; jaLibros() validado, ejercicio detectado [2026]. La corrección de acceso quedó acreditada. No existe aún Ventas 2027.xlsx en catálogo; la lectura de su contenido y permisos heredados debe verificarse cuando se cree. No se ha activado el wrapper del cron; mantener intervalo y trabajo de Ingresos/Egresos sin modificación.
