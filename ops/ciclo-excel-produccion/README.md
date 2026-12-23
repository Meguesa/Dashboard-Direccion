# Diagnóstico previo a la coordinación del ciclo Excel

## Causas confirmadas por código y configuración registrada
- Ingresos y egresos: `dashboard_excel_cron.php` cada 15 minutos; llamadas secuenciales a hsRun y egRun. Se mantienen cachés auditadas si una versión nueva falla.
- Marketing: llamada de cierre por proc_open desde la misma tarea financiera desde la publicación Marketing v2. La instalación reportó éxito inmediato, no una ejecución periódica certificada.
- Ventas: tarea independiente en minutos 5/20/35/50, según captura de cron aportada. El lector productivo consume el corte del Excel comercial; UI proviene de Operaciones.
- El repositorio no contiene copia completa del motor privado de Ventas (docs/operacion/estado-produccion.md). No reemplazar dicho motor ni retirar su cron hasta acreditar un mecanismo equivalente.

## Diagnóstico
Ejecutar workflow existente **Consolidar Dashboard e inventariar archivos**, rama main, opción `diagnosticar-ciclo-excel`. No inicia consultas Graph, no cambia motores, cachés, permisos, cron o router. La única publicación es una sonda temporal protegida por hash de un secreto aleatorio, POST y vencimiento, retirada al concluir. Devuelve solo fechas, estados y categorías de incidencias; no datos financieros, logs completos, código del servidor o credenciales.

## Criterios de la siguiente fase
1. Clasificar los fallos de Ingresos y Marketing con la evidencia real. No tratar una fecha de un intento de lectura o una versión previa como una actualización satisfactoria.
2. Coordinar en una sola tarea cada 15 minutos (minutos 0/15/30/45) los cuatro lectores existentes, aislando los errores de cada uno y excluyendo ejecuciones duplicadas. Conservar reglas de conciliación, cachés y permisos; no obligar descargas si eTag no cambia.
3. Registrar en una constancia privada inicio, fin, estado y corte verificado individual. La fecha común de ciclo solo puede acreditarse cuando todos los lectores necesarios confirman lectura vigente del periodo. No sustituir las fechas reales con una hora del navegador.
4. Acreditar un ciclo completo y otro automático consecutivo antes de retirar la tarea separada de Ventas. Conservar mecanismo de reversión y no interrumpir la lectura comercial.
5. La lectura de históricos debe conservar límites por lote; el periodo vigente debe tener prioridad. La fuente operativa de UI mantiene sus reglas.
