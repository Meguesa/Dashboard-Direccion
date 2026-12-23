#!/usr/bin/env bash
set -euo pipefail
umask 077
: "${FTP_SERVER:?}" "${FTP_USERNAME:?}" "${FTP_PASSWORD:?}"
[[ "${GITHUB_REF:-}" == refs/heads/main ]]
tag="$GITHUB_RUN_ID-$GITHUB_RUN_ATTEMPT"
[[ "$tag" =~ ^[0-9]+-[0-9]+$ ]]
origin=https://portal.juanpablo.com.mx/dashboard
root=ops/marketing-kpi-produccion
backup="respaldo-marketing-kpi-$tag"
installer="marketing-cron-instalar-$tag.php"
mkdir -p antes release verificado
ftp(){
 local label="$1" commands="$2"
 echo "FTPS: $label"
 timeout --kill-after=5s 120s lftp -u "$FTP_USERNAME","$FTP_PASSWORD" "ftp://$FTP_SERVER:21" -e "set cmd:fail-exit yes; set ftp:passive-mode true; set ftp:ssl-force true; set ftp:ssl-protect-data true; set ftp:ssl-auth TLS; set ftp:sync-mode true; set ssl:verify-certificate yes; set ssl:check-hostname yes; set net:timeout 30; set net:max-retries 2; $commands; bye;"
}
http_code(){ curl -sS --connect-timeout 10 --max-time 35 -o /dev/null -w '%{http_code}' "$1"; }
# Read-only deployment preflight: preserve the currently active router, never
# overwrite it with the historical index.html from the repository.
ftp "validar destino y respaldar entrada" "get index.php -o antes/index.php; cls -a -1 > antes/lista.txt"
php -l antes/index.php
grep -q 'dashboard-perfiles-authorization-50101617434-1.php' antes/lista.txt
proof="$(openssl rand -hex 32)"
printf '::add-mask::%s\n' "$proof"
PROOF_HASH="$(printf %s "$proof" | sha256sum | cut -d ' ' -f 1)" python3 "$root/build.py" "$tag" antes/index.php release
php -l release/installer.php
php -l release/dashboard_excel_cron.php
php -l release/index.php
php -l release/marketing-kpi-produccion-v1.php
node --check release/marketing-kpi-produccion-v2.js
# A fresh protected backup, verified before staging any replacement.
printf 'Require all denied\n' > antes/backup.htaccess
printf 'protected\n' > antes/probe.txt
ftp "proteger respaldo" "mkdir $backup; put antes/backup.htaccess -o $backup/.htaccess; put antes/probe.txt -o $backup/probe.txt; get $backup/.htaccess -o verificado/backup.htaccess"
cmp antes/backup.htaccess verificado/backup.htaccess
[[ "$(http_code "$origin/$backup/probe.txt")" == 403 ]]
ftp "guardar entrada anterior" "put antes/index.php -o $backup/index.php; get $backup/index.php -o verificado/index.backup.php"
cmp antes/index.php verificado/index.backup.php
# Versioned assets are immutable; repeated dispatch is safe if bytes agree.
for file in marketing-kpi-produccion-v2.js marketing-kpi-produccion-v1.php; do
 if grep -Fxq "$file" antes/lista.txt || grep -Fxq "./$file" antes/lista.txt; then
   ftp "verificar recurso existente $file" "get $file -o verificado/$file"
 else
   ftp "publicar recurso versionado $file" "put release/$file -o .$file.$tag.upload.php; mv .$file.$tag.upload.php $file; get $file -o verificado/$file"
 fi
 cmp "release/$file" "verificado/$file"
