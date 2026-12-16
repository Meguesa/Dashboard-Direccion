#!/usr/bin/env bash
set -euo pipefail
umask 077
: "${FTP_SERVER:?}" "${FTP_USERNAME:?}" "${FTP_PASSWORD:?}"
[[ "${GITHUB_REF:-}" == refs/heads/main ]]
tag="$GITHUB_RUN_ID-$GITHUB_RUN_ATTEMPT"
[[ "$tag" =~ ^[0-9]+-[0-9]+$ ]]
origin=https://portal.juanpablo.com.mx/dashboard
backup="respaldo-parque-directo-$tag"
src=cpanel-preview-20261105/dashboard-egresos-preview
builder=ops/servicios-parque-produccion/construir.py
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
http_code(){ curl -sS --retry 2 --connect-timeout 10 --max-time 25 -o /dev/null -w '%{http_code}' "$1"; }
ftp "leer entrada productiva e inventario" "get index.php -o antes/index.php; cls -a -1 > antes/lista.txt"
php -l antes/index.php
python3 "$builder" inventory antes/index.php > antes/activos.txt
mapfile -t activos < antes/activos.txt
[[ "${#activos[@]}" == 4 ]]
readcmd="" 
for line in "${activos[@]}";do
 read -r kind old <<<"$line"
 [[ "$kind" =~ ^(app|graph|servicios-capillas-directos|dashboard-daily-calendar)$ ]]
 [[ "$old" =~ ^[a-zA-Z0-9_-]+\.js$ ]]
 readcmd+="get $old -o antes/$old; "
done
ftp "obtener los cuatro activos vigentes" "$readcmd"
python3 "$builder" build antes release "$tag"
php -l release/index.php
# Execute synthetic regressions against the actual patched production resources.
testroot="$(mktemp -d)"
mkdir -p "$testroot/tests" "$testroot/$src"
for line in "${activos[@]}";do
 read -r kind old <<<"$line"
 new="$kind-parque-directo-$tag.js"
 node --check "release/$new"
 cp "release/$new" "$testroot/$src/$kind.js"
done
cp tests/test_servicios_parque_directos.js "$testroot/tests/"
TZ=America/Monterrey node "$testroot/tests/test_servicios_parque_directos.js"
rm -rf "$testroot"
for f in "$backup" release/*.js;do
 f="${f##*/}"
 if grep -Fxq "$f" antes/lista.txt || grep -Fxq "./$f" antes/lista.txt || grep -Fxq "$f/" antes/lista.txt;then
  echo "::error::Ruta existente. Cancelar sin sobrescribir.";exit 1
 fi
done
initial_code="$(http_code "$origin/")"
case "$initial_code" in 200|302|303|401|403) ;; *) echo "::error::HTTP inicial $initial_code";exit 1;;esac
# Protected exact backup in cPanel only, never a public GitHub artifact.
printf 'Require all denied\n' > antes/backup.htaccess
printf 'QA backup access check\n' > antes/probe.txt
ftp "crear respaldo protegido" "mkdir $backup; put antes/backup.htaccess -o $backup/.htaccess; put antes/probe.txt -o $backup/probe.txt; get $backup/.htaccess -o verificado/backup.htaccess"
cmp antes/backup.htaccess verificado/backup.htaccess
case "$(http_code "$origin/$backup/probe.txt")" in 403|404) ;; *) echo "::error::Respaldo no protegido";exit 1;;esac
cmd="put antes/index.php -o $backup/index.php; get $backup/index.php -o verificado/backup-index.php; "
for line in "${activos[@]}";do
 read -r kind old <<<"$line"
 cmd+="put antes/$old -o $backup/$old; get $backup/$old -o verificado/backup-$old; "
done
ftp "guardar y verificar respaldo de activos" "$cmd"
cmp antes/index.php verificado/backup-index.php
for line in "${activos[@]}";do
 read -r kind old <<<"$line"
 cmp "antes/$old" "verificado/backup-$old"
 case "$(http_code "$origin/$backup/$old")" in 403|404) ;; *) exit 1;;esac
done
case "$(http_code "$origin/$backup/index.php")" in 403|404) ;; *) exit 1;;esac
echo "Respaldo protegido verificado: $backup"
# Upload new assets first. Only switch index when all hashes match.
cmd=""
for line in "${activos[@]}";do
 read -r kind old <<<"$line"
 new="$kind-parque-directo-$tag.js"
 cmd+="put release/$new -o .$new.upload; mv .$new.upload $new; get $new -o verificado/$new; "
done
ftp "publicar cuatro activos versionados" "$cmd"
for line in "${activos[@]}";do
 read -r kind old <<<"$line"
 new="$kind-parque-directo-$tag.js"
 cmp "release/$new" "verificado/$new"
done
ftp "comprobar que los activos vigentes no cambiaron" "get index.php -o verificado/index.before.php; ${readcmd//antes\//verificado\/}"
cmp antes/index.php verificado/index.before.php
for line in "${activos[@]}";do
 read -r kind old <<<"$line"
 cmp "antes/$old" "verificado/$old"
done
rollback(){
 if ftp "comprobar entrada para reversion" "get index.php -o verificado/index.actual.php";then
   if cmp -s antes/index.php verificado/index.actual.php;then return 0;fi
   if cmp -s release/index.php verificado/index.actual.php;then
     ftp "reponer index exacto" "put antes/index.php -o .parque-$tag.rollback.php; mv .parque-$tag.rollback.php index.php; get index.php -o verificado/index.rollback.php" && cmp antes/index.php verificado/index.rollback.php
   else
     echo "::error::El index cambió externamente; no sobrescribir.";return 1
   fi
 else return 1;fi
}
failure(){
 echo "::error::Activacion o verificacion no exitosa; intentando reversion."
 if rollback;then echo "Entrada anterior restaurada o intacta.";else echo "::error::Reversión no confirmada. Respaldo $backup.";fi
 exit 1
}
if ! ftp "activar referencias de servicios" "put release/index.php -o .parque-$tag.upload.php; mv .parque-$tag.upload.php index.php; get index.php -o verificado/index.php";then failure;fi
cmp -s release/index.php verificado/index.php || failure
code="$(http_code "$origin/")" || failure
[[ "$code" == "$initial_code" ]] || failure
cmd=""
for line in "${activos[@]}";do
 read -r kind old <<<"$line"
 new="$kind-parque-directo-$tag.js"
 cmd+="get $old -o verificado/after-$old; get $new -o verificado/after-$new; "
done
ftp "verificar integridad posterior" "$cmd" || failure
for line in "${activos[@]}";do
 read -r kind old <<<"$line"
 new="$kind-parque-directo-$tag.js"
 cmp -s "antes/$old" "verificado/after-$old" || failure
 cmp -s "release/$new" "verificado/after-$new" || failure
done
printf 'Produccion actualizada: %s/ HTTP %s. Respaldo protegido %s.\n' "$origin" "$code" "$backup"
printf '### Servicios directos de Parque\n\nProducción: %s/ (HTTP %s). Cuatro JS versionados y cambios de referencias validados; respaldo protegido %s. Capillas, motores financieros, API y cron intactos. Pendiente comprobar sesión autenticada y permisos Graph.\n' "$origin" "$code" "$backup" >> "$GITHUB_STEP_SUMMARY"
