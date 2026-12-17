# Resultado de consolidación — 17/12/2026

Run [50153543663](https://github.com/Meguesa/Dashboard-Direccion/actions/runs/50153543663), PR #45. Modo publicar, resultado success. El job verificó el respaldo, contenido FTP/HTTPS del CSS, sintaxis PHP, protección HTTP directa de vistas y coincidencia de index.php después de activar.

## Activos publicados

- `styles-consolidado.css`: copia canónica de la hoja general activa en ambas vistas. Recuperada del artefacto 17163365345 (143008 bytes, SHA-256 3eb558fea85a462a4d995f1aba778ce2f041d22d90c7e42e3741dd7529fd571a).
- `dashboard-perfiles-vigente-50153543663-1.php` y `index-ventas-legado-50153543663-1.php`: vistas nuevas. La generación de autorización y datos sigue siendo 50101617434-1; **no retirar** sus archivos.
- `index.php`: único punto de activación.
- Respaldo verificado: `respaldo-parque-directo-49902094486-1/consolidacion-dashboard-previa-50153543663-1.tar.gz`. No mover ni borrar mientras se necesite reversión.

Los JS no se agruparon: `dashboard-annual-history.js` en FTP no coincide byte por byte con GitHub. Se conservaron los cuatro originales; la agrupación requiere comparar esa fuente vigente y probar su comportamiento. No repetir el workflow de migración: es de una sola activación y las rutas/destinos ya cambiaron.

## Limpieza escalonada (no realizada)

El inventario previo a activación contiene 174 elementos, 27 marcados como candidatos históricos. Ausencia de referencia directa no prueba que un archivo sea prescindible.

Primera cuarentena propuesta, después de verificar el dashboard autenticado y confirmar que no hay otro despliegue en curso:

- `.app-parque-directo-49898009489-1.js.upload`
- `.comparativas-48884746268-1.upload.php`
- `dashboard-calendar-controls-50109113443-1.css`
- `dashboard-perfiles-vigente-50109113443-1.php`

Mover, no borrar, a un directorio bajo `/home/juanpab1/respaldo_fuera_web/`. Son restos temporales/de la publicación fallida, no referencias del punto de entrada observado. Verificar que no estén usados por otras aplicaciones o un proceso de despliegue.

Segundo lote, sólo tras revisar que ninguna vista adicional o prueba utilice las hojas: `styles-modalidad-ventas-capillas-20261210-v1.css`, `portal-integration.css`, `account-menu.css`, `dashboard-role-access.css`, `dashboard-daily-calendar-agenda-especiales-20261126-v2.css`. Las vistas originales `dashboard-perfiles-vigente-50101617434-1.php` e `index-ventas-legado-20261210.php` también son candidatas, pero se preservan inicialmente para reversión y hasta revisar rutas externas.

Tercer lote: generaciones 50075668476-1, 50077438970-1, 50084069661-1, tras comprobar las referencias transitivas, cron, acceso desde otros módulos y respaldos. No mover generaciones completas mediante comodín sin verificar cada archivo. Las carpetas preview y ventas-qa-private no se eliminan sin revisar consumidores; ventas-qa-private es productiva.

## Repositorio

Los CSS históricos de raíz siguen referenciados por herramientas, vistas snapshot o workflows archivados. El CSS de controles es insumo del constructor histórico. El archivo exacto activo se versiona como `styles-consolidado.css`, con el nombre que usa actualmente cPanel; no se sustituye todavía `styles.css` porque lo usa index.html histórico y otros constructores. Las siete hojas raíz históricas se trasladaron a `archivo/estilos-raiz-20261217/`, conservando sus blobs exactos, y se ajustaron el enlace del índice legado, el constructor legado y el insumo del procedimiento de migración. La raíz queda con `styles-consolidado.css` únicamente. Las hojas de los snapshots de preview se conservan donde están porque forman parte de sus versiones y pruebas. No sincronizar por mirror.

Pendiente: comprobar visualmente controles de agenda (anterior, fecha, siguiente y hoy), datos por perfil, ventas normal/histórica y refresco. El éxito del job no certifica la equivalencia visual ni funcional autenticada.


## Verificación de limpieza cPanel (17/12/2026)

Inventario observado en File Manager después de los lotes: **50 elementos** en `/dashboard/`, frente a 174 antes del despliegue. Se añadieron tres nuevos activos durante el despliegue; por tanto, 127 entradas originales ya no están en la carpeta (reducción neta de 124, 71,3%). No se verificó si cada entrada está en cuarentena o eliminada definitivamente. En la raíz del portal ya no aparecen `dashboard-egresos-preview`, `dashboard-excel-preview` ni `piloto-ingresos`. El acceso principal de index.php del repositorio Portal-Interno-JJP apunta a /dashboard/.

Cron Jobs observado: dos tareas, `/home/juanpab1/bi-ingresos-privado/dashboard_excel_cron.php` cada 15 minutos y `dashboard/ventas-qa-private/ejercicios-anuales/cron-ventas-anuales.php` a los minutos 5, 20, 35 y 50. No se cambiaron las tareas. Preservar ambos árboles privados.

La única hoja CSS en la raíz de dashboard sigue siendo `styles-consolidado.css`. Las dos carpetas de respaldo `respaldo-comparativas-49329362951-1` y `respaldo-parque-directo-49902094486-1` siguen presentes, así como `tools/`. Conservar los respaldos completos; pueden trasladarse fuera de public_html después de comprobar recuperación y actualizar sus rutas documentadas. No eliminar `tools/` sin inspeccionar su contenido.

La comprobación autenticada posterior a todos los retiros (cifras, perfiles, calendario, comparativas y ejecución siguiente de cron) sigue pendiente de confirmación. JS y PHP vigentes aún no son copia canónica completa de GitHub; sólo se consolidó y sincronizó CSS. No ejecutar nuevamente el workflow de migración ni sincronizar el repositorio por mirror.
