# Promocion de graficas a produccion — 14/12/2026

Autorizacion explicita de Gabriel. QA aprobado en commit 10a2819870e65592d41ea154afd85d46c7387bc6; workflows de validacion 49327707207 y publicacion QA 49327707179 exitosos.

El workflow de main valida la misma fuente y reconstruye el recurso combinado sobre el activo vigente. Exige coincidencia byte a byte con el JS ya publicado en QA y coincidencia de la seccion anterior con el commit base. Reutiliza exactamente el lector Marketing y la API contractual existente. Respalda index y JS anterior en una carpeta cPanel nueva con acceso HTTP denegado y valida los bytes. No se almacenan copias de archivos privados en artefactos del repositorio publico. Publica un nuevo nombre versionado, modifica una sola referencia del index, verifica integridad y disponibilidad, y revierte la entrada si falla la activacion (sin pisar cambios externos).

No se modifican motores Excel, cron, fuentes, API, permisos, graficas principales ni calculos de los indicadores. No hay despliegue masivo. La comprobacion visual autenticada en produccion es posterior a la confirmacion del workflow.

Ruta productiva: https://portal.juanpablo.com.mx/dashboard/
