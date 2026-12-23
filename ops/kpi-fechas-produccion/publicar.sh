#!/usr/bin/env bash
set -euo pipefail
umask 077
: "${FTP_SERVER:?}" "${FTP_USERNAME:?}" "${FTP_PASSWORD:?}"
[[ "${GITHUB_REF:-}" == refs/heads/main ]]
tag="$GITHUB_RUN_ID-$GITHUB_RUN_ATTEMPT"
[[ "$tag" =~ ^[0-9]+-[0-9]+$ ]]
origin=https://portal.juanpablo.com.mx/dashboard
root=ops/kpi-fechas-produccion
asset=kpi-fechas-produccion-v1.js
backup="respaldo-kpi-fechas-$tag"
mkdir -p antes release verificado
ftp(){
  echo "FTPS: $1"
  timeout --kill-after=5s 120s lftp -u "$FTP_USERNAME","$FTP_PASSWORD" "ftp://$FTP_SERVER:21" -e "set cmd:fail-exit yes; set ftp:passive-mode true; set ftp:ssl-force true; set ftp:ssl-protect-data true; set ftp:ssl-auth TLS; set ftp:sync-mode true; set ssl:verify-certificate yes; set ssl:check-hostname yes; set net:timeout 30; set net:max-retries 2; $2; bye;"
}
http_code(){ curl -sS --connect-timeout 10 --max-time 35 -o /dev/null -w '%{http_code}' "$1"; }
ftp "respaldar entrada actual" "get index.php -o antes/index.php; cls -a -1 > antes/lista.txt"
php -l antes/index.php
python3 "$root/build.py" antes/index.php release
php -l release/index.php
node --check "release/$asset"
printf 'Require all denied\n' > antes/backup.htaccess
printf 'protected\n' > antes/probe.txt
ftp "proteger respaldo" "mkdir $backup; put antes/backup.htaccess -o $backup/.htaccess; put antes/probe.txt -o $backup/probe.txt; get $backup/.htaccess -o verificado/backup.htaccess"
cmp antes/backup.htaccess verificado/backup.htaccess
[[ "$(http_code "$origin/$backup/probe.txt")" == 403 ]]
ftp "guardar entrada anterior" "put antes/index.php -o $backup/index.php; get $backup/index.php -o verificado/index.backup.php"
cmp antes/index.php verificado/index.backup.php
if grep -Fxq "$asset" antes/lista.txt || grep -Fxq "./$asset" antes/lista.txt; then
  ftp "verificar recurso existente" "get $asset -o verificado/$asset"
else
  ftp "publicar recurso versionado" "put release/$asset -o .$asset.$tag.upload.php; mv .$asset.$tag.upload.php $asset; get $asset -o verificado/$asset"
fi
cmp "release/$asset" "verificado/$asset"
curl -fsS --connect-timeout 10 --max-time 35 "$origin/$asset?revision=$tag" -o verificado/asset.http.js
cmp "release/$asset" verificado/asset.http.js
ftp "revalidar entrada actual" "get index.php -o verificado/index.current.php"
cmp antes/index.php verificado/index.current.php
if ! cmp -s antes/index.php release/index.php; then
  ftp "preparar entrada" "put release/index.php -o .kpi-fechas-$tag.php; get .kpi-fechas-$tag.php -o verificado/index.stage.php"
  cmp release/index.php verificado/index.stage.php
  ftp "activar entrada" "mv .kpi-fechas-$tag.php index.php; get index.php -o verificado/index.final.php"
  cmp release/index.php verificado/index.final.php
fi
case "$(http_code "$origin/")" in 200|302|303|401|403) ;; *)
  echo "::error::HTTP no validado; verificar identidad antes de revertir."
  ftp "comparar entrada" "get index.php -o verificado/index.rollback-check.php"
  if cmp -s release/index.php verificado/index.rollback-check.php; then
    ftp "reponer entrada anterior" "put antes/index.php -o .kpi-fechas-rollback-$tag.php; mv .kpi-fechas-rollback-$tag.php index.php; get index.php -o verificado/index.rollback.php"
    cmp antes/index.php verificado/index.rollback.php
  fi
  exit 1;;
esac
printf '### Fechas KPI publicadas\n\n- Recurso JS verificado por FTPS y HTTP.\n- Router respaldado y validado; conserva Marketing.\n- Sin cambios en motores, permisos ni cron.\n- Respaldo protegido: %s/index.php.\n' "$backup" >> "$GITHUB_STEP_SUMMARY"
