#!/usr/bin/env bash
set -euo pipefail
umask 077
: "${FTP_SERVER:?}" "${FTP_USERNAME:?}" "${FTP_PASSWORD:?}"
tag="$GITHUB_RUN_ID-$GITHUB_RUN_ATTEMPT"
[[ "$tag" =~ ^[0-9]+-[0-9]+$ ]]
f="actualizar-corte-excel-qa-$tag.php"
mkdir -p paquete verificado
python3 - "$f" <<'PY'
import hashlib,sys
from pathlib import Path
src=Path('qa/excel-unificado')
names=['motor-excel.php','ejecucion.php','fuentes.php','cron-excel-qa.php']
hashes="["+",".join("'"+n+"'=>'"+hashlib.sha256((src/n).read_bytes()).hexdigest()+"'" for n in names)+"]"
s=(src/'actualizar-corte-qa.template.php').read_text()
assert s.count('__QR_HASHES__')==1
Path('paquete',sys.argv[1]).write_text(s.replace('__QR_HASHES__',hashes))
PY
php -l "paquete/$f"
php "paquete/$f" --test
ftp(){
 local label="$1" cmds="$2" attempt
 for attempt in 1 2 3; do
  echo "FTPS: $label intento $attempt"
  if timeout --kill-after=5s 120s lftp -u "$FTP_USERNAME","$FTP_PASSWORD" "ftp://$FTP_SERVER:21" -e "set cmd:fail-exit yes; set ftp:passive-mode true; set ftp:ssl-force true; set ftp:ssl-protect-data true; set ftp:ssl-auth TLS; set ftp:sync-mode true; set ssl:verify-certificate yes; set ssl:check-hostname yes; set net:timeout 35; set net:max-retries 2; $cmds; bye;"; then return 0;fi
  if ((attempt<3));then sleep 10;fi
 done
 return 1
}
ftp "inventario remoto" "cls -1 > verificado/lista.txt"
if grep -Fxq "$f" verificado/lista.txt;then echo "Ruta preexistente; cancelar";exit 1;fi
ftp "publicar pagina de comprobacion QA" "put paquete/$f -o .$f.upload.php; mv .$f.upload.php $f; get $f -o verificado/$f"
cmp "paquete/$f" "verificado/$f"
url="https://portal.juanpablo.com.mx/dashboard/$f"
code="$(curl -sS --retry 2 --connect-timeout 10 --max-time 25 -o /dev/null -w '%{http_code}' "$url")"
case "$code" in 302|303|401|403) ;; *) echo "Acceso no autenticado no certificado";exit 1;;esac
echo "Acceso sin sesion: HTTP $code"
echo "QA: $url"
echo "Solo una nueva pagina autenticada. No se ejecuta el motor ni se modifican archivos privados, produccion o cron."
printf '### Actualizar corte QA\n\n%s\n\nLa actualización requiere sesión autorizada y clic explícito. El motor existente no se reinstala.\n' "$url" >> "$GITHUB_STEP_SUMMARY"
