# Fechas de verificación de KPI

Publicar desde main con el workflow **Consolidar Dashboard e inventariar archivos**, modo `publicar-fechas-kpi`. No ejecuta cron ni modifica motores, permisos, datos, montos o Marketing. Requiere router con Marketing v2.

El atributo title de la tarjeta muestra el corte de la fuente en hora de Monterrey, como Marketing. Ingresos y Egresos usan el manifiesto ya cargado por el lector; los rangos usan la fecha más antigua de los meses seleccionados. Si hay error se utiliza la fecha de la copia validada en memoria cuando está disponible, nunca la de un intento fallido. El KPI de Ventas incluye previsión de Excel y uso inmediato de Operaciones: se identifica qué fuente corresponde al corte disponible. El lector actual expone un corte anual global para 2026; para otros ejercicios se usa una fecha mensual si existe, en caso contrario no se inventa una fecha. No se realizan peticiones adicionales.

Validación de producción: seleccionar el periodo, pasar el cursor por cada tarjeta, esperar la actualización normal o iniciar la actualización habitual; verificar que cambia el corte si se verificó una nueva lectura. Contrastar las fechas con los estados de cada lector; una fecha anterior no implica necesariamente que los importes cambiaron. Usuarios sin permisos no reciben información adicional.
