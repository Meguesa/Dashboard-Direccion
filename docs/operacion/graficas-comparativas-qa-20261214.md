# Graficas dentro de Comparativa - candidato QA

- Mantiene selectores, tarjetas, evaluadores existentes, roles, API y filtros globales. No cambia fuentes, motor Excel, cron, servicios Capillas ni Parque.
- Anual: un punto mensual por ejercicio, con el mismo corte de meses cerrados que las tarjetas.
- Mensual: detalle diario para Ingresos, Egresos y contratos de Ventas. Valores comerciales y Marketing: dos barras mensuales, sin prorrateo artificial.
- Diaria: dos barras con las fechas seleccionadas. Marketing no permite granularidad diaria. Egresos conserva la regla existente para FECHA PAGO. Ventas diaria solo contratos y nominal.
- Sin dato = hueco, nunca cero. Marcadores sin relleno y barras tramadas para valores provisionales, con notas. Tabla desplegable con los valores exactos y motivos.
- Solo se calcula la seccion visible; no genera consultas adicionales. Memoizacion de filas financieras limitada a una evaluacion de grafica.
- No toca activadores de publicacion. Validacion de sintaxis y pruebas automatizadas sin FTPS. Antes de publicar, verificar resultado de CI y probar con sesiones autorizadas en vista QA; no copiar paquetes historicos sobre cPanel.
