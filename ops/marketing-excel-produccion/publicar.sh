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
 ftp "identificar entrada productiva" "cls -a -1 > antes/lista.txt"
 if grep -Fxq ".htaccess" antes/lista.txt;then
   ftp "leer enrutamiento vigente" "get .htaccess -o antes/routing.txt"
 else
   : > antes/routing.txt
 fi
 python3 - <<'PY'
from pathlib import Path
import re
r=Path("antes/routing.txt").read_text(errors="replace")
names={s.strip().removeprefix("./") for s in Path("antes/lista.txt").read_text().splitlines()}
entry="index.php"
for m in re.finditer(r"(?mi)^\s*DirectoryIndex\s+([^#\r\n]+)",r):
    candidates=m[1].split()
    available=[x for x in candidates if x in names]
    if available:entry=available[0]
for line in r.splitlines():
    m=re.match(r"^\s*RewriteRule\s+\^/?\$\s+([^\s]+)",line,re.I)
    if m:
        target=m[1].removeprefix("/dashboard/").removeprefix("./")
        if target!="-":entry=target
if not re.fullmatch(r"(?:index|dashboard)[A-Za-z0-9_.-]*\.php",entry) or entry not in names:
    raise RuntimeError("Entrada de produccion no reconocida; no se modifica.")
Path("antes/entrada.txt").write_text(entry+"\n")
print("Entrada productiva seleccionada:",entry)
PY
 entry="$(cat antes/entrada.txt)"
 ftp "respaldo de entrada actual" "get $entry -o antes/$entry"
 test -s "antes/$entry"
 php -l "antes/$entry"
 sha256sum "antes/$entry" > antes.sha256
 python3 ops/marketing-excel-produccion/construir.py "$tag"
 asset="$(cat release/asset.txt)"
 node --check "release/$asset"
 php -l "release/$entry"
 if grep -Fxq "$asset" antes/lista.txt;then echo "Activo ya existe; cancelar.";exit 1;fi
 exit 0
fi
[[ "$1" == deploy ]]
entry="$(cat antes/entrada.txt)"
asset="$(cat release/asset.txt)"
[[ "$entry" =~ ^(index|dashboard)[A-Za-z0-9_.-]*\.php$ ]]
[[ "$asset" == "marketing-excel-unificado-$tag.js" ]]
ftp "publicar lector estatico" "put release/$asset -o .$asset.upload; mv .$asset.upload $asset; get $asset -o verificado/$asset"
cmp "release/$asset" "verificado/$asset"
ftp "verificar entrada antes de activar" "get $entry -o verificado/$entry.before"
cmp "antes/$entry" "verificado/$entry.before"
rollback(){
 if ftp "comprobar entrada para rollback" "get $entry -o verificado/$entry.actual";then
  if cmp -s "antes/$entry" "verificado/$entry.actual";then return 0;fi
  if cmp -s "release/$entry" "verificado/$entry.actual";then
   ftp "reponer entrada exacta anterior" "put antes/$entry -o .marketing-$tag.rollback.php; mv .marketing-$tag.rollback.php $entry; get $entry -o verificado/$entry.rollback" && cmp "antes/$entry" "verificado/$entry.rollback"
  else
   echo "::error::Entrada modificada externamente; no se sobrescribe."
   return 1
  fi
 fi
}
if ! ftp "activar lector en Dashboard existente" "put release/$entry -o .marketing-$tag.upload.php; mv .marketing-$tag.upload.php $entry; get $entry -o verificado/$entry" || ! cmp -s "release/$entry" "verificado/$entry";then
 rollback || true
 exit 1
fi
code="$(curl -sS --retry 2 --connect-timeout 10 --max-time 25 -o /dev/null -w '%{http_code}' "$origin/")" || { rollback || true; exit 1; }
case "$code" in 200|302|303|401|403) ;; *) echo "::error::Dashboard HTTP $code";rollback || true;exit 1;;esac
echo "Marketing: lector versionado conectado a $entry. Dashboard HTTP $code. Archivos verificados."
printf '### Marketing en producción\n\n%s/\n\nSe conectó el lector del Excel al punto de entrada vigente, preservando el código original y la autenticación. Respaldo de la entrada anterior conservado. Sin cambios en Ventas, Finanzas, Servicios, Parque, motor o cron.\n' "$origin" >> "$GITHUB_STEP_SUMMARY"
