# Dashboard de Dirección · Jardines de Juan Pablo

Centro de control financiero, comercial y operativo de Jardines de Juan Pablo.  
**Producción:** [portal.juanpablo.com.mx/dashboard/](https://portal.juanpablo.com.mx/dashboard/)

> **Ordenamiento del repositorio, 11/12/2026.** Esta reorganización es exclusivamente de GitHub. No publica ni modifica el Dashboard de cPanel, cron jobs, permisos, fuentes de datos o cachés.

## Empezar aquí

- [Consolidación publicada 17/12/2026 y limpieza pendiente](docs/operacion/resultado-consolidacion-20261217.md): resultado verificado de la publicación, activos conservados y cuarentena propuesta.

- [Estado de producción, fuentes y reglas de publicación](docs/operacion/estado-produccion.md): mapa de los módulos y referencias de código realmente utilizadas.
- [Inventario y clasificación de ramas](docs/operacion/inventario-ramas-20261211.md): SHA y relación con main de todas las ramas.
- [Workflows históricos archivados](archivo/workflows/2026-12-11/README.md): 21 definiciones anteriores, preservadas exactamente fuera de la carpeta activa.
- [Cambios visuales y comparativas](ops/comparativas-produccion/README.md).

## Organización

| Ruta | Propósito |
|---|---|
| `ops/comparativas-produccion/` | Cambios vigentes de comparativas, integración visual y publicación incremental. |
| `ops/marketing-excel-produccion/`, `ops/release-excel-unificado/` | Fuentes de referencia de las integraciones publicadas el 11/12/2026. |
| `tools/` | Constructores y parches conservados; revisar alcance antes de ejecutar. |
| `tests/` | Validaciones automatizadas sin publicar cPanel. |
| `.github/workflows/` | Ocho definiciones vigentes: siete validaciones/controles y un procedimiento incremental de publicación visual. |
| `archivo/workflows/2026-12-11/` | Despliegues, diagnósticos y restauraciones anteriores, archivados; no ejecutar. |
| `styles-consolidado.css` | Única hoja CSS en raíz; versión canónica publicada en ambas vistas de producción el 17/12/2026. |
| `archivo/estilos-raiz-20261217/` | Siete hojas históricas preservadas byte por byte; el índice histórico y constructor legado conservan acceso a ellas. No publicar como producción. |
| `cpanel-preview-20261105/`, demás archivos raíz | Instantáneas y referencias históricas, no copia canónica de producción. |
| `docs/operacion/` | Documentación de operación y trazabilidad. |

## Reglas de mantenimiento

- `main` es la rama de trabajo principal; las ramas con código propio, respaldo o PR abiertos se preservan.
- No sincronizar todo el repositorio mediante mirror hacia cPanel.
- Ningún cambio documental debe activar publicación FTPS. No modificar marcadores de despliegue ni credenciales durante el ordenamiento.
- Los workflows históricos no deben utilizarse para publicar una versión antigua. El procedimiento actual solo debe ejecutarse cuando exista un cambio aprobado de la interfaz.
- No declarar equivalencia con cPanel, conciliación financiera o unificación de cron sin comprobarla.
