#!/usr/bin/env bash
set -euo pipefail
umask 077
: "${FTP_SERVER:?}" "${FTP_USERNAME:?}" "${FTP_PASSWORD:?}"
[[ "${GITHUB_REF:-}" == refs/heads/main ]]
tag="$GITHUB_RUN_ID-$GITHUB_RUN_ATTEMPT"
[[ "$tag" =~ ^[0-9]+-[0-9]+$ ]]
origin=https://portal.juanpablo.com.mx/dashboard
backup="respaldo-parque-directo-49902094486-1"
root=ops/homologar-perfiles-produccion
builder="$root/build.py"
mkdir -p antes/ventas-qa-private release verificado/ventas-qa-private
ftp(){
 local label="$1" commands="$2" attempt
 for attempt in 1 2;do
   echo "FTPS: $label intento $attempt"
   if timeout --kill-after=5s 120s lftp -u "$FTP_USERNAME","$FTP_PASSWORD" "ftp://$FTP_SERVER:21" -e "set cmd:fail-exit yes; set ftp:passive-mode true; set ftp:ssl-force true; set ftp:ssl-protect-data true; set ftp:ssl-auth TLS; set ftp:sync-mode true; set ssl:verify-certificate yes; set ssl:check-hostname yes; set net:timeout 35; set net:max-retries 2; $commands; bye;";then return 0;fi
   if ((attempt<2));then sleep 5;fi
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
http_code(){ curl -sS --retry 2 --connect-timeout 10 --max-time 25 -o /dev/null -w '%{http_code}' "$1"; }
# Read exact current files rather than publishing preview or stale repository HTML.
case "$(http_code "$origin/$backup/respaldo-original.tar.gz")" in 403|404) ;; *) exit 1;;esac
ftp "leer versión productiva e inventario" "get index.php -o antes/index.php; get ventas-dashboard-directo-20261210.php -o antes/ventas-dashboard-directo-20261210.php; get ingresos-historico.php -o antes/ingresos-historico.php; get egresos-excel.php -o antes/egresos-excel.php; get datos-excel-unificado-20261211-v1.php -o antes/datos-excel-unificado-20261211-v1.php; get ventas-qa-private/ventas-prod-acceso-20261210.php -o antes/ventas-qa-private/ventas-prod-acceso-20261210.php; cls -a -1 > antes/lista.txt"
python3 "$builder" inventory antes > antes/activos.txt
mapfile -t activos < antes/activos.txt
[[ "${#activos[@]}" == 7 ]]
for js in "${activos[@]}";do
 [[ "$js" =~ ^[a-zA-Z0-9_-]+\.js$ ]]
 curl -fsS --connect-timeout 10 --max-time 40 --output "antes/$js" "$origin/$js?revision=$tag"
 node --check "antes/$js"
