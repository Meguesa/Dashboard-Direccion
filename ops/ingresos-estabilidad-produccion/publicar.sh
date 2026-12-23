#!/usr/bin/env bash
set -euo pipefail
umask 077
: "${FTP_SERVER:?}" "${FTP_USERNAME:?}" "${FTP_PASSWORD:?}"
[[ "${GITHUB_REF:-}" == refs/heads/main ]]
tag="$GITHUB_RUN_ID-$GITHUB_RUN_ATTEMPT"
[[ "$tag" =~ ^[0-9]+-[0-9]+$ ]]
origin=https://portal.juanpablo.com.mx/dashboard
name="instalar-estabilidad-ingresos-$tag.php"
root=ops/ingresos-estabilidad-produccion
mkdir -p instalacion
proof="$(openssl rand -hex 32)"
printf '::add-mask::%s\n' "$proof"
PROOF_HASH="$(printf %s "$proof" | sha256sum | cut -d ' ' -f 1)" TAG="$tag" python3 "$root/build.py" instalacion/probe.php
php -l instalacion/probe.php
ftp(){
  echo "FTPS: $1"
  timeout --kill-after=5s 90s lftp -u "$FTP_USERNAME","$FTP_PASSWORD" "ftp://$FTP_SERVER:21" -e "set cmd:fail-exit yes; set ftp:passive-mode true; set ftp:ssl-force true; set ftp:ssl-protect-data true; set ftp:ssl-auth TLS; set ftp:sync-mode true; set ssl:verify-certificate yes; set ssl:check-hostname yes; set net:timeout 25; set net:max-retries 2; $2; bye;"
}
http_code(){ curl -sS --connect-timeout 10 --max-time 30 -o /dev/null -w '%{http_code}' "$1"; }
uploaded=0
cleanup(){
 if [[ "$uploaded" == 1 ]];then
   ftp "retirar instalador temporal" "rm $name" || echo "::error::Retiro no confirmado; la prueba caduca automáticamente."
 fi
}
trap cleanup EXIT
[[ "$(http_code "$origin/$name")" == 404 ]]
uploaded=1
ftp "publicar instalador temporal" "put instalacion/probe.php -o .$name.upload.php; mv .$name.upload.php $name; get $name -o instalacion/verified.php"
cmp instalacion/probe.php instalacion/verified.php
[[ "$(http_code "$origin/$name")" == 404 ]]
# Send the same form-encoded POST as the previously successful Marketing
# installer. No redirects or unauthenticated responses may count as evidence.
status="$(curl -sS --connect-timeout 10 --max-time 45 -X POST \
  -H "X-JJP-Release-Proof: $proof" -H 'Cache-Control: no-store' \
  --data-urlencode "proof=$proof" "$origin/$name" -o instalacion/result.json \
  -w '%{http_code}')"
printf 'Respuesta instalador: HTTP %s, %s bytes\n' "$status" "$(wc -c < instalacion/result.json)"
[[ "$status" == 200 ]] || { echo "::error::Instalador no entregó HTTP 200; no se aceptan redirecciones."; exit 1; }
JJP_RELEASE_PROOF="$proof" python3 - "$tag" <<'PY'
import json,hmac,hashlib,os,sys
from pathlib import Path
try:
    r=json.loads(Path("instalacion/result.json").read_text())
except (ValueError,UnicodeError):
    raise SystemExit("::error::Respuesta del diagnóstico no es JSON. No se publica su contenido.")
p=r["payload"]
signature=hmac.new(os.environ["JJP_RELEASE_PROOF"].encode(),p.encode(),hashlib.sha256).hexdigest()
assert hmac.compare_digest(signature,r["firma"])
d=json.loads(p)
assert d["schema"]=="JJP_INGRESOS_ESTABILIDAD_V1" and d["tag"]==sys.argv[1]
if d.get("ok") is not True:
    code=d.get("error")
    safe={"DESTINO_NO_VALIDADO","TEMPORAL_NO_DISPONIBLE","ESCRITURA_NO_CERTIFICADA","DIRECTORIO_NO_VALIDADO","MOTOR_NO_VALIDADO","LOCK_NO_VALIDADO","MOTOR_OCUPADO","PAQUETE_NO_VALIDADO","FUNCION_GITHUB_NO_COINCIDE","PARCHE_NO_CERTIFICADO","RESPALDO_EXISTENTE","MOTOR_MODIFICADO"}
    raise SystemExit("::error::Instalación no certificada: "+(code if code in safe else "NO_IDENTIFICADA"))
print(json.dumps(d,ensure_ascii=False,indent=2))
with open(os.environ["GITHUB_STEP_SUMMARY"],"a") as f:
    f.write("### Estabilidad de Ingresos corregida (pendiente próximo cron)\n\n```json\n"+json.dumps(d,ensure_ascii=False,indent=2)+"\n```\n")
PY
ftp "retirar instalador temporal" "rm $name"
uploaded=0
[[ "$(http_code "$origin/$name")" == 404 ]]
unset proof
