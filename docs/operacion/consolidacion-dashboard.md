# Consolidación del Dashboard Dirección — preparación

Fecha de auditoría: 17/12/2026. Alcance: repositorio Dashboard-Direccion y
`portal.juanpablo.com.mx/dashboard/`. Ningún cambio de producción ni limpieza
se realiza al integrar esta propuesta.

## 1. Una sola hoja general

La raíz de GitHub es una instantánea, no la copia canónica del servidor.
Las vistas operativa y de ventas históricas observadas cargan, en este orden:

1. styles-modalidad-ventas-capillas-20261210-v1.css
2. portal-integration.css
3. account-menu.css
4. dashboard-role-access.css
5. dashboard-daily-calendar-agenda-especiales-20261126-v2.css

El workflow existente de estilos se reutiliza. Descarga las hojas de la
producción por FTPS, exige el mismo orden en ambas vistas y concatena su
contenido exacto más los controles de agenda. Mantiene estilos en línea
existentes, URLs relativas y lógica de datos. La hoja activa resultante
es `styles-consolidado.css` (en la raíz, para preservar rutas relativas
y no sobrescribir el antiguo `styles.css` que puede tener otros lectores).
El artefacto incluye esa misma hoja bajo el nombre `styles.css` para
incorporarla después al repositorio como fuente canónica. No se publica
ninguna configuración, dato, caché o código PHP en el artefacto. Los dos JS públicos fusionados también se incluyen si pasan las verificaciones.

La preparación por defecto no escribe vía FTP. El modo publicar requiere
elegirlo explícitamente y ejecutarse sobre main. Primero respalda y verifica
los archivos originales en el directorio protegido previamente utilizado;
luego sube activos nuevos, verifica contenido y protección HTTP de las dos
vistas internas; finalmente sustituye index.php una sola vez si los archivos
originales no cambiaron. Se añade un 404 temprano a las vistas nuevas
para impedir acceso directo antes de autenticar, sin quitar ninguna
validación de sesión ni roles. La publicación aborta si la estructura
real difiere o si un destino existe. Si hay fallo parcial, no repetir
sin inspección. Los activos viejos se conservan hasta la revisión.

## 2. Estructura objetivo y límites de la consolidación

| Familia | Destino propuesto | Decisión actual |
|---|---|---|
| Estilos de todos los componentes | styles.css general | Constructor listo; adoptar nombre definitivo tras comprobar consumidores del styles.css viejo |
| index.php y vistas normal/histórica | index.php y plantillas internas | Conservar los dos caminos y permisos; la vista histórica sigue vigente |
| Tablas y recarga histórica | dashboard-tablas-refresco.js | Implementado, dos IIFE consecutivas verificadas |
| Reloj e histórico anual | dashboard-tiempo-historico.js | Implementado, dos IIFE consecutivas verificadas |
| app, calendario y comparativas | app.js y componentes especializados | Conservar: dependencias de ejecución, versiones de calendario distintas y comparativas inyectadas desde index.php |
| graph y servicios directos | graph.js / lectores | Candidatos a consolidación lógica, no concatenar sin revisar dependencias y autenticación |
| auth, roles y configuración | auth.js, config.js, autorización PHP | Separar por seguridad y responsabilidad; no mover secretos al frontend |
| Ingresos, egresos, ventas y marketing | APIs/lectores especializados | Mantener mientras usen motores, contratos o permisos diferentes |
| Motor de finanzas y cron | PHP de backend privado | Conservar separados de archivos públicos |
| pruebas, documentación y scripts de despliegue | tests/, docs/, ops/ | No publicar a web; preservar las pruebas vigentes |

