# Corrección de límite del Excel de Ingresos

Diagnóstico del 23/12/2026, ciclo 13:45: Ingresos rechazó su copia; los otros tres KPI completaron su lectura. La metadata de SharePoint del archivo DICIEMBRE 2026.xlsx reportó 80,249,092 bytes. El lector utiliza JJP_MAX_XLSX_BYTES = 60,000,000.

El parche versionado modifica exclusivamente hsSnapshotDownload del motor de Ingresos: 120,000,000 bytes para el drive de Cobranza, 60,000,000 bytes (límite previo) para demás drives. Conserva comparación de longitud, integridad ZIP, versiones, eTag y auditoría posterior. Un tamaño superior al nuevo límite se rechaza antes de descargar. No se modifica ningún Excel ni se deshabilitan auditorías.

Publicar desde main con el workflow existente **Consolidar Dashboard e inventariar archivos**, modo `publicar-limite-ingresos`. El instalador valida coincidencia exacta de la función de GitHub, adquiere los locks financieros, guarda respaldo privado, reemplaza atómicamente solo esa función, verifica la escritura y se retira. Si el código real no coincide, se detiene sin sobrescribirlo. El cron unificado no se modifica ni se ejecuta manualmente.

Tras el siguiente ciclo automático, ejecutar `diagnosticar-ciclo-excel` y comprobar que Ingresos tenga un nuevo corte certificado y que las cuatro fuentes consten en un mismo recibo completo. El aumento de límite elimina el impedimento de tamaño comprobado, pero no garantiza que la nueva versión supere la auditoría de contenido o los límites de recursos del servidor.
