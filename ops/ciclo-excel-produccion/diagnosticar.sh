#!/usr/bin/env bash
set -euo pipefail
umask 077
: "${FTP_SERVER:?}" "${FTP_USERNAME:?}" "${FTP_PASSWORD:?}"
[[ "${GITHUB_REF:-}" == refs/heads/main ]]
tag="$GITHUB_RUN_ID-$GITHUB_RUN_ATTEMPT"
[[ "$tag" =~ ^[0-9]+-[0-9]+$ ]]
origin=https://portal.juanpablo.com.mx/dashboard
name="diagnostico-ciclo-excel-$tag.php"
root=ops/ciclo-excel-produccion
mkdir -p diagnostico
proof="$(openssl rand -hex 32)"
printf '::add-mask::%s\n' "$proof"
PROOF_HASH="$(printf %s "$proof" | sha256sum | cut -d ' ' -f 1)" TAG="$tag" python3 - "$root" <<'PY'
import os,sys,time
from pathlib import Path
s=(Path(sys.argv[1])/"diagnostico.template.php").read_text()
for k,v in {"PROOF_HASH":os.environ["PROOF_HASH"],"TAG":os.environ["TAG"],"EXPIRES":str(int(time.time())+600)}.items():
    token="__"+k+"__"
    assert s.count(token)==1
    s=s.replace(token,v)
Path("diagnostico/probe.php").write_text(s)
PY
php -l diagnostico/probe.php
ftp(){
  echo "FTPS: $1"
  timeout --kill-after=5s 90s lftp -u "$FTP_USERNAME","$FTP_PASSWORD" "ftp://$FTP_SERVER:21" -e "set cmd:fail-exit yes; set ftp:passive-mode true; set ftp:ssl-force true; set ftp:ssl-protect-data true; set ftp:ssl-auth TLS; set ftp:sync-mode true; set ssl:verify-certificate yes; set ssl:check-hostname yes; set net:timeout 25; set net:max-retries 2; $2; bye;"
}
http_code(){ curl -sS --connect-timeout 10 --max-time 30 -o /dev/null -w '%{http_code}' "$1"; }
uploaded=0
cleanup(){
 if [[ "$uploaded" == 1 ]];then
   ftp "retirar diagnóstico temporal" "rm $name" || echo "::error::Retiro no confirmado; la prueba caduca automáticamente."
 fi
}
trap cleanup EXIT
[[ "$(http_code "$origin/$name")" == 404 ]]
uploaded=1
ftp "publicar diagnóstico temporal" "put diagnostico/probe.php -o .$name.upload.php; mv .$name.upload.php $name; get $name -o diagnostico/verified.php"
cmp diagnostico/probe.php diagnostico/verified.php
[[ "$(http_code "$origin/$name")" == 404 ]]
# Send the same form-encoded POST as the previously successful Marketing
# installer. No redirects or unauthenticated responses may count as evidence.
status="$(curl -sS --connect-timeout 10 --max-time 45 -X POST \
  -H "X-JJP-Release-Proof: $proof" -H 'Cache-Control: no-store' \
  --data-urlencode "proof=$proof" "$origin/$name" -o diagnostico/result.json \
  -w '%{http_code}')"
printf 'Respuesta diagnóstico: HTTP %s, %s bytes\n' "$status" "$(wc -c < diagnostico/result.json)"
[[ "$status" == 200 ]] || { echo "::error::Diagnóstico no entregó HTTP 200; no se aceptan redirecciones."; exit 1; }
JJP_RELEASE_PROOF="$proof" python3 - "$tag" <<'PY'
import json,hmac,hashlib,os,sys
from pathlib import Path
try:
    r=json.loads(Path("diagnostico/result.json").read_text())
except (ValueError,UnicodeError):
    raise SystemExit("::error::Respuesta del diagnóstico no es JSON. No se publica su contenido.")
p=r["payload"]
signature=hmac.new(os.environ["JJP_RELEASE_PROOF"].encode(),p.encode(),hashlib.sha256).hexdigest()
assert hmac.compare_digest(signature,r["firma"])
d=json.loads(p)
assert d["schema"]=="JJP_DIAGNOSTICO_CICLO_EXCEL_V1" and d["tag"]==sys.argv[1]
if d.get("ok") is not True:
    code=d.get("error")
    stage=d.get("etapa")
    safe_codes={"MEMORIA_PHP","EJECUCION_PHP_NO_CERTIFICADA","DIAGNOSTICO_NO_CERTIFICADO"}
    safe_stages={"INICIO","INGRESOS","EGRESOS","MARKETING","VENTAS_Y_CRON"}
    raise SystemExit("::error::Diagnóstico firmado falló: "+(code if code in safe_codes else "NO_CERTIFICADO")+" · etapa "+(stage if stage in safe_stages else "DESCONOCIDA"))
print(json.dumps(d,ensure_ascii=False,indent=2))
with open(os.environ["GITHUB_STEP_SUMMARY"],"a") as f:
    f.write("### Diagnóstico de ciclo Excel (solo lectura)\n\n```json\n"+json.dumps(d,ensure_ascii=False,indent=2)+"\n```\n")
PY
ftp "retirar diagnóstico temporal" "rm $name"
uploaded=0
[[ "$(http_code "$origin/$name")" == 404 ]]
unset proof
