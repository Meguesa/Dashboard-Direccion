# Motor unificado QA (fase 2)
- Un solo motor PHP con parsers y transporte Graph de los snapshots anteriores; se retiran del candidato los orquestadores hsRun, egRun, veRun.
- Configuracion declarativa de origen, un token, una rutina de descarga/validacion/eTag y cache atomica por fuente. No se llama a Office Scripts ni BI.
- CLI de QA: `cron-excel-qa.php` exige el directorio privado `excel-unificado-qa`, sin usar caches activas. El workflow solo ejecuta lint y pruebas sinteticas; no despliega.
- Ventas 2026: incorporacion de parser de la rama feature/ventas-excel-directo-20261112; no se certifica identidad con el motor instalado. Para otros ejercicios se descubre el archivo, pero no se interpreta sin validar esquema.
- Egresos: candidato conserva reglas de lectura anteriores; si una hoja falla, conserva snapshot completo anterior.
- Marketing: base historica original, seguimiento semanal conciliado cuando falta captura mensual, inversion sumada por semana, control separado de atribucion por medio y estimaciones existentes. Redes sin captura: null.
- No migrar el navegador ni apagar los cron actuales hasta comparar fuentes originales y UI productiva, autorizar Graph de aplicacion en Marketing y probar snapshots privados reales. No se exponen datos reales en CI.
- Pendiente: fuente de ventas anteriores a 2026, formato de ventas/Marketing ejercicios nuevos, conciliacion de metas y UI, endpoint autenticado y render de null, corte a un cron, compatibilidad de alertas/parque sin modificar servicios.
