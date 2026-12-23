# Marketing: KPI y lectura continua

Publicación manual en main mediante el workflow existente **Consolidar Dashboard e inventariar archivos**, modo **publicar-marketing**. No ejecuta consolidación ni publicación de estilos en ese modo.

- El cron existente de Finanzas (15 minutos) conserva sus instrucciones originales; incorpora un proceso PHP CLI independiente después de las tareas financieras, con lock del motor unificado. Sólo se refresca Marketing, sin sobrescribir otros catálogos ni su estado. Se utiliza la fuente de Excel y las reglas de conciliación existentes en el motor fijado al commit 1d828c96d5b42654636160f1ee02b33084d13a25. Si falla una descarga o conciliación, se conserva la última caché validada y el KPI indica antigüedad. No se editan libros ni listas.
- La API KPI valida sesión del Portal y perfil Entra en el servidor. Devuelve un único total del rango de meses seleccionado, fecha y estado; no devuelve inversión, leads, medios, redes, registros o permisos ampliados. El detalle sigue usando la API y ACL existentes (Dirección, Comercial y Marketing).
- El JS muestra la tarjeta a los cinco perfiles reconocidos. Los que sólo tienen el resumen no disponen de enlace ni navegación a detalles. Se refresca el KPI cada minuto con la misma caché central, sin descargas de Excel en el navegador.
- El instalador de una sola publicación sólo puede escribir el cron y runner conocidos, fijados en el paquete; exige prueba de 256 bits, POST y caducidad, confirma hashes del motor privado y autorización, verifica acceso Graph al catálogo vigente y se retira al acabar. No recibe rutas/código ni ejecuta comandos shell desde HTTP. Se conserva respaldo privado del cron original. Si encuentra otra versión, se detiene. El workflow verifica la entrada actual antes de añadir únicamente la referencia al JS, con respaldo protegido.
- Los datos del Excel no están en GitHub. No se crean tareas Cron Jobs ni workflows nuevos.

## Verificación

Esperar el siguiente ciclo del cron, abrir Dashboard y comprobar el KPI del mes seleccionado, corte y detalle con roles autorizados/no autorizados. Si hay una incidencia de lectura, se verá el último corte validado como pendiente; revisar diagnóstico del cron, sin editar en cPanel. La verificación de versión en el workflow no equivale a certificar que el siguiente ciclo cron ya se ejecutó.

## Revisión V2
La tarjeta no incluye ninguna leyenda visible debajo del valor. El estado y fecha sólo se ofrecen en el tooltip. El workflow ejecuta además una lectura inmediata del ejercicio vigente mediante el mismo motor y lock; valida el cache generado antes de declarar éxito. Los resultados en GitHub contienen únicamente estado y fecha, no importes. Si la lectura falla, conserva el último cache y publica el cambio visual, pero el workflow informa error explícito.
