#!/usr/bin/env bash
set -euo pipefail
umask 077
: "${FTP_SERVER:?}" "${FTP_USERNAME:?}" "${FTP_PASSWORD:?}"
[[ "${GITHUB_REF:-}" == refs/heads/main ]]
tag="$GITHUB_RUN_ID-$GITHUB_RUN_ATTEMPT"
[[ "$tag" =~ ^[0-9]+-[0-9]+$ ]]
origin=https://portal.juanpablo.com.mx/dashboard
qa="dashboard-graficas-comparativas-qa-49327707179-1.js"
backup="respaldo-comparativas-$tag"
mkdir -p antes release verificado
ftp(){
 local label="$1" commands="$2" attempt
 for attempt in 1 2 3;do
   echo "FTPS: $label intento $attempt"
   if timeout --kill-after=5s 120s lftp -u "$FTP_USERNAME","$FTP_PASSWORD" "ftp://$FTP_SERVER:21" -e "set cmd:fail-exit yes; set ftp:passive-mode true; set ftp:ssl-force true; set ftp:ssl-protect-data true; set ftp:ssl-auth TLS; set ftp:sync-mode true; set ssl:verify-certificate yes; set ssl:check-hostname yes; set net:timeout 35; set net:max-retries 2; $commands; bye;";then return 0;fi
   if ((attempt<3));then sleep 8;fi
 done
 return 1
}
http_code(){
 curl -sS --retry 2 --connect-timeout 10 --max-time 25 -o /dev/null -w '%{http_code}' "$1"
}
# Refuse to promote anything other than the exact tested chart source.
git show 10a2819870e65592d41ea154afd85d46c7387bc6:ops/comparativas-produccion/comparativas.js > antes/comparativas-qa.js
cmp antes/comparativas-qa.js ops/comparativas-produccion/comparativas.js
git show 8be98fbeae131ec14accb9606d7b8dc923097b49:ops/comparativas-produccion/comparativas.js > antes/comparativas-base.js
node --check ops/comparativas-produccion/comparativas.js
node ops/comparativas-produccion/test-comparativas.cjs
ftp "leer entrada productiva e inventario" "get index.php -o antes/index.php; cls -a -1 > antes/lista.txt"
active="$(python3 ops/comparativas-produccion/construir-release-graficas.py inventory)"
[[ "$active" =~ ^dashboard-marketing-comparativas-[0-9]+-[0-9]+\.js$ ]]
ftp "leer activo vigente y activo QA aprobado" "get $active -o antes/$active; get $qa -o antes/$qa"
php -l antes/index.php
python3 ops/comparativas-produccion/construir-release-graficas.py build "$tag"
asset="$(cat release/asset.txt)"
[[ "$asset" == "dashboard-marketing-comparativas-$tag.js" ]]
node --check "release/$asset"
php -l release/index.php
for f in "$asset" "$backup";do
 if grep -Fxq "$f" antes/lista.txt || grep -Fxq "./$f" antes/lista.txt || grep -Fxq "$f/" antes/lista.txt;then echo "::error::Ruta existente; cancelar sin sobrescribir.";exit 1;fi
done
initial_code="$(http_code "$origin/")"
case "$initial_code" in 200|302|303|401|403) ;; *) echo "::error::Produccion no disponible antes de publicar: HTTP $initial_code";exit 1;;esac
# Backup under server-side deny-all access. Do not upload the private PHP entry
# to GitHub artifacts (public repository). Verify the protection with a probe first.
printf 'Require all denied\n' > antes/backup.htaccess
printf 'QA backup access check\n' > antes/probe.txt
ftp "crear carpeta nueva de respaldo protegido" "mkdir $backup; put antes/backup.htaccess -o $backup/.htaccess; put antes/probe.txt -o $backup/probe.txt; get $backup/.htaccess -o verificado/backup.htaccess"
cmp antes/backup.htaccess verificado/backup.htaccess
protected="$(http_code "$origin/$backup/probe.txt")"
case "$protected" in 403|404) ;; *) echo "::error::No se certifica la proteccion del respaldo: HTTP $protected";exit 1;;esac
sha256sum antes/index.php "antes/$active" | sed 's@  antes/@  @' > antes/sha256.txt
ftp "guardar respaldo exacto y verificar bytes" "put antes/index.php -o $backup/index.php; put antes/$active -o $backup/$active; put antes/sha256.txt -o $backup/sha256.txt; get $backup/index.php -o verificado/backup-index.php; get $backup/$active -o verificado/backup-active.js"
cmp antes/index.php verificado/backup-index.php
cmp "antes/$active" verificado/backup-active.js
for f in index.php "$active";do
 protected="$(http_code "$origin/$backup/$f")"
 case "$protected" in 403|404) ;; *) echo "::error::Respaldo no protegido; no activar cambios.";exit 1;;esac
done
echo "Respaldo protegido y verificado: $backup"
# Publish the new static resource first; the entry is still unchanged.
ftp "publicar activo versionado" "put release/$asset -o .$asset.upload; mv .$asset.upload $asset; get $asset -o verificado/$asset"
cmp "release/$asset" "verificado/$asset"
ftp "confirmar que nadie modifico los archivos vigentes" "get index.php -o verificado/index.before.php; get $active -o verificado/active.before.js"
cmp antes/index.php verificado/index.before.php
cmp "antes/$active" verificado/active.before.js
rollback(){
 if ftp "comprobar entrada para reversion" "get index.php -o verificado/index.actual.php";then
   if cmp -s antes/index.php verificado/index.actual.php;then return 0;fi
   if cmp -s release/index.php verificado/index.actual.php;then
     ftp "reponer index del respaldo exacto" "put antes/index.php -o .comparativas-$tag.rollback.php; mv .comparativas-$tag.rollback.php index.php; get index.php -o verificado/index.rollback.php" && cmp antes/index.php verificado/index.rollback.php
   else
     echo "::error::El index cambio externamente; no sobrescribir."
     return 1
   fi
 else
   return 1
 fi
}
failure(){
 echo "::error::Activacion o verificacion no exitosa; intentando reversion."
 if rollback;then echo "Entrada anterior verificada.";else echo "::error::Reversion no confirmada. Revisar respaldo protegido $backup.";fi
 exit 1
}
if ! ftp "activar unicamente referencia del JS aprobado" "put release/index.php -o .comparativas-$tag.upload.php; mv .comparativas-$tag.upload.php index.php; get index.php -o verificado/index.php";then failure;fi
if ! cmp -s release/index.php verificado/index.php;then failure;fi
if ! code="$(http_code "$origin/")";then failure;fi
if [[ "$code" != "$initial_code" ]];then echo "HTTP posterior $code distinto de $initial_code";failure;fi
if ! ftp "verificar integridad de activo anterior y nuevo" "get $active -o verificado/active.after.js; get $asset -o verificado/new.after.js";then failure;fi
if ! cmp -s "antes/$active" verificado/active.after.js || ! cmp -s "release/$asset" verificado/new.after.js;then failure;fi
echo "Produccion actualizada: $origin/ (HTTP $code). Activo QA identico. Fuentes y API intactas."
printf '### Graficas de comparativas en produccion\n\n%s/\n\nVersion QA aprobada: 10a2819 (publicacion QA 49327707179). El nuevo JS es identico byte a byte al de QA. Se modifico una sola referencia de index.php. Respaldo protegido en cPanel: %s. HTTP antes y despues: %s. Motores, cron, API, fuentes y permisos sin cambios. Requiere comprobacion visual desde una sesion autorizada.\n' "$origin" "$backup" "$code" >> "$GITHUB_STEP_SUMMARY"
