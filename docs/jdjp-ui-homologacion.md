# Homologación JdJP — Dashboard-Direccion

Rama independiente; no desplegar ni fusionar antes de validar. Cambios acotados al encabezado: logo 52/36 px, enlace Portal de 44 px, título adaptable, foco visible y cuenta existente. Se conservan los destinos, autenticación, controles, datos, formularios y JavaScript. Se modifica la fuente del constructor, no los KPI ni los archivos de motores. No copiar versiones generadas antiguas sobre producción. Validación realizada: reemplazos exactos y CSS aditivo. Pendiente: render real a 320, 390, 768, 1280 y 1920 px, navegación y regresión funcional en ambiente aislado. No activar CI ni publicar automáticamente.


UI v3: icono de casa y texto Portal en computadora; icono de 44 px en móvil; seis botones de retorno conservan data-page=resumen. Aplicación visual en la plantilla del lector Excel y en el constructor legado. **No publicar el paquete histórico completo sobre producción.** Antes de desplegar, respaldar y aplicar exclusivamente las sustituciones del encabezado y el bloque CSS a los archivos vivos, verificando que no se pierdan los parches posteriores. El Mapa queda excluido de la homologación por decisión del usuario.