done
contract="$(python3 "$builder" contract antes)"
[[ "$contract" =~ ^comparativa-contratos-[0-9]+-[0-9]+\.php$ ]]
ftp "leer guardia contractual vigente" "get $contract -o antes/$contract"
proof="$(openssl rand -hex 32)"
printf '::add-mask::%s\n' "$proof"
proof_hash="$(printf %s "$proof" | sha256sum | cut -d ' ' -f 1)"
python3 "$builder" build antes release "$tag" "$proof_hash"
php "$root/test-dashboard-authorization.php"
find release -name '*.php' -print0 | xargs -0 -n1 php -l
for js in release/*.js;do node --check "$js";done
TZ=America/Monterrey node "$root/test-frontend.js" "release/graph-perfiles-$tag.js" "release/dashboard-role-access-perfiles-$tag.js" "release/auth-perfiles-$tag.js"
TZ=America/Monterrey node "$root/test-agenda-operativa.js" "release/servicios-capillas-directos-perfiles-$tag.js" "release/graph-perfiles-$tag.js" "release/app-perfiles-$tag.js" "release/dashboard-daily-calendar-perfiles-$tag.js"
python3 - <<'PY2'
import json
from pathlib import Path
m=json.loads(Path('release/release.json').read_text())
for k in ('versioned','replace'):
    Path('release/'+k+'.txt').write_text('\n'.join(m[k])+'\n')
Path('release/preflight.txt').write_text(m['preflight']+'\n')
PY2
mapfile -t versioned < release/versioned.txt
mapfile -t replacements < release/replace.txt
preflight="$(cat release/preflight.txt)"
[[ "${#versioned[@]}" == 10 && "${#replacements[@]}" == 6 && "$preflight" == "dashboard-perfiles-preflight-$tag.php" ]]
# Preserve exact previous files, including guardias and actual active javascript.
archive="perfiles-previos-$tag.tar.gz"
(cd antes && sha256sum "${replacements[@]}" ventas-dashboard-directo-20261210.php "${activos[@]}" > manifest.sha256 &&
 tar -czf "../$archive" manifest.sha256 "${replacements[@]}" ventas-dashboard-directo-20261210.php "${activos[@]}")
ftps_transfer put "$archive" "$backup/$archive"
ftps_transfer get "verificado/$archive" "$backup/$archive"
cmp "$archive" "verificado/$archive"
case "$(http_code "$origin/$backup/$archive")" in 403|404) ;; *) exit 1;;esac
# Upload only new unique resources first. No active resources are overwritten.
cmd=""
for f in "${versioned[@]}" "$preflight";do
 [[ "$f" =~ ^[a-zA-Z0-9_-]+\.(php|js)$ ]]
 if grep -Fxq "$f" antes/lista.txt || grep -Fxq "./$f" antes/lista.txt;then exit 1;fi
 cmd+="put release/$f -o $f; "
done
ftp "preparar recursos versionados" "$cmd"
for f in "${versioned[@]}" "$preflight";do
  if [[ "$f" == *.js ]];then
    curl -fsS --connect-timeout 10 --max-time 40 \
      -o "verificado/$f" "$origin/$f?revision=$tag"
  else
    ftps_transfer get "verificado/$f" "$f"
  fi
  cmp "release/$f" "verificado/$f"
  echo "Verificado: $f"
done
case "$(http_code "$origin/dashboard-perfiles-datos-$tag.php")" in 401|403) ;; *) exit 1;;esac
# A bounded app-only check confirms the single Entra app and six selected
# lists. Do not follow HTTP redirects or accept an HTML/empty login response.
echo "Validar Entra (cinco perfiles) y SharePoint (seis listas), antes de activar."
python3 "$root/check-preflight.py" --test
preflight_http(){
 local method="$1"
 rm -f verificado/preflight.json verificado/preflight.http
 local args=(--silent --show-error --connect-timeout 10 --max-time 95
   -H 'Accept: application/json' -H 'Cache-Control: no-store'
   --output verificado/preflight.json --write-out '%{http_code} %{content_type}')
 # GET avoids empty-body POST redirects on some PHP hosting gateways.
 # If a proxy does not forward the custom header, use a standard form body.
 if [[ "$method" == GET ]];then
   args+=(-H "X-JJP-Release-Proof: $proof")
 else
   args+=(--data-urlencode "proof=$proof")
 fi
 if ! curl "${args[@]}" "$origin/$preflight" > verificado/preflight.http;then
   echo "::warning::Comprobación HTTP interrumpida ($method)."
   return 2
 fi
 JJP_RELEASE_PROOF="$proof" python3 "$root/check-preflight.py" verificado/preflight.http verificado/preflight.json "$tag"
}
result=0
preflight_http GET || result=$?
# Only alternate transport for an invalid response, never retry a genuine
# signed denial of permissions. Neither request moves any production files.
if [[ "$result" == 2 ]];then
 echo "::warning::GET no devolvió una constancia autenticada; comprobación alternativa por formulario POST."
 result=0
 preflight_http POST || result=$?
fi
unset proof
# Remove the temporary proof before any production activation.
ftp "retirar comprobación temporal" "rm $preflight"
if [[ "$result" != 0 ]];then
 if [[ "$result" == 1 ]];then
   echo "::error::Entra o SharePoint no acreditaron todos los recursos. Entrada productiva intacta."
 else
   echo "::error::No se recibió respuesta autenticada del servidor. Entrada productiva intacta."
 fi
 exit 1
fi
# Stage the PHP updates in the protected directory. Read back staged bytes,
# and compare the live originals immediately before activation.
i=0
for f in "${replacements[@]}";do
  [[ "$f" =~ ^[A-Za-z0-9_/-]+\.php$ && "$f" != *..* && "$f" != /* ]]
  i=$((i+1))
  ftps_transfer put "release/$f" \
    "$backup/stage-perfiles-$tag-$i.php"
  ftps_transfer get "verificado/$f.stage" \
    "$backup/stage-perfiles-$tag-$i.php"
  cmp "release/$f" "verificado/$f.stage"
done

for f in "${replacements[@]}";do
  ftps_transfer get "verificado/$f.current" "$f"
  cmp "antes/$f" "verificado/$f.current"
done
# Activate data endpoints first and the page entry last; the originals are
# backed up. Do not retry a non-idempotent rename sequence blindly.
cmd=""; i=0
for f in "${replacements[@]}";do i=$((i+1));cmd+="mv $backup/stage-perfiles-$tag-$i.php $f; ";done
if ! timeout --kill-after=5s 120s lftp -u "$FTP_USERNAME","$FTP_PASSWORD" "ftp://$FTP_SERVER:21" -e "set cmd:fail-exit yes; set ftp:passive-mode true; set ftp:ssl-force true; set ftp:ssl-protect-data true; set ftp:ssl-auth TLS; set ftp:sync-mode true; set ssl:verify-certificate yes; set ssl:check-hostname yes; set net:timeout 35; set net:max-retries 1; $cmd bye;";then
 echo "::error::La activación se interrumpió. Comprobando archivos antes de cualquier reversión."
 cmd=""
 for f in "${replacements[@]}";do cmd+="get $f -o verificado/$f.actual; ";done
 ftp "comprobar estado después de interrupción" "$cmd" || { echo "::error::Estado no confirmado; respaldo protegido $backup/$archive";exit 1; }
 cmd="";i=0
 for f in "${replacements[@]}";do
  i=$((i+1))
  if cmp -s "antes/$f" "verificado/$f.actual";then continue;fi
  if ! cmp -s "release/$f" "verificado/$f.actual";then echo "::error::Cambio externo observado; no sobrescribir $f";exit 1;fi
  cmd+="put antes/$f -o $backup/rollback-perfiles-$tag-$i.php; mv $backup/rollback-perfiles-$tag-$i.php $f; "
 done
 if [[ -n "$cmd" ]];then ftp "reponer solamente archivos cambiados" "$cmd";fi
 exit 1
fi
# Single final check. If the connection drops, report uncertainty rather than
# rollback a release which may already be active.
for f in "${replacements[@]}";do
  if ! ftps_transfer get "verificado/$f.final" "$f";then
    echo "::error::Activación enviada; no se pudo verificar $f. No revertir ni repetir la publicación sin comprobar."
    exit 1
  fi
  cmp "release/$f" "verificado/$f.final"
  echo "Verificado en producción: $f"
done
echo "Publicación completada. Validación de usuarios en el portal pendiente."
