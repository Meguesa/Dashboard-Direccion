#!/usr/bin/env bash
set -euo pipefail
umask 077
: "${FTP_SERVER:?}" "${FTP_USERNAME:?}" "${FTP_PASSWORD:?}"
tag="$GITHUB_RUN_ID-$GITHUB_RUN_ATTEMPT"
[[ "$tag" =~ ^[0-9]+-[0-9]+$ ]]
origin=https://portal.juanpablo.com.mx/dashboard
page="dashboard-finanzas-unificado-qa-$tag.php"
api="datos-finanzas-unificado-qa-$tag.php"
test -s "paquete/$page" && test -s "paquete/$api"
mkdir -p verificado
ftp(){
 local label="$1" cmds="$2" attempt
 for attempt in 1 2 3; do
  echo "FTPS: $label intento $attempt"
  if timeout --kill-after=5s 120s lftp -u "$FTP_USERNAME","$FTP_PASSWORD" "ftp://$FTP_SERVER:21" -e "set cmd:fail-exit yes; set ftp:passive-mode true; set ftp:ssl-force true; set ftp:ssl-protect-data true; set ftp:ssl-auth TLS; set ftp:sync-mode true; set ssl:verify-certificate yes; set ssl:check-hostname yes; set net:timeout 35; set net:max-retries 2; $cmds; bye;"; then return 0;fi
  if ((attempt<3));then sleep 10;fi
 done
 return 1
}
# No download or modification of index.php; only two named, versioned QA entry points.
ftp "inventario remoto" "cls -1 > verificado/lista.txt"
for f in "$api" "$page";do
 if grep -Fxq "$f" verificado/lista.txt;then echo "Ruta QA preexistente: cancelar";exit 1;fi
 ftp "publicar y comprobar $f" "put paquete/$f -o .$f.upload.php; mv .$f.upload.php $f; get $f -o verificado/$f"
 cmp "paquete/$f" "verificado/$f"
 code="$(curl -sS --retry 2 --connect-timeout 10 --max-time 25 -o /dev/null -w '%{http_code}' "$origin/$f")"
 echo "Acceso sin sesion $f: HTTP $code"
 case "$code" in 302|303|401|403) ;; *) echo "Acceso no autenticado no certificado";exit 1;;esac
done
echo "URL QA: $origin/$page"
echo "Solo dos rutas nuevas. No se descargaron ni modificaron archivos productivos, motores, caches ni cron."
printf '### QA Finanzas · referencia verificada 10/12/2026\n\n%s\n\nPublicadas únicamente dos rutas nuevas autenticadas. Verificar preflight de activos desde la sesión QA.\n' "$origin/$page" >> "$GITHUB_STEP_SUMMARY"
