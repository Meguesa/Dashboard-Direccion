#!/usr/bin/env bash
set -euo pipefail
umask 077
: "${FTP_SERVER:?}" "${FTP_USERNAME:?}" "${FTP_PASSWORD:?}"
page="$(cat paquete/ruta.txt)"
[[ "$page" == "control-excel-unificado-qa-20261211-$GITHUB_RUN_ID-$GITHUB_RUN_ATTEMPT.php" ]]
[[ "$page" =~ ^control-excel-unificado-qa-20261211-[0-9]+-[0-9]+\.php$ ]]
mkdir -p antes despues
origin=https://portal.juanpablo.com.mx/dashboard
ftp(){
 local cmds="$1" attempt
 for attempt in 1 2 3; do
  if timeout --kill-after=5s 90s lftp -u "$FTP_USERNAME","$FTP_PASSWORD" "ftp://$FTP_SERVER:21" -e "set cmd:fail-exit yes; set ftp:passive-mode true; set ftp:ssl-force true; set ftp:ssl-protect-data true; set ftp:ssl-auth TLS; set ssl:verify-certificate yes; set ssl:check-hostname yes; set net:timeout 30; set net:max-retries 2; $cmds; bye;"; then return 0; fi
  if ((attempt<3)); then sleep 8; fi
 done
 return 1
}
ftp "cls -1 > antes/lista.txt; get index.php -o antes/index.php"
test -s antes/index.php
if grep -Fxq "$page" antes/lista.txt; then echo "Ruta preexistente; no sobrescribir"; exit 1; fi
ftp "put paquete/$page -o .$page.upload.php; mv .$page.upload.php $page; get $page -o despues/$page; get index.php -o despues/index.php"
cmp "paquete/$page" "despues/$page"
cmp antes/index.php despues/index.php
code="$(curl -sS --retry 2 --connect-timeout 10 --max-time 20 -o /dev/null -w '%{http_code}' "$origin/$page")"
echo "Acceso sin sesion: HTTP $code"
case "$code" in 302|303|401|403) ;; *) echo "Acceso no autenticado no certificado"; exit 1;; esac
echo "URL QA: $origin/$page"
echo "index.php intacto. No se subieron motores, caches, cron ni datos reales."
