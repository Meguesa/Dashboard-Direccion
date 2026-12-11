#!/usr/bin/env bash
set -euo pipefail
umask 077
: "${FTP_SERVER:?}" "${FTP_USERNAME:?}" "${FTP_PASSWORD:?}"
tag="$GITHUB_RUN_ID-$GITHUB_RUN_ATTEMPT"
[[ "$tag" =~ ^[0-9]+-[0-9]+$ ]]
origin=https://portal.juanpablo.com.mx/dashboard
ftp(){
 local label="$1" commands="$2" attempt
 for attempt in 1 2 3;do
   echo "FTPS: $label intento $attempt"
   if timeout --kill-after=5s 120s lftp -u "$FTP_USERNAME","$FTP_PASSWORD" "ftp://$FTP_SERVER:21" -e "set cmd:fail-exit yes; set ftp:passive-mode true; set ftp:ssl-force true; set ftp:ssl-protect-data true; set ftp:ssl-auth TLS; set ftp:sync-mode true; set ssl:verify-certificate yes; set ssl:check-hostname yes; set net:timeout 35; set net:max-retries 2; $commands; bye;";then return 0;fi
   if ((attempt<3));then sleep 8;fi
 done
 return 1
}
mkdir -p antes release verificado
if [[ "$1" == prepare ]];then
 ftp "leer entrada productiva y catalogo" "get index.php -o antes/index.php; cls -a -1 > antes/lista.txt"
 python3 - <<'PY'
from pathlib import Path
import re
p=Path("antes/index.php")
s=p.read_bytes().decode("utf-8")
matches=re.findall(r'/dashboard/(dashboard-marketing-comparativas-\d+-\d+\.js)',s)
if len(matches)!=1 or "JJP_MARKETING_EXCEL_LIVE" not in s:
    raise RuntimeError("Marketing vigente no identificado; no se modifica produccion")
Path("antes/activo.txt").write_text(matches[0]+"\n")
print("Marketing vigente:",matches[0])
PY
 active="$(cat antes/activo.txt)"
 [[ "$active" =~ ^dashboard-marketing-comparativas-[0-9]+-[0-9]+\.js$ ]]
 ftp "respaldar lector Marketing vigente" "get $active -o antes/$active"
 test -s "antes/$active"
 sha256sum antes/index.php "antes/$active" > antes.sha256
 php -l antes/index.php
 python3 ops/comparativas-produccion/construir.py "$tag"
 asset="$(cat release/activo.txt)"
 node --check "release/$asset"
 node ops/comparativas-produccion/test-comparativas.cjs
 api="$(cat release/api.txt)"
 [[ "$api" == "comparativa-contratos-$tag.php" ]]
 php -l "release/$api"
 php "release/$api" --test
 if grep -Fxq "$api" antes/lista.txt || grep -Fxq "./$api" antes/lista.txt;then echo "API preexistente; cancelar.";exit 1;fi
 php -l release/index.php
 if grep -Fxq "$asset" antes/lista.txt || grep -Fxq "./$asset" antes/lista.txt;then echo "Activo preexistente; cancelar.";exit 1;fi
 exit 0
fi
[[ "$1" == deploy ]]
active="$(cat antes/activo.txt)"
asset="$(cat release/activo.txt)"
[[ "$active" =~ ^dashboard-marketing-comparativas-[0-9]+-[0-9]+\.js$ ]]
[[ "$asset" == "dashboard-marketing-comparativas-$tag.js" ]]
api="$(cat release/api.txt)"
[[ "$api" == "comparativa-contratos-$tag.php" ]]
ftp "publicar agregados contractuales autenticados" "put release/$api -o .$api.upload.php; mv .$api.upload.php $api; get $api -o verificado/$api"
cmp "release/$api" "verificado/$api"
code="$(curl -sS --retry 2 --connect-timeout 10 --max-time 25 -o /dev/null -w '%{http_code}' "$origin/$api")"
case "$code" in 302|303|401|403) ;; *) echo "API sin sesion no certificada HTTP $code";exit 1;;esac
ftp "publicar activo versionado" "put release/$asset -o .$asset.upload; mv .$asset.upload $asset; get $asset -o verificado/$asset"
cmp "release/$asset" "verificado/$asset"
ftp "comprobar entrada y lector previos" "get index.php -o verificado/index.before.php; get $active -o verificado/$active"
cmp antes/index.php verificado/index.before.php
cmp "antes/$active" "verificado/$active"
rollback(){
 if ftp "comprobar entrada antes de revertir" "get index.php -o verificado/index.actual.php";then
   if cmp -s antes/index.php verificado/index.actual.php;then return 0;fi
   if cmp -s release/index.php verificado/index.actual.php;then
     ftp "reponer respaldo exacto" "put antes/index.php -o .comparativas-$tag.rollback.php; mv .comparativas-$tag.rollback.php index.php; get index.php -o verificado/index.rollback.php" && cmp antes/index.php verificado/index.rollback.php
   else
     echo "::error::El index cambio externamente; no sobrescribir."
     return 1
   fi
 fi
}
if ! ftp "activar comparativas en Dashboard existente" "put release/index.php -o .comparativas-$tag.upload.php; mv .comparativas-$tag.upload.php index.php; get index.php -o verificado/index.php" || ! cmp -s release/index.php verificado/index.php;then
 rollback || true
 exit 1
fi
code="$(curl -sS --retry 2 --connect-timeout 10 --max-time 25 -o /dev/null -w '%{http_code}' "$origin/")" || { rollback || true; exit 1; }
case "$code" in 200|302|303|401|403) ;; *) echo "::error::Dashboard HTTP $code";rollback || true;exit 1;;esac
echo "Comparativas y Marketing publicados; entrada y activo verificados. HTTP $code."
printf '### Comparativas en producción\n\n%s/\n\nSe eliminó el aviso amarillo de Marketing y se agregó un selector por área. La página habitual conserva sus permisos, fuentes, diseño restante, datos y cron. Respaldo exacto de los archivos anteriores conservado.\n' "$origin" >> "$GITHUB_STEP_SUMMARY"
