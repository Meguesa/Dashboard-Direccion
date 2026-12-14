#!/usr/bin/env bash
set -euo pipefail
umask 077
: "${FTP_SERVER:?}" "${FTP_USERNAME:?}" "${FTP_PASSWORD:?}"
tag="$GITHUB_RUN_ID-$GITHUB_RUN_ATTEMPT"
[[ "$tag" =~ ^[0-9]+-[0-9]+$ ]]
origin=https://portal.juanpablo.com.mx/dashboard
mkdir -p antes qa-release verificado
ftp(){
 local label="$1" commands="$2" attempt
 for attempt in 1 2 3;do
   echo "FTPS: $label intento $attempt"
   if timeout --kill-after=5s 120s lftp -u "$FTP_USERNAME","$FTP_PASSWORD" "ftp://$FTP_SERVER:21" -e "set cmd:fail-exit yes; set ftp:passive-mode true; set ftp:ssl-force true; set ftp:ssl-protect-data true; set ftp:ssl-auth TLS; set ftp:sync-mode true; set ssl:verify-certificate yes; set ssl:check-hostname yes; set net:timeout 35; set net:max-retries 2; $commands; bye;";then return 0;fi
   if ((attempt<3));then sleep 8;fi
 done
 return 1
}
# Read-only baseline from the parent of the chart commit, pinned by SHA.
git show 8be98fbeae131ec14accb9606d7b8dc923097b49:ops/comparativas-produccion/comparativas.js > antes/comparativas-base.js
node --check ops/comparativas-produccion/comparativas.js
node ops/comparativas-produccion/test-comparativas.cjs
ftp "leer entrada productiva e inventario" "get index.php -o antes/index.php; cls -a -1 > antes/lista.txt"
active="$(python3 ops/comparativas-produccion/construir-qa.py inventory)"
[[ "$active" =~ ^dashboard-marketing-comparativas-[0-9]+-[0-9]+\.js$ ]]
ftp "leer activo productivo sin modificarlo" "get $active -o antes/$active"
php -l antes/index.php
python3 ops/comparativas-produccion/construir-qa.py build "$tag"
asset="$(cat qa-release/asset.txt)"
page="$(cat qa-release/page.txt)"
[[ "$asset" == "dashboard-graficas-comparativas-qa-$tag.js" ]]
[[ "$page" == "dashboard-comparativas-qa-$tag.php" ]]
node --check "qa-release/$asset"
php -l "qa-release/$page"
for f in "$asset" "$page";do
 if grep -Fxq "$f" antes/lista.txt || grep -Fxq "./$f" antes/lista.txt;then echo "::error::Ruta QA preexistente. No sobrescribir.";exit 1;fi
done
# Before publishing anything, verify production still matches the captured snapshot.
ftp "verificar snapshot productivo" "get index.php -o verificado/index.before.php; get $active -o verificado/active.before.js"
cmp antes/index.php verificado/index.before.php
cmp "antes/$active" verificado/active.before.js
# Publish only two new paths. The existing private caches, APIs and index are never written.
ftp "publicar activo QA nuevo" "put qa-release/$asset -o .$asset.upload; mv .$asset.upload $asset; get $asset -o verificado/$asset"
cmp "qa-release/$asset" "verificado/$asset"
ftp "publicar vista QA autenticada" "put qa-release/$page -o .$page.upload.php; mv .$page.upload.php $page; get $page -o verificado/$page"
cmp "qa-release/$page" "verificado/$page"
code="$(curl -sS --retry 2 --connect-timeout 10 --max-time 25 -o /dev/null -w '%{http_code}' "$origin/$page")"
case "$code" in
 302|303|401|403) ;;
 *) echo "::error::QA sin sesion no certificado, HTTP $code"; ftp "retirar vista QA nueva no certificada" "rm $page";exit 1;;
esac
ftp "verificar produccion intacta" "get index.php -o verificado/index.after.php; get $active -o verificado/active.after.js"
cmp antes/index.php verificado/index.after.php
cmp "antes/$active" verificado/active.after.js
echo "QA autenticado: $origin/$page"
echo "index.php y activo de produccion identicos antes y despues."
printf '### Vista QA de gráficas\n\n%s\n\nAcceso sin sesión: HTTP %s. Se publicaron solo dos rutas nuevas. Entrada y JS de producción verificados byte a byte. Abrir con sesión de administrador para validar visualmente. No se modificaron motores, API, cron ni fuentes.\n' "$origin/$page" "$code" >> "$GITHUB_STEP_SUMMARY"
