# Estilos históricos de raíz — 17/12/2026

La hoja vigente de producción está en `/styles-consolidado.css`. Estas siete hojas se trasladaron, sin alterar contenido, desde la raíz de GitHub. El índice HTML histórico continúa usando exactamente su CSS anterior mediante la nueva ruta. El constructor `tools/build_portal_dashboard.py` mantiene acceso a los archivos para reproducir un artefacto antiguo; no usarlo para sobreescribir el dashboard actual. `dashboard-calendar-controls.css` se conserva como evidencia/insumo histórico del procedimiento de migración, no se carga por separado en producción.

Los CSS de los snapshots `cpanel-preview-20261105/` no se alteraron, porque están ligados a sus pruebas y hashes. Los workflows archivados anteriormente conservan sus rutas históricas y no se ejecutan; para reproducirlos se debe recuperar el commit original, no modificar producción.

Commit anterior a esta limpieza: 17697d2118e2771912267228dbc88d36ca833282.
