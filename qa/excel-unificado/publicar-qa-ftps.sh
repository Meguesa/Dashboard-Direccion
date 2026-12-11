#!/usr/bin/env bash
# Despliegue exclusivo de QA, sin escribir archivos productivos.
set -euo pipefail
umask 077
: "${FTP_SERVER:?FTP_SERVER no configurado}" "${FTP_USERNAME:?FTP_USERNAME no configurado}" "${FTP_PASSWORD:?FTP_PASSWORD no configurado}"
stage="$(sed -n '1p' paquete/rutas.txt)"
page="$(sed -n '2p' paquete/rutas.txt)"
[[ "$stage" =~ ^excel-unificado-stage-20261211-v4-[0-9]+-[0-9]+$ ]]
[[ "$page" =~ ^auditoria-excel-unificado-20261211-v4-[0-9]+-[0-9]+\.php$ ]]
[[ "$stage" == "excel-unificado-stage-20261211-v4-$GITHUB_RUN_ID-$GITHUB_RUN_ATTEMPT" ]]
[[ "$page" == "auditoria-excel-unificado-20261211-v4-$GITHUB_RUN_ID-$GITHUB_RUN_ATTEMPT.php" ]]
mkdir -p antes despues
origin=https://portal.juanpablo.com.mx/dashboard
phase=preflight
trap 'rc=$?; echo "::error::Publicacion QA detenida en fase $phase (codigo $rc). No activar ni cambiar cron."; exit "$rc"' ERR
ftp() {
  local label="$1" commands="$2" limit="$3" attempt
  for attempt in 1 2 3; do
    echo "FTPS: $label; intento $attempt de 3"
    if timeout --kill-after=5s "$limit" lftp -u "$FTP_USERNAME","$FTP_PASSWORD" "ftp://$FTP_SERVER:21" -e "
      set cmd:fail-exit yes;
      set ftp:passive-mode true;
      set ftp:ssl-force true;
      set ftp:ssl-protect-data true;
      set ftp:ssl-auth TLS;
      set ftp:sync-mode true;
      set ssl:verify-certificate yes;
      set ssl:check-hostname yes;
      set net:timeout 35;
      set net:max-retries 2;
      $commands;
      bye;"; then
      echo "FTPS: $label completado"
      return 0
    fi
    echo "::warning::FTPS: $label no completado en intento $attempt"
    if (( attempt < 3 )); then sleep $((attempt * 12)); fi
  done
  echo "::error::FTPS: $label agotó los intentos; revisar disponibilidad del servidor."
  return 1
}
http_code(){
  curl -sS --retry 3 --retry-delay 3 --connect-timeout 10 --max-time 25 -o /dev/null -w '%{http_code}' "$1"
}
protect(){
  local code
  code="$(http_code "$1")"
  echo "Proteccion HTTP $2: $code"
  [[ "$code" == 403 ]]
}
# Primera fase es solo lectura. No se publica si el destino no es el dashboard esperado.
ftp "inventario y respaldo de index (solo lectura)" "cls -1 > antes/lista.txt; get index.php -o antes/index.php" 120s
test -s antes/index.php
# Match exact names; the unique run/attempt path prevents collisions with older staging.
if grep -Fxq "$stage" antes/lista.txt || grep -Fxq "$stage/" antes/lista.txt || grep -Fxq "$page" antes/lista.txt; then
  echo "::error::Ruta QA preexistente; no sobrescribir."
  exit 1
fi
echo "index.php previo SHA-256: $(sha256sum antes/index.php | cut -d' ' -f1)"
phase=proteccion
# Only harmless text is uploaded before verifying that the directory returns HTTP 403.
# mkdir -p and the uploads are retryable for this run's new directory.
ftp "crear y proteger carpeta QA" "mkdir -p $stage; put paquete/stage/.htaccess -o $stage/.htaccess; put paquete/stage/probe.txt -o $stage/probe.txt; get $stage/.htaccess -o despues/htaccess" 150s
cmp paquete/stage/.htaccess despues/htaccess
protect "$origin/$stage/probe.txt" "sonda estatica"
phase=transferencia_motor
# One serial FTPS session instead of reconnecting for each file.
commands=""
for f in motor-excel.php fuentes.php ejecucion.php cron-excel-qa.php; do
  commands+="put paquete/stage/$f -o $stage/$f; get $stage/$f -o despues/$f; "
done
ftp "transferir y recuperar cuatro archivos QA" "${commands%'; '}" 180s
for f in motor-excel.php fuentes.php ejecucion.php cron-excel-qa.php; do
  cmp "paquete/stage/$f" "despues/$f"
  echo "Integridad QA $f OK"
done
protect "$origin/$stage/motor-excel.php" "motor PHP"
phase=publicacion_pagina
# Publish only the versioned administrative entry point; never upload index.php.
# If a transient failure occurs after rename, repeating the same bytes in this
# run-specific path is safe.
ftp "publicar pagina QA y verificar index" "put paquete/$page -o .$page.upload.php; mv .$page.upload.php $page; get $page -o despues/$page; get index.php -o despues/index.php" 150s
cmp "paquete/$page" "despues/$page"
cmp antes/index.php despues/index.php
phase=acceso
code="$(http_code "$origin/$page")"
echo "Acceso sin sesion: HTTP $code"
case "$code" in 302|303|401|403) ;; *) echo "::error::Acceso no autenticado no certificado"; exit 1;; esac
{
  echo "### Auditoria privada Excel unificado QA publicada"
  echo "URL: $origin/$page"
  echo "Motor y staging verificados por SHA/contenido; HTTP 403 confirmado."
  echo "index.php sin cambios. No se sustituyeron motores, cron, permisos, Excel ni Servicios."
  echo "Ingresar con sesion administrativa; instalar QA privada y probar Marketing 2026."
} >> "$GITHUB_STEP_SUMMARY"
echo "URL QA: $origin/$page"
