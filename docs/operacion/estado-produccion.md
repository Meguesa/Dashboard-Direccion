# Estado operativo del Dashboard — 11/12/2026

**Producción:** https://portal.juanpablo.com.mx/dashboard/

## Fuente de verdad y alcance

El servidor cPanel mantiene la aplicación operativa. El repositorio contiene el código fuente, instantáneas históricas y scripts de publicación incremental. **No es todavía una copia íntegra y cotejada byte a byte de todos los activos vigentes del servidor.** Los archivos raíz `index.html`, `app.js`, `graph.js` y `styles.css` y la carpeta `cpanel-preview-20261105/` son referencias históricas/partes de paquetes anteriores; no deben copiarse completos sobre producción. Los últimos despliegues descargan y respaldan activos vigentes, generan un recurso versionado y activan únicamente su referencia.

| Módulo | Fuente y estado registrado | Código y publicación de referencia |
|---|---|---|
| Ingresos y metas de Cobranza | Lectores Excel y cachés productivas existentes. La incidencia de una nueva versión de diciembre no se declara resuelta por este ordenamiento. | `cpanel-preview-20261105/private-code/ingresos_engine.php` y lectores históricos en la instantánea. |
| Egresos | Lectores Excel y cachés productivas existentes. | `cpanel-preview-20261105/private-code/egresos_engine.php` y lectores históricos. |
| Ventas | Publicación comercial Excel del 10/12, metas Dirección independientes de asesores; UI operativa conserva su fuente. | [Release ventas](https://github.com/Meguesa/Dashboard-Direccion/tree/f1222cac8a9ddf11c9ebfc8f64d847814f707817), [publicación 48655138503](https://github.com/Meguesa/Dashboard-Direccion/actions/runs/48655138503), [ajuste visual 48655798052](https://github.com/Meguesa/Dashboard-Direccion/actions/runs/48655798052). |
| Marketing | Lector directo del Excel mediante API autenticada y caché unificada; conexión visual confirmada en producción. | `ops/marketing-excel-produccion/`, `ops/release-excel-unificado/`; [publicación 48863425670](https://github.com/Meguesa/Dashboard-Direccion/actions/runs/48863425670). |
| Comparativas | Selector independiente diaria, mensual, anual. Selectores compactos; tarjetas de resultados de ancho completo. | `ops/comparativas-produccion/`; [publicación 48884099845](https://github.com/Meguesa/Dashboard-Direccion/actions/runs/48884099845). |
| Servicios Capillas, Parque y agenda | Orígenes operativos vigentes; no modificados en la limpieza. | Parches en `tools/` y publicaciones históricas archivadas. |

Último cambio anterior a esta limpieza: tipografía de KPIs de Ingresos, [commit 7d616d176a98](https://github.com/Meguesa/Dashboard-Direccion/commit/7d616d176a9815bf8e93b42efbcf766f78e3b64e), [workflow 48884746268](https://github.com/Meguesa/Dashboard-Direccion/actions/runs/48884746268). Estado observado al inventariar: in_progress (publicación todavía en curso en ese momento; no iniciada por la limpieza).

## Referencias de código indispensables

- [Motor y API unificados — commit fijado 1d828c96](https://github.com/Meguesa/Dashboard-Direccion/tree/1d828c96d5b42654636160f1ee02b33084d13a25/qa/excel-unificado): `motor-excel.php`, `ejecucion.php`, `fuentes.php`, `datos-finanzas-qa.template.php`, lectores/renderizadores Marketing y Comercial. Los scripts de publicación productiva del 11/12 emplearon esa revisión. No copiar la carpeta de control QA al servidor.
- [Lector Ventas y release del 10/12](https://github.com/Meguesa/Dashboard-Direccion/tree/f1222cac8a9ddf11c9ebfc8f64d847814f707817): conserva `qa/ventas-excel-directo/ventas-qa-v5.js`, `release/ventas-produccion/ventas-acceso.php` y sus constructores. PR #42 abierto; no se fusiona en masa.
- La versión productiva real debe cotejarse con un inventario de solo lectura de cPanel antes de declarar cualquier nueva instantánea como canónica. No se crean nuevas páginas ni se reinstala código para efectuar este ordenamiento.

## Actualización, seguridad y continuidad

Los cron jobs actuales de cPanel permanecen intactos. No se certifica que toda la aplicación ya utilice un único motor/cron: se conserva la coexistencia de lectores financieros existentes, la lectura comercial y las cachés unificadas. No se deshabilitan Power Automate, listas BI ni accesos de SharePoint. Las cifras sin cobertura validada no deben convertirse en cero. Conservar los permisos existentes, credenciales y cachés fuera de la raíz pública. La limpieza no ha ejecutado FTPS ni escrito cPanel.

## Cambios futuros

1. Leer la fuente exacta y el último workflow exitoso del módulo afectado.
2. No reinstalar paquetes históricos completos ni mezclar ramas antiguas por nombre.
3. Respaldar activos reales antes de una publicación expresamente autorizada.
4. Usar un único cambio aislado, referencias versionadas y comparación de integridad. No activar disparadores archivados.
5. Registrar commit, ejecución, archivos publicados y reversión en esta guía.
