#!/usr/bin/env bash
set -euo pipefail
umask 077
: "${FTP_SERVER:?}" "${FTP_USERNAME:?}" "${FTP_PASSWORD:?}"
[[ "${GITHUB_REF:-}" == refs/heads/main ]]
tag="$GITHUB_RUN_ID-$GITHUB_RUN_ATTEMPT"
[[ "$tag" =~ ^[0-9]+-[0-9]+$ ]]
origin=https://portal.juanpablo.com.mx/dashboard
backup="respaldo-parque-directo-49902094486-1"
src=cpanel-preview-20261105/dashboard-egresos-preview
builder=ops/servicios-parque-produccion/construir.py
mkdir -p antes release verificado
ftp(){
 local label="$1" commands="$2" attempt
 for attempt in 1 2 3;do
   echo "FTPS: $label intento $attempt"
   if timeout --kill-after=5s 120s lftp -u "$FTP_USERNAME","$FTP_PASSWORD" "ftp://$FTP_SERVER:21" -e "set cmd:fail-exit yes; set ftp:passive-mode true; set ftp:ssl-force true; set ftp:ssl-protect-data true; set ftp:ssl-auth TLS; set ftp:sync-mode true; set ssl:verify-certificate yes; set ssl:check-hostname yes; set net:timeout 35; set net:max-retries 2; $commands; bye;";then return 0;fi
   if ((attempt<3));then sleep 90;fi
 done
 return 1
}
# Data transfers via a separate libcurl FTPS client. Do not weaken TLS or
# re-upload an asset just because the read-back connection failed.
ftps_transfer(){
 local method="$1" localfile="$2" remote="$3" attempt
 [[ "$remote" =~ ^[A-Za-z0-9._/-]+$ && "$remote" != *..* && "$remote" != /* ]] || return 2
 local url="ftp://$FTP_SERVER:21/$remote"
 local args=(--silent --show-error --ssl-reqd --ftp-pasv --ftp-skip-pasv-ip
   --connect-timeout 15 --max-time 65 --user "$FTP_USERNAME:$FTP_PASSWORD")
 for attempt in 1 2 3;do
   echo "FTPS curl: $method $remote intento $attempt"
   if [[ "$method" == get ]];then
     if curl "${args[@]}" --output "$localfile.part" "$url";then
       mv -f "$localfile.part" "$localfile"; return 0
     fi
     rm -f "$localfile.part"
   elif [[ "$method" == put ]];then
     if curl "${args[@]}" --upload-file "$localfile" "$url";then return 0;fi
   else return 2;fi
   if ((attempt<3));then sleep $((90*attempt));fi
 done
 return 1
}
http_code(){ curl -sS --retry 2 --connect-timeout 10 --max-time 25 -o /dev/null -w '%{http_code}' "$1"; }
# Reuse the protected and byte-verified backup from the prior attempt.
# Do not overwrite production if ANY original file has changed meanwhile.
case "$(http_code "$origin/$backup/respaldo-original.tar.gz")" in 403|404) ;; *) exit 1;;esac
ftps_transfer get verificado/respaldo-original.tar.gz "$backup/respaldo-original.tar.gz"
tar -xzf verificado/respaldo-original.tar.gz -C antes
(cd antes && sha256sum -c manifest.sha256)
php -l antes/index.php
python3 "$builder" inventory antes/index.php > antes/activos.txt
mapfile -t activos < antes/activos.txt
[[ "${#activos[@]}" == 4 ]]
# Static JS may be served directly via HTTPS. Compare actual bytes, not just
# HTTP status; if the portal requires auth or returns another document, FTPS.
check_static(){
 local expected="$1" name="$2" tmp="$3"
 if curl --silent --show-error --fail --connect-timeout 10 --max-time 20     --output "$tmp" "$origin/$name?verify=$tag" && cmp -s "$expected" "$tmp";then
   echo "HTTPS verificado: $name";return 0
 fi
 rm -f "$tmp"
 ftps_transfer get "$tmp" "$name" && cmp "$expected" "$tmp"
}
ftps_transfer get verificado/index.before.php index.php
cmp antes/index.php verificado/index.before.php
for line in "${activos[@]}";do
 read -r kind old <<<"$line"
 [[ "$kind" =~ ^(app|graph|servicios-capillas-directos|dashboard-daily-calendar)$ ]]
 [[ "$old" =~ ^[a-zA-Z0-9_-]+\.js$ ]]
 check_static "antes/$old" "$old" "verificado/$old"
done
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
initial_code="$(http_code "$origin/")"
case "$initial_code" in 200|302|303|401|403) ;; *) exit 1;;esac
# Every destination is unique to this run and has no current references.
# Upload all four assets in one FTPS session, then compare via HTTPS where
# accessible. No repeated backup transfers or new backup directories.
cmd=""
for line in "${activos[@]}";do
 read -r kind old <<<"$line"
 new="$kind-parque-directo-$tag.js"
 cmd+="put release/$new -o $new; "
done
ftp "cargar los cuatro activos preparados" "$cmd"
for line in "${activos[@]}";do
 read -r kind old <<<"$line"
 new="$kind-parque-directo-$tag.js"
 check_static "release/$new" "$new" "verificado/$new"
done
rollback(){
 if ftps_transfer get verificado/index.actual.php index.php;then
   if cmp -s antes/index.php verificado/index.actual.php;then return 0;fi
   if cmp -s release/index.php verificado/index.actual.php;then
     ftps_transfer put antes/index.php ".parque-$tag.rollback.php" && ftp "reponer index exacto" "mv .parque-$tag.rollback.php index.php" && ftps_transfer get verificado/index.rollback.php index.php && cmp antes/index.php verificado/index.rollback.php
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
ftps_transfer put release/index.php ".parque-$tag.upload.php"
ftps_transfer get verificado/index.staged.php ".parque-$tag.upload.php"
cmp release/index.php verificado/index.staged.php
# Recheck actual entry once more prior to the atomic rename.
ftps_transfer get verificado/index.before-activate.php index.php
cmp antes/index.php verificado/index.before-activate.php
if ! ftp "activar referencias atomicas" "mv .parque-$tag.upload.php index.php";then failure;fi
ftps_transfer get verificado/index.php index.php || failure
cmp -s release/index.php verificado/index.php || failure
code="$(http_code "$origin/")" || failure
[[ "$code" == "$initial_code" ]] || failure
for line in "${activos[@]}";do
 read -r kind old <<<"$line"
 new="$kind-parque-directo-$tag.js"
 check_static "antes/$old" "$old" "verificado/after-$old" || failure
 check_static "release/$new" "$new" "verificado/after-$new" || failure
done
printf 'Produccion actualizada: %s/ HTTP %s. Respaldo protegido %s.\n' "$origin" "$code" "$backup"
printf '### Servicios directos de Parque\n\nProducción: %s/ (HTTP %s). Cuatro JS versionados y cambios de referencias validados; respaldo protegido %s. Capillas, motores financieros, API y cron intactos. Pendiente comprobar sesión autenticada y permisos Graph.\n' "$origin" "$code" "$backup" >> "$GITHUB_STEP_SUMMARY"
