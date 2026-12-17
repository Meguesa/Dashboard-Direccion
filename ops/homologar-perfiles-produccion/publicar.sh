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
[[ "${#versioned[@]}" == 8 && "${#replacements[@]}" == 6 && "$preflight" == "dashboard-perfiles-preflight-$tag.php" ]]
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
cmd=""
for f in "${versioned[@]}" "$preflight";do cmd+="get $f -o verificado/$f; ";done
ftp "comprobar recursos versionados" "$cmd"
for f in "${versioned[@]}" "$preflight";do
 cmp "release/$f" "verificado/$f"
 if [[ "$f" == *.js ]];then
  curl -fsS --connect-timeout 10 --max-time 40 -o "verificado/$f.https" "$origin/$f?revision=$tag"
  cmp "release/$f" "verificado/$f.https"
 fi
done
case "$(http_code "$origin/dashboard-perfiles-datos-$tag.php")" in 401|403) ;; *) exit 1;;esac
# A short-lived proof-of-access checks the app token against the single
# Dashboard app and selected lists, with no user data or token in the response.
echo "Validar Entra (cinco perfiles) y SharePoint (seis listas), antes de activar."
curl -fsS --connect-timeout 10 --max-time 95 -X POST -H "X-JJP-Release-Proof: $proof"  -o verificado/preflight.json "$origin/$preflight"
unset proof
# Delete the test endpoint before any activation. Even if deletion fails it
# cannot answer without the masked one-time proof and expires automatically.
ftp "retirar comprobación temporal" "rm $preflight"
python3 - <<'PY2'
import json
r=json.load(open('verificado/preflight.json'))
print('Entra cinco perfiles:', r.get('roles') is True)
lists=r.get('listas',{})
for name,ok in lists.items():print(name,':', 'OK' if ok is True else 'NO DISPONIBLE')
if r.get('ok') is not True or r.get('roles') is not True or set(lists)!={'BI_Servicios','BI_Alertas','BI_Metas_Ventas','BI_Parque_Propiedades','Eventos Capillas','Eventos Parque'} or not all(x is True for x in lists.values()):
    raise SystemExit('::error::La aplicación no pudo leer uno o más recursos requeridos. No se cambió la entrada productiva.')
PY2
# Stage the PHP updates in the protected directory. Read back staged bytes,
# and compare the live originals immediately before activation.
cmd=""; i=0
for f in "${replacements[@]}";do
 [[ "$f" =~ ^[A-Za-z0-9_/-]+\.php$ && "$f" != *..* && "$f" != /* ]]
 i=$((i+1))
 cmd+="put release/$f -o $backup/stage-perfiles-$tag-$i.php; get $backup/stage-perfiles-$tag-$i.php -o verificado/$f.stage; get $f -o verificado/$f.current; "
done
ftp "preparar y confirmar guardias de producción" "$cmd"
for f in "${replacements[@]}";do cmp "release/$f" "verificado/$f.stage";cmp "antes/$f" "verificado/$f.current";done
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
cmd=""
for f in "${replacements[@]}";do cmd+="get $f -o verificado/$f.final; ";done
if ! ftp "confirmar una vez la activación" "$cmd";then echo "::error::Activación enviada, verificación no disponible; no revertir sin comprobar.";exit 1;fi
for f in "${replacements[@]}";do cmp "release/$f" "verificado/$f.final";done
echo "Publicación completada. Validación de usuarios en el portal pendiente."
