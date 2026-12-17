#!/usr/bin/env bash
set -euo pipefail
umask 077
: "${FTP_SERVER:?}" "${FTP_USERNAME:?}" "${FTP_PASSWORD:?}"
[[ "${GITHUB_REF:-}" == refs/heads/main ]]
: "${MODO:=preparar}"
[[ "$MODO" == preparar || "$MODO" == publicar ]]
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
python3 "$root/componentes.py"
protected "$origin/$backup/respaldo-original.tar.gz"
ftps_transfer get antes/index.php index.php
python3 "$root/preparar.py" paths antes/index.php > antes/vistas.txt
mapfile -t views < antes/vistas.txt
[[ "${#views[@]}" == 2 ]]
old_view="${views[0]}"
old_legacy="${views[1]}"
ftps_transfer get "antes/$old_view" "$old_view"
ftps_transfer get "antes/$old_legacy" "$old_legacy"
calendar="$(python3 "$root/preparar.py" calendar "antes/$old_view")"
ftps_transfer get "antes/$calendar" "$calendar"
python3 "$root/preparar.py" css > antes/hojas.txt
mapfile -t sheets < antes/hojas.txt
for sheet in "${sheets[@]}"; do ftps_transfer get "antes/$sheet" "$sheet"; done
python3 "$root/preparar.py" js > antes/js-fuentes.txt
mapfile -t js_sources < antes/js-fuentes.txt
js_downloaded=()
for item in "${js_sources[@]}"; do
  if ftps_transfer get "antes/$item" "$item"; then
    js_downloaded+=("$item")
  else
    echo "::warning::No se pudo verificar $item; se conservan los JS originales."
  fi
done
new_view="dashboard-perfiles-vigente-$tag.php"
new_legacy="index-ventas-legado-$tag.php"
new_css=styles-consolidado.css
python3 "$root/preparar.py" build antes release "$tag" archivo/estilos-raiz-20261217/dashboard-calendar-controls.css
mapfile -t js_assets < release/js-assets.txt
for file in antes/index.php "antes/$old_view" "antes/$old_legacy" release/index.php "release/$new_view" "release/$new_legacy"; do php -l "$file"; done
# Inventory of observed root only; a missing textual reference never authorizes deletion.
timeout --kill-after=5s 120s lftp -u "$FTP_USERNAME","$FTP_PASSWORD" "ftp://$FTP_SERVER:21" -e "set cmd:fail-exit yes; set ftp:passive-mode true; set ftp:ssl-force true; set ftp:ssl-protect-data true; set ftp:ssl-auth TLS; set ssl:verify-certificate yes; set ssl:check-hostname yes; set net:timeout 35; set net:max-retries 1; cls -a -1 > antes/lista.txt; bye;"
mkdir -p informe
cp "release/$new_css" informe/styles.css
cp release/js-status.txt informe/estado-js.txt
for item in "${js_assets[@]}"; do cp "release/$item" informe/; done
python3 "$root/inventario.py" antes "informe/inventario.md"
if [[ "$MODO" == preparar ]]; then
  echo "Preparacion sin escrituras FTPS. Revisar artefacto e inventario antes de publicar."
  exit 0
fi
for asset in "$new_css" "$new_view" "$new_legacy" "${js_assets[@]}"; do
  if grep -Fxq "$asset" antes/lista.txt || grep -Fxq "./$asset" antes/lista.txt; then
    echo "::error::Activo de destino existente. No sobrescribir."
    exit 1
  fi
done
archive="consolidacion-dashboard-previa-$tag.tar.gz"
(cd antes && sha256sum index.php "$old_view" "$old_legacy" "$calendar" "${sheets[@]}" "${js_downloaded[@]}" > manifest.sha256 &&
 tar -czf "../$archive" manifest.sha256 index.php "$old_view" "$old_legacy" "$calendar" "${sheets[@]}" "${js_downloaded[@]}")
ftps_transfer put "$archive" "$backup/$archive"
ftps_transfer get "verificado/$archive" "$backup/$archive"
cmp "$archive" "verificado/$archive"
protected "$origin/$backup/$archive"
for asset in "$new_css" "$new_view" "$new_legacy" "${js_assets[@]}"; do
  ftps_transfer put "release/$asset" "$asset"
  ftps_transfer get "verificado/$asset" "$asset"
  cmp "release/$asset" "verificado/$asset"
done
curl -fsS --connect-timeout 10 --max-time 40 -o "verificado/$new_css.https" "$origin/$new_css?revision=$tag"
cmp "release/$new_css" "verificado/$new_css.https"
for item in "${js_assets[@]}"; do
  curl -fsS --connect-timeout 10 --max-time 40 -o "verificado/$item.https" "$origin/$item?revision=$tag"
  cmp "release/$item" "verificado/$item.https"
done
protected "$origin/$new_view"
protected "$origin/$new_legacy"
stage="$backup/stage-consolidacion-$tag.php"
ftps_transfer put release/index.php "$stage"
ftps_transfer get verificado/index.php.stage "$stage"
cmp release/index.php verificado/index.php.stage
protected "$origin/$stage"
# Check ALL inputs still identical before changing the only entry point.
for item in index.php "$old_view" "$old_legacy" "$calendar" "${sheets[@]}" "${js_downloaded[@]}"; do
  ftps_transfer get "verificado/$item.current" "$item"
  cmp "antes/$item" "verificado/$item.current"
done
if ! timeout --kill-after=5s 120s lftp -u "$FTP_USERNAME","$FTP_PASSWORD" "ftp://$FTP_SERVER:21" -e "set cmd:fail-exit yes; set ftp:passive-mode true; set ftp:ssl-force true; set ftp:ssl-protect-data true; set ftp:ssl-auth TLS; set ftp:sync-mode true; set ssl:verify-certificate yes; set ssl:check-hostname yes; set net:timeout 35; set net:max-retries 1; mv $stage index.php; bye;"; then
 echo "::warning::Activacion interrumpida; verificar estado antes de cualquier nueva publicacion."
fi
if ! ftps_transfer get verificado/index.php.final index.php; then
 echo "::error::Estado final no confirmado. No repetir sin comprobar."
 exit 1
fi
if ! cmp -s release/index.php verificado/index.php.final; then
 if cmp -s antes/index.php verificado/index.php.final; then
   echo "::error::Entrada anterior intacta. La consolidacion no se activo."
 else
   echo "::error::Entrada inesperada. No sobrescribir ni reintentar."
 fi
 exit 1
fi
echo "CSS general y agrupaciones JS verificadas (cuando aplican) activados en ambas vistas. Sin borrados; verificar dashboard autenticado y perfiles antes de retirar historicos."
