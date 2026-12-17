#!/usr/bin/env bash
set -euo pipefail
umask 077
: "${FTP_SERVER:?}" "${FTP_USERNAME:?}" "${FTP_PASSWORD:?}"
[[ "${GITHUB_REF:-}" == refs/heads/main ]]
tag="$GITHUB_RUN_ID-$GITHUB_RUN_ATTEMPT"
[[ "$tag" =~ ^[0-9]+-[0-9]+$ ]]
origin=https://portal.juanpablo.com.mx/dashboard
backup=respaldo-parque-directo-49902094486-1
root=ops/estilos-calendario
mkdir -p antes release verificado
ftps_transfer(){
 local method="$1" localfile="$2" remote="$3" attempt
 [[ "$remote" =~ ^[A-Za-z0-9._/-]+$ && "$remote" != *..* && "$remote" != /* ]] || return 2
 local url="ftp://$FTP_SERVER:21/$remote"
 local args=(--silent --show-error --ssl-reqd --ftp-pasv --ftp-skip-pasv-ip
   --connect-timeout 15 --max-time 65 --user "$FTP_USERNAME:$FTP_PASSWORD")
 for attempt in 1 2;do
   echo "FTPS curl: $method $remote intento $attempt"
   if [[ "$method" == get ]];then
     if curl "${args[@]}" --output "$localfile.part" "$url";then
       mv -f "$localfile.part" "$localfile"; return 0
     fi
     rm -f "$localfile.part"
   elif [[ "$method" == put ]];then
     if curl "${args[@]}" --upload-file "$localfile" "$url";then return 0;fi
   else return 2;fi
   if ((attempt<2));then sleep 5;fi
 done
 return 1
}
http_code(){ curl -sS --connect-timeout 10 --max-time 25 -o /dev/null -w '%{http_code}' "$1"; }
protected(){ case "$(http_code "$1")" in 403|404) return 0;; *) return 1;; esac; }
python3 "$root/preparar.py" test
# Reuse the protected backup directory verified in the successful publication.
protected "$origin/$backup/respaldo-original.tar.gz"
ftps_transfer get antes/index.php index.php
old_view="$(python3 "$root/preparar.py" view antes/index.php)"
[[ "$old_view" =~ ^dashboard-perfiles-vigente-[0-9]+-[0-9]+\.php$ ]]
ftps_transfer get "antes/$old_view" "$old_view"
calendar="$(python3 "$root/preparar.py" calendar "antes/$old_view")"
[[ "$calendar" =~ ^dashboard-daily-calendar-perfiles-[0-9]+-[0-9]+\.js$ ]]
ftps_transfer get "antes/$calendar" "$calendar"
new_view="dashboard-perfiles-vigente-$tag.php"
new_css="dashboard-calendar-controls-$tag.css"
python3 "$root/preparar.py" build antes release "$tag" dashboard-calendar-controls.css "antes/$calendar"
php -l antes/index.php
php -l "antes/$old_view"
php -l release/index.php
php -l "release/$new_view"
# A proper archive of the actual active entry and view, never the preview.
archive="estilos-calendario-previos-$tag.tar.gz"
(cd antes && sha256sum index.php "$old_view" "$calendar" > manifest.sha256 &&
 tar -czf "../$archive" manifest.sha256 index.php "$old_view" "$calendar")
ftps_transfer put "$archive" "$backup/$archive"
ftps_transfer get "verificado/$archive" "$backup/$archive"
cmp "$archive" "verificado/$archive"
protected "$origin/$backup/$archive"
# Upload only uniquely versioned assets, verify the CSS over HTTPS and
# ensure the copied PHP view remains blocked when requested directly.
# Use the same directory enumeration used by the successful homologation.
timeout --kill-after=5s 120s lftp -u "$FTP_USERNAME","$FTP_PASSWORD" "ftp://$FTP_SERVER:21" -e "set cmd:fail-exit yes; set ftp:passive-mode true; set ftp:ssl-force true; set ftp:ssl-protect-data true; set ftp:ssl-auth TLS; set ssl:verify-certificate yes; set ssl:check-hostname yes; set net:timeout 35; set net:max-retries 1; cls -a -1 > antes/lista.txt; bye;"
for asset in "$new_css" "$new_view"; do
  if grep -Fxq "$asset" antes/lista.txt || grep -Fxq "./$asset" antes/lista.txt;then
    echo "::error::El activo versionado ya existe; no sobrescribir."
    exit 1
  fi
done
ftps_transfer put "release/$new_css" "$new_css"
ftps_transfer get "verificado/$new_css" "$new_css"
cmp "release/$new_css" "verificado/$new_css"
curl -fsS --connect-timeout 10 --max-time 40 -o "verificado/$new_css.https" "$origin/$new_css?revision=$tag"
cmp "release/$new_css" "verificado/$new_css.https"
ftps_transfer put "release/$new_view" "$new_view"
ftps_transfer get "verificado/$new_view" "$new_view"
cmp "release/$new_view" "verificado/$new_view"
protected "$origin/$new_view"
stage="$backup/stage-estilos-calendario-$tag.php"
ftps_transfer put release/index.php "$stage"
ftps_transfer get verificado/index.php.stage "$stage"
cmp release/index.php verificado/index.php.stage
protected "$origin/$stage"
# Detect a concurrent or manual change before switching the entry.
ftps_transfer get verificado/index.php.current index.php
cmp antes/index.php verificado/index.php.current
ftps_transfer get "verificado/$old_view.current" "$old_view"
cmp "antes/$old_view" "verificado/$old_view.current"
# One activation only; no blind retry/redeploy after a transport interruption.
if ! timeout --kill-after=5s 120s lftp -u "$FTP_USERNAME","$FTP_PASSWORD" "ftp://$FTP_SERVER:21" -e "set cmd:fail-exit yes; set ftp:passive-mode true; set ftp:ssl-force true; set ftp:ssl-protect-data true; set ftp:ssl-auth TLS; set ftp:sync-mode true; set ssl:verify-certificate yes; set ssl:check-hostname yes; set net:timeout 35; set net:max-retries 1; mv $stage index.php; bye;";then
 echo "::warning::Activacion interrumpida; verificar estado antes de cualquier nueva publicacion."
fi
if ! ftps_transfer get verificado/index.php.final index.php;then
 echo "::error::Estado final no confirmado. No repetir sin comprobar."
 exit 1
fi
if ! cmp -s release/index.php verificado/index.php.final;then
 if cmp -s antes/index.php verificado/index.php.final;then
   echo "::error::Entrada anterior intacta. El estilo no se activo."
 else
   echo "::error::Entrada inesperada. No sobrescribir ni reintentar."
 fi
 exit 1
fi
echo "CSS y vista verificados. Estilos del calendario activados; logica, datos y perfiles intactos."
