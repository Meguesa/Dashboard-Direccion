#!/usr/bin/env bash
set -euo pipefail
umask 077
: "${FTP_SERVER:?}" "${FTP_USERNAME:?}" "${FTP_PASSWORD:?}"
APP=app-modalidad-ventas-capillas-20261210-v1.js
YOY=dashboard-yoy-comparison-capillas-20261203-v1.js
GRAPH=graph-servicios-capillas-mensual-20261203-v1.js
API=datos-excel-unificado-20261211-v1.php
ORIGIN=https://portal.juanpablo.com.mx/dashboard
tag="$GITHUB_RUN_ID-$GITHUB_RUN_ATTEMPT"
[[ "$tag" =~ ^[0-9]+-[0-9]+$ ]]
ftp(){
 local label="$1" commands="$2" attempt
 for attempt in 1 2 3; do
   echo "FTPS: $label (intento $attempt)"
   if timeout --kill-after=5s 120s lftp -u "$FTP_USERNAME","$FTP_PASSWORD" "ftp://$FTP_SERVER:21" -e "set cmd:fail-exit yes; set ftp:passive-mode true; set ftp:ssl-force true; set ftp:ssl-protect-data true; set ftp:ssl-auth TLS; set ftp:sync-mode true; set ssl:verify-certificate yes; set ssl:check-hostname yes; set net:timeout 35; set net:max-retries 2; $commands; bye;"; then return 0; fi
   if ((attempt<3)); then sleep 8; fi
 done
 return 1
}
mkdir -p antes release verificado
if [[ "$1" == prepare ]]; then
 ftp "respaldo de scripts vigentes" "get $APP -o antes/$APP; get $YOY -o antes/$YOY; get $GRAPH -o antes/$GRAPH; cls -1 > antes/lista.txt"
 for f in "$APP" "$YOY" "$GRAPH"; do test -s "antes/$f"; done
 if grep -Fxq "$API" antes/lista.txt; then echo "El endpoint ya existe; no se sobrescribe."; exit 1; fi
 sha256sum "antes/$APP" "antes/$YOY" "antes/$GRAPH" > antes.sha256
 python3 ops/release-excel-unificado/construir.py
 node --check "release/$APP"
 node --check "release/$YOY"
 php -l "release/$API"
 php "release/$API" --test fuente/qa/excel-unificado/motor-excel.php
 exit 0
fi
[[ "$1" == deploy ]]
# The published interface remains the existing index. Preserve the exact current assets.
ftp "verificar que no hubo cambios desde el respaldo" "get $APP -o verificado/$APP.before; get $YOY -o verificado/$YOY.before; get $GRAPH -o verificado/$GRAPH.before"
for f in "$APP" "$YOY" "$GRAPH"; do cmp "antes/$f" "verificado/$f.before"; done
publish(){
 local f="$1"
 ftp "publicar $f" "put release/$f -o .$f.$tag.tmp; mv .$f.$tag.tmp $f; get $f -o verificado/$f" && cmp "release/$f" "verificado/$f"
}
# Publish the authenticated, read-only data API before the application uses it.
publish "$API"
code="$(curl -sS --retry 2 --connect-timeout 10 --max-time 25 -o /dev/null -w '%{http_code}' "$ORIGIN/$API?area=comercial&modo=integracion")"
case "$code" in 302|303|401|403) ;; *) echo "Acceso no autenticado no certificado: $code"; exit 1;; esac
echo "Acceso no autenticado API comercial: HTTP $code"
code="$(curl -sS --retry 2 --connect-timeout 10 --max-time 25 -o /dev/null -w '%{http_code}' "$ORIGIN/$API?area=marketing&modo=datos")"
case "$code" in 302|303|401|403) ;; *) echo "Acceso no autenticado no certificado: $code"; exit 1;; esac
echo "Acceso no autenticado API marketing: HTTP $code"
rollback(){
 local f
 for f in "$APP" "$YOY"; do
   if ftp "comprobar $f antes de revertir" "get $f -o verificado/$f.actual"; then
     if cmp -s "antes/$f" "verificado/$f.actual"; then continue; fi
     if cmp -s "release/$f" "verificado/$f.actual"; then
       ftp "restaurar respaldo $f" "put antes/$f -o .$f.$tag.rollback; mv .$f.$tag.rollback $f; get $f -o verificado/$f.rollback" && cmp "antes/$f" "verificado/$f.rollback" || echo "::error::Restauracion no confirmada: $f"
     else
       echo "::error::El archivo cambio externamente: $f; no se sobrescribe."
     fi
   else
     echo "::error::No se pudo comprobar $f; revisar estado remoto."
   fi
 done
}
# The comparator change is inert until the application activates authorized data.
if ! publish "$YOY" || ! publish "$APP"; then rollback; exit 1; fi
code="$(curl -sS --retry 2 --connect-timeout 10 --max-time 25 -o /dev/null -w '%{http_code}' "$ORIGIN/")" || { rollback; exit 1; }
case "$code" in 200|302|303|401|403) ;; *) echo "Respuesta del Dashboard no valida: $code"; rollback; exit 1;; esac
echo "Publicacion productiva: HTTP $code. Scripts y API verificados. Index, Finanzas, Operaciones y cron sin cambios."
printf '### Dashboard Dirección publicado\n\n%s/\n\nComercial 2026 y Marketing: datos Excel unificados según autorización existente. Respaldo previo conservado. Los otros módulos mantienen su fuente actual. Sin cambio de cron; la antigüedad de los cortes se muestra en pantalla.\n' "$ORIGIN" >> "$GITHUB_STEP_SUMMARY"
