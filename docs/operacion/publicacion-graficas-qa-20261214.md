# Publicación visual QA — 14/12/2026

La vista se construye leyendo el index y el activo combinado de Marketing/Comparativas vigentes por FTPS. Si la sección comparativa difiere del commit base de las pruebas, se cancela. Se conservan las fuentes, la API existente de agregados de contratos, el lector de Marketing y todos los demás scripts. Se añade una barrera de autenticación para el administrador autorizado existente y se verifica el rechazo sin sesión.

Solo se publican dos archivos nuevos versionados, el JS y la página QA. No se reemplaza index.php ni ningún activo productivo. Se comparan sus bytes antes y después. No se suben datos, motores, cron ni APIs nuevas. El workflow no se activa en main.

La URL exacta aparece en el resumen del workflow exitoso: dashboard-comparativas-qa-RUN_ID-RUN_ATTEMPT.php. La página comparte el origen y la configuración habitual del Dashboard; para separar preferencias y caché local del navegador, se recomienda abrirla en una ventana privada con sesión autorizada. No se certifica el funcionamiento visual hasta la revisión de la sesión autenticada.
