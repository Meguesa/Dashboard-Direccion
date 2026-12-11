# Contrato de arquitectura: Excel directo
Estado: QA, no publicado. No autoriza la sustitución del cron productivo antes de la aceptación.

## Objetivo
Reutilizar la arquitectura productiva de Ingresos y Egresos como estándar. Un motor de descarga/lectura de XLSX (Graph de aplicación), una política de validación y caché privada, un punto de entrada CLI y un cron cada 15 minutos. Las diferencias entre fuentes se declaran en configuración: localización, patrón de archivos, hojas, columnas, granularidad y reglas de conciliación. No desarrollar cuatro transportes, cuatro cachés incompatibles ni cuatro programadores. No sustituir la descarga por Graph Workbook API que requiera sesión interactiva.

## Dependencias prohibidas para los datos migrados
- Power Automate.
- Office Scripts, incluidas las tablas/hojas de exportación BI que dichos scripts rellenan.
- Listas BI de SharePoint como origen principal, respaldo silencioso o complemento histórico.
- Lecturas directas del Excel desde el navegador, o credenciales de aplicación públicas.
Los XLSX de origen siguen alojados en SharePoint; el motor los descarga con acceso de solo lectura. Se permite la caché privada en cPanel como mecanismo técnico, nunca como segundo origen independiente.

## Alcance funcional
Ingresos y sus metas de cobranza, Egresos, Ventas (UI, previsión, contratos y metas de Dirección/asesores sin mezclarlas), Marketing, medios y redes. Descubrir ejercicios históricos y nuevos dentro de las ubicaciones autorizadas. No modificar Servicios Capillas ni Servicios Parque, incluidos sus orígenes, agenda, endpoints, gráficos y frecuencias actuales.

## Marketing
Leer hojas de captura y control originales, no hojas BI. La hoja de datos base es el origen del histórico anterior al seguimiento semanal. Desde el inicio de la captura semanal, conciliar sus filas y totales de mes con los datos base; cuando la matriz mensual carece de captura, utilizar el seguimiento semanal conciliado. No cambiar cifras previamente validadas cuando hay discrepancias de control sin documentarlas y resolverlas. No confundir inversión por semana con inversión por canal. No atribuir ventas a medios sin captura o conciliación del desglose. Las métricas estimadas por medio deben conservar la metodología explícita del libro y la etiqueta de estimación. Ausencia de métricas sociales no equivale a cero. Distinguir mes parcial y sin captura; conservar la última versión válida ante errores, con fecha y estado visibles.

## Corte y aceptación
1. Inventariar la versión realmente instalada, no desplegar el snapshot antiguo de main ni reactivar publicadores legados.
2. Comparar cada fuente con originales y los indicadores vigentes, preservando las reglas de UI, contratos sin duplicados, metas e históricos. Probar con libros abiertos, eTag cambiado, errores de red, cachés y permisos Graph de aplicación.
3. No publicar datos que no hayan superado las reglas de integridad. No ocultar la falta de datos mediante conversiones de null a 0.
4. Probar cambios en QA y confirmar que Servicios y el resto de módulos no tienen regresión. Mantener respaldos restaurables de código, configuración y cron.
5. Después de validar la ejecución integral y el resultado de todas las fuentes, conservar únicamente el cron de 15 minutos (punto de entrada privado existente si es viable), retirar el cron separado de ventas y deshabilitar los flujos de exportación BI exclusivamente de los módulos migrados. No borrar listas, libros, hojas ni flujos ajenos. No desconectar los cron actuales mientras el reemplazo no esté comprobado.
6. Ningún dato de clientes, importes reales, Excel, token ni secreto en este repositorio.