done
case "$(http_code "$origin/marketing-kpi-produccion-v1.php")" in 302|303|401|403) ;; *) echo "::error::API KPI no protegida o no disponible";exit 1;; esac
curl -fsS --connect-timeout 10 --max-time 35 "$origin/marketing-kpi-produccion-v2.js?revision=$tag" -o verificado/kpi.http.js
cmp release/marketing-kpi-produccion-v2.js verificado/kpi.http.js
# One-time installer (fixed package, expiring proof, no arbitrary commands).
# It refuses mismatched private motor/cron/ACL hashes and keeps the original
# cron backup outside the web root. It is removed even if install fails.
installer_uploaded=0
cleanup(){
 if [[ "$installer_uploaded" == 1 ]]; then
  ftp "retirar instalador temporal" "rm $installer" || echo "::error::Retiro no confirmado; prueba revoca automáticamente por caducidad."
 fi
}
trap cleanup EXIT
if grep -Fxq "$installer" antes/lista.txt;then exit 1;fi
installer_uploaded=1
ftp "publicar instalador temporal" "put release/installer.php -o .$installer.upload.php; mv .$installer.upload.php $installer; get $installer -o verificado/installer.php"
cmp release/installer.php verificado/installer.php
[[ "$(http_code "$origin/$installer")" == 404 ]]
curl -fsS --connect-timeout 15 --max-time 205 -X POST -H "X-JJP-Release-Proof: $proof" -H 'Cache-Control: no-store' --data-urlencode "proof=$proof" "$origin/$installer" -o verificado/install.json
JJP_RELEASE_PROOF="$proof" python3 - "$tag" <<'PY'
import hashlib,hmac,json,os,sys
from pathlib import Path
data=json.loads(Path("verificado/install.json").read_text())
payload=data["payload"]
signature=hmac.new(os.environ["JJP_RELEASE_PROOF"].encode(),payload.encode(),hashlib.sha256).hexdigest()
if not hmac.compare_digest(signature,data["firma"]):raise SystemExit("Constancia no autenticada")
result=json.loads(payload)
if result.get("schema")!="JJP_MARKETING_CRON_INSTALL_V1" or result.get("tag")!=sys.argv[1]:raise SystemExit("Constancia inválida")
if result.get("ok") is not True:raise SystemExit("Instalación detenida: "+str(result.get("error","NO_CERTIFICADA")))
print("Cron privado actualizado; acceso Graph al libro actual acreditado.")
refresh=result.get("refresh")
if refresh in ("VALIDADO","SIN_CAMBIOS"):
    print("Lectura real Marketing vigente:",refresh,"; caché verificada:",result.get("verificadoUTC"))
    Path("verificado/refresh-ok").write_text("OK")
else:
    code=result.get("codigo","LECTURA_NO_CERTIFICADA")
    if not isinstance(code,str) or len(code)>80 or not all(c in "ABCDEFGHIJKLMNOPQRSTUVWXYZ_0123456789" for c in code):code="LECTURA_NO_CERTIFICADA"
    print("::warning::Lectura inmediata no certificada: "+code)
    Path("verificado/refresh-error").write_text(code)
print("Diagnóstico último cron:",result.get("cronObservado","NO_CONFIRMADO"))
PY
unset proof
ftp "retirar instalador temporal" "rm $installer"
installer_uploaded=0
[[ "$(http_code "$origin/$installer")" == 404 ]]
# Activate index only after the API, JS and private cron have been verified.
ftp "revalidar entrada actual" "get index.php -o verificado/index.current.php"
cmp antes/index.php verificado/index.current.php
if ! cmp -s antes/index.php release/index.php; then
 ftp "preparar nueva entrada" "put release/index.php -o .marketing-index-$tag.php; get .marketing-index-$tag.php -o verificado/index.stage.php"
 cmp release/index.php verificado/index.stage.php
 ftp "activar entrada" "mv .marketing-index-$tag.php index.php; get index.php -o verificado/index.final.php"
 cmp release/index.php verificado/index.final.php
fi
case "$(http_code "$origin/")" in 200|302|303|401|403) ;; *)
 echo "::error::HTTP no validado; comprobar identidad antes de revertir."
 ftp "comparar entrada antes de revertir" "get index.php -o verificado/index.rollback-check.php"
 if cmp -s release/index.php verificado/index.rollback-check.php; then
   ftp "reponer únicamente entrada anterior" "put antes/index.php -o .marketing-rollback-$tag.php; mv .marketing-rollback-$tag.php index.php; get index.php -o verificado/index.rollback.php"
   cmp antes/index.php verificado/index.rollback.php
 else
   echo "::error::Entrada modificada externamente; no sobrescribir."
 fi
 echo "::error::El cron privado puede estar instalado. Respaldo: $backup/index.php."
 exit 1;;
esac
if [[ ! -f verificado/refresh-ok ]];then
 echo "::error::Cambio visual publicado; la lectura inmediata de Marketing no quedó certificada: $(cat verificado/refresh-error). No volver a publicar sin revisar."
 exit 1
fi
printf '### Marketing: publicación comprobada\n\n- API agregada protegida y JS verificado.\n- Cron privado existente ampliado; no se creó otro cron.\n- Acceso Graph al catálogo vigente y lectura real del Excel/caché comprobados.\n- Primera lectura comprobada; confirmar segundo corte después del siguiente cron.\n- Respaldo del router: %s/index.php.\n- Respaldo del cron: dashboard_excel_cron.php.pre-marketing-v1.bak (privado).\n' "$backup" >> "$GITHUB_STEP_SUMMARY"