Una concatenación indiscriminada de JS cambia potencialmente hoisting,
strict mode, orden de cargas y contención de errores entre scripts.
Los cuatro auxiliares se fusionan únicamente si sus bytes coinciden con la
fuente revisada de GitHub, las etiquetas script son clásicas y consecutivas
en las dos vistas, y pasan validación Node. Si no coinciden, se conserva el
JS actual y se informa el motivo; el CSS puede seguir. Se mantienen el
orden de ejecución, los ámbitos IIFE y la separación de errores de ejecución.
El ejercicio con los archivos reales verificó el mismo registro inicial de
eventos y las mismas claves globales; no simula el dashboard autenticado.

Los PHP de autorización, datos y listas se conservan separados: autorización
es un requisito compartido por varias APIs, datos controla sesión, método y
permiso de sección, listas contiene el catálogo cerrado y proyección de campos.
Combinar estos bajo una única ruta pública introduce riesgos sin ahorro
funcional. El cron de Excel, los motores privados y ventas-qa-private siguen
siendo dependencias productivas. No cambiar nombres ni fusionar estos
componentes hasta completar pruebas por perfil: Dirección, Finanzas/Cobranza,
Comercial, Marketing y Operaciones. Verificar calendario anterior/siguiente/hoy
y fecha manual; ventas normal/histórica, ingresos/egresos, servicios Capillas
y Parque, marketing, comparativas, exportación, actualización de 15 minutos
y coincidencia de cifras. No usar copias raíz/preview como sustituto.

## 3. Limpieza GitHub

- Los CSS independientes de raíz y de vistas antiguas son candidatos después
  de incorporar la hoja generada y actualizar todos los consumidores.
  Antes de borrarlos, buscar referencias en índices, tests, constructores,
  snapshots y workflows. El CSS específico de los controles se conserva
  temporalmente como insumo del constructor, no como hoja activa.
- La carpeta cpanel-preview-20261105 y archivo/workflows/2026-12-11 son
  referencias históricas; conservar hasta que el código de producción
  real esté versionado y las pruebas ya no dependan de sus rutas.
- No crear otro workflow. El actual se transforma en el procedimiento
  manual de preparación/publicación de CSS y componentes compatibles.
- El informe incluye referencias textuales de GitHub a cada CSS/JS candidato;
  actualizar o archivar esos consumidores antes de retirar el archivo raíz.
- No ejecutar publicadores históricos después de la migración sin revisar
  sus supuestos sobre nombres de archivos y vistas. No sincronizar por mirror.

## 4. Limpieza cPanel

El informe del workflow lista la raíz de dashboard y referencias directas
observadas en sus dos vistas; no demuestra ausencia de dependencias transitivas.

| Familia | Acción |
|---|---|
| 50109113443-1 (publicación fallida) | Candidato para cuarentena tras confirmar que index.php no lo apunta |
| 50075668476-1, 50077438970-1, 50084069661-1 | Candidatos históricos; comparar permisos, referencias y cron antes de mover |
| Temporales .upload, stage, tar.gz, zip, respaldos | Revisar vigencia, protección HTTP y recuperación; trasladar sólo los aprobados fuera de public_html |
| Hojas sustituidas tras publicación | Candidatas a cuarentena, no borrar sin comprobar todas las rutas |
| ventas-qa-private, index-ventas-legado-20261210.php y lector Excel unificado | Conservar: referencias productivas o dependencias verificadas |
| dashboard_excel_cron.php, motores de ingresos/egresos, configuración privada, cachés | Conservar: revisar tareas programadas y permisos |
| dashboard-egresos-preview, dashboard-excel-preview, piloto-ingresos | Revisar enlaces del portal, cron, accesos y dependencias; no tocar sin evidencia |
| Otros módulos del portal | Fuera de alcance |

Antes de mover archivos: registrar ruta y hash, verificar respaldo
recuperable fuera del web root (preferentemente respaldo_fuera_web),
revisar referencias desde todo el portal y tareas programadas, y probar
usuarios autorizados. Mover lotes a cuarentena; sólo eliminar definitivamente
tras aprobar un periodo de observación. No se automatiza el borrado.
