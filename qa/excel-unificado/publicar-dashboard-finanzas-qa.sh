#!/usr/bin/env bash
set -euo pipefail
umask 077
: "${FTP_SERVER:?}" "${FTP_USERNAME:?}" "${FTP_PASSWORD:?}"
tag="$GITHUB_RUN_ID-$GITHUB_RUN_ATTEMPT"
[[ "$tag" =~ ^[0-9]+-[0-9]+$ ]]
src=qa/excel-unificado
origin=https://portal.juanpablo.com.mx/dashboard
mkdir -p vivo paquete verificado
ftp(){
 local label="$1" cmds="$2" attempt
 for attempt in 1 2 3; do
   echo "FTPS: $label, intento $attempt"
   if timeout --kill-after=5s 180s lftp -u "$FTP_USERNAME","$FTP_PASSWORD" "ftp://$FTP_SERVER:21" -e "set cmd:fail-exit yes; set ftp:passive-mode true; set ftp:ssl-force true; set ftp:ssl-protect-data true; set ftp:ssl-auth TLS; set ftp:sync-mode true; set ssl:verify-certificate yes; set ssl:check-hostname yes; set net:timeout 35; set net:max-retries 2; $cmds; bye;"; then return 0; fi
   if ((attempt<3));then sleep 10;fi
 done
 return 1
}
ftp "inventario y copia index solo lectura" "cls -1 > vivo/lista.txt; get index.php -o vivo/index.php"
python3 "$src/preparar-dashboard-finanzas-qa.py" inventory vivo/index.php > vivo/assets.txt
commands=""
while IFS= read -r file; do
 [[ "$file" =~ ^[A-Za-z0-9][A-Za-z0-9_.-]*\.js$ ]]
 commands+="get $file -o vivo/$file; "
done < vivo/assets.txt
ftp "lectura de los scripts vigentes" "$commands"
python3 "$src/preparar-dashboard-finanzas-qa.py" build vivo paquete "$tag" "$src/datos-finanzas-qa.template.php" "$src/motor-excel.php"
while IFS= read -r file; do
 [[ "$file" =~ ^(datos-finanzas-unificado-qa-|dashboard-finanzas-unificado-qa-|finanzas-qa-)[A-Za-z0-9_.-]+\.(php|js)$ ]]
 if grep -Fxq "$file" vivo/lista.txt;then echo "Ruta preexistente; cancelar";exit 1;fi
 if [[ "$file" == *.php ]];then php -l "paquete/$file";else node --check "paquete/$file";fi
done < paquete/rutas.txt
php "paquete/datos-finanzas-unificado-qa-$tag.php" --test "$src/motor-excel.php"
# Publish versioned compatibility API and cloned scripts first; QA page last.
commands=""
while IFS= read -r file; do
 commands+="put paquete/$file -o .$file.upload.php; mv .$file.upload.php $file; get $file -o verificado/$file; "
done < paquete/rutas.txt
ftp "publicar archivos exclusivos de QA y recuperar index actual" "$commands get index.php -o verificado/index.php"
while IFS= read -r file;do cmp "paquete/$file" "verificado/$file";done < paquete/rutas.txt
cmp vivo/index.php verificado/index.php
for file in "datos-finanzas-unificado-qa-$tag.php" "dashboard-finanzas-unificado-qa-$tag.php";do
 code="$(curl -sS --retry 2 --connect-timeout 10 --max-time 25 -o /dev/null -w '%{http_code}' "$origin/$file")"
 echo "Acceso sin sesión $file: HTTP $code"
 case "$code" in 302|303|401|403) ;; *) echo "Acceso no autenticado no certificado";exit 1;;esac
done
echo "QA: $origin/dashboard-finanzas-unificado-qa-$tag.php"
echo "index.php intacto. No se subieron motores, caches, cron ni datos reales."
printf '### Dashboard financiero QA\n\n%s\n\nindex.php intacto. API de lectura restringida y activos con nombres independientes.\n' "$origin/dashboard-finanzas-unificado-qa-$tag.php" >> "$GITHUB_STEP_SUMMARY"
