# Control visual QA posterior a la prueba de cron
- Reutiliza los cuatro PHP privados de la build 20261211-qa-3, verifica SHA-256 y no los instala ni modifica.
- Solo Gabriel con sesion y permiso Dashboard. Lecturas y acciones POST con CSRF. Los datos publicados son exclusivamente agregados.
- Muestra cobertura historica del ultimo catalogo, importes por mes, metas separadas, incidencias y ausencia de captura como null.
- El boton de lote procesa maximo tres fuentes, una por peticion, con el motor y bloqueo ya instalados. No crea cron ni ejecuta shell. Detiene la secuencia ante incidencia; la cuota de cuenta no puede certificarse mediante disk_free_space.
- No es la sustitucion de la interfaz productiva: primero confirmar acceso, equivalencia de cifras, historico y compatibilidad. No se quita ningun cron actual ni Power Automate.
