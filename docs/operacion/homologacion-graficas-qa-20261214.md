# Homologación visual QA — revisión 2

- Gráficas nativas Chart.js, mismas clases chart-container y chart-container-line, tamaño, tensión 0.3, ancho de trazo 3, puntos 4/6, tooltip index y leyenda inferior del Dashboard. Se reutiliza el color de las gráficas originales cuando está disponible.
- Ventas comerciales y Capillas muestran simultáneamente Uso Inmediato y Previsión. En comparación mensual comercial o diaria Capillas, dos líneas con los dos periodos seleccionados. En tendencias diarias/mensuales/anuales, cuatro series: una por modalidad y periodo (A continuo, B discontinuo).
- Las tarjetas mantienen el indicador elegido. Ventas diaria por contratos/nominal no tiene desglose por modalidad en los agregados existentes; no se inventa. Parque mantiene su serie total tal como el gráfico original. Marketing y ventas comerciales no se prorratean por día.
- Misma fuente y reglas de cobertura, fechas y datos parciales. No se altera ningún lector, API, motor, cron ni gráfica original. Publicación exclusiva QA versionada con los mismos controles de autenticación y comparación de bytes productivos.
