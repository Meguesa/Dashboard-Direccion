<?php
declare(strict_types=1);
/* Vista de conciliacion QA. Unica fuente: el motor privado ya instalado.
 * Nunca se publican movimientos individuales, clientes ni credenciales.
 */
const XQ_DIR='/home/juanpab1/bi-ingresos-privado/excel-unificado-qa';
const XQ_HASHES=__XQ_HASHES__;
const XQ_OLD_MOTOR='__XQ_OLD_MOTOR__';
const XQ_STAGE='__XQ_STAGE__';
const XQ_LEGACY=['egresos-2022','egresos-2023'];
function xqVersion():string {
    if(realpath(XQ_DIR)!==XQ_DIR||is_link(XQ_DIR))return 'INVALIDA';
    $version='ACTUALIZADA';
    foreach(XQ_HASHES as $file=>$hash){
        $p=XQ_DIR.'/'.$file;
        if(is_link($p)||!is_file($p))return 'INVALIDA';
        $actual=(string)hash_file('sha256',$p);
        if(hash_equals($hash,$actual))continue;
        if($file==='motor-excel.php'&&hash_equals(XQ_OLD_MOTOR,$actual)){$version='PENDIENTE';continue;}
        return 'INVALIDA';
    }
    return $version;
}
function xqBackup(string $path,string $data):void {
    if(is_link($path))throw new RuntimeException('RESPALDO_NO_VALIDO');
    if(is_file($path)){
        if(!hash_equals(XQ_OLD_MOTOR,(string)hash_file('sha256',$path)))throw new RuntimeException('RESPALDO_NO_VALIDO');
        return;
    }
    $temp=tempnam(XQ_DIR,'xq_bak_');if($temp===false)throw new RuntimeException('RESPALDO_NO_CREADO');
    try{
        chmod($temp,0600);
        if(file_put_contents($temp,$data,LOCK_EX)!==strlen($data)||!hash_equals(XQ_OLD_MOTOR,(string)hash_file('sha256',$temp)))throw new RuntimeException('RESPALDO_INCOMPLETO');
        if(!rename($temp,$path))throw new RuntimeException('RESPALDO_NO_PUBLICADO');
    }finally{if(is_file($temp))unlink($temp);}
}
function xqUpgrade():array {
    umask(0077);$lock=fopen(XQ_DIR.'/unificado.lock','c');
    if(!$lock||!flock($lock,LOCK_EX|LOCK_NB))throw new RuntimeException('QA_OCUPADA');
    $tmp=null;
    try{
        $version=xqVersion();
        if($version==='ACTUALIZADA')return ['estado'=>'YA_ACTUALIZADA','cachesConservadas'=>true];
        if($version!=='PENDIENTE')throw new RuntimeException('INTEGRIDAD_QA_NO_CERTIFICADA');
        $stage=__DIR__.'/'.XQ_STAGE;
        if(realpath($stage)!==$stage||is_link($stage)||is_link($stage.'/motor-excel.php'))throw new RuntimeException('STAGING_NO_CERTIFICADO');
        $new=file_get_contents($stage.'/motor-excel.php');
        if(!is_string($new)||!hash_equals(XQ_HASHES['motor-excel.php'],hash('sha256',$new)))throw new RuntimeException('SHA_NUEVO_NO_COINCIDE');
        token_get_all($new,TOKEN_PARSE);
        $path=XQ_DIR.'/motor-excel.php';$old=file_get_contents($path);
        if(!is_string($old)||!hash_equals(XQ_OLD_MOTOR,hash('sha256',$old)))throw new RuntimeException('SHA_ANTERIOR_NO_COINCIDE');
        xqBackup(XQ_DIR.'/motor-excel.pre-formulas-compartidas.php',$old);
        $tmp=tempnam(XQ_DIR,'xq_up_');if($tmp===false)throw new RuntimeException('TEMPORAL_NO_CREADO');
        chmod($tmp,0600);
        if(file_put_contents($tmp,$new,LOCK_EX)!==strlen($new)||!hash_equals(XQ_HASHES['motor-excel.php'],(string)hash_file('sha256',$tmp)))throw new RuntimeException('ESCRITURA_INCOMPLETA');
        if(!rename($tmp,$path))throw new RuntimeException('ACTUALIZACION_NO_PUBLICADA');
        clearstatcache(true,$path);
        if(function_exists('opcache_invalidate'))@opcache_invalidate($path,true);
        if(xqVersion()!=='ACTUALIZADA')throw new RuntimeException('INTEGRIDAD_POSTERIOR_NO_CERTIFICADA');
        return ['estado'=>'ACTUALIZADA','cachesConservadas'=>true,'respaldo'=>'motor-excel.pre-formulas-compartidas.php','cronSinCambios'=>true];
    }finally{if($tmp!==null&&is_file($tmp))unlink($tmp);flock($lock,LOCK_UN);fclose($lock);}
}
function xqLegacySummary(array $state):array {
    $out=[];
    foreach(XQ_LEGACY as $key){
        $c=xqData($key,$state);
        if($c===null){$out[$key]=null;continue;}
        $count=0;$tot=['importe'=>0,'pagado'=>0,'porPagar'=>0];$months=[];$warnings=0;$missing=[];$all=true;
        foreach($c['data']['meses']??[] as $m=>$entry){
            $a=$entry['auditoria']??[];
            if(($a['validado']??false)!==true||!isset($a['registros'],$a['totalesMicros']['importe'],$a['totalesMicros']['pagado'],$a['totalesMicros']['porPagar'])){$all=false;continue;}
            $count+=$a['registros'];foreach($tot as $k=>&$v)$v+=$a['totalesMicros'][$k];unset($v);
            $warnings+=count($a['advertencias']??[]);$missing=array_merge($missing,$a['camposAusentes']??[]);
            $months[$m]=['registros'=>$a['registros'],'totales'=>$a['totales'],'control'=>$a['control'],'advertencias'=>count($a['advertencias']??[])];
        }
        $out[$key]=['meses'=>count($months),'validado'=>$all&&count($months)===12,'registros'=>$count,'totales'=>array_map(fn($v)=>$v/1000000,$tot),'advertencias'=>$warnings,'camposAusentes'=>array_values(array_unique($missing)),'detalleMensual'=>$months,'verificadoUTC'=>$c['verificadoUTC']];
        unset($c);
    }return $out;
}
function xqKey(string $k):bool {
    return (bool)preg_match('/^(ingresos-20\d{2}-(?:0[1-9]|1[0-2])|(?:egresos|ventas|marketing)-20\d{2}|contratos-todo)$/D',$k);
}
function xqPick(array $a,array $fields):array {return array_intersect_key($a,array_flip($fields));}
function xqState():array {
    $s=hsRead('unificado_estado.json');$catalogos=[];$files=[];
    foreach(['ingresos','egresos','ventas','contratos','marketing'] as $area){
        $c=$s['catalogos'][$area]??[];$keys=[];
        foreach($c['fuentes']??[] as $key){
            if(!is_string($key)||!xqKey($key)||!str_starts_with($key,$area.'-'))continue;
            $keys[]=$key;$a=$s['fuentes'][$key]??[];
            $path=XQ_DIR.'/xu_'.$key.'.json';
            $present=!is_link($path)&&is_file($path)&&filesize($path)>0;
            $status=$a['estado']??'PENDIENTE';
            $ok=$present&&in_array($status,['VALIDADO','SIN_CAMBIOS'],true);
            $files[$key]=['area'=>$area,'periodo'=>substr($key,strlen($area)+1),
                'estado'=>$status,'cachePresente'=>$present,'procesado'=>$ok,
                'ultimoIntentoUTC'=>$a['ultimoIntentoUTC']??null,
                'codigo'=>isset($a['codigo'])&&preg_match('/^[A-Z0-9_]{3,80}$/D',(string)$a['codigo'])?$a['codigo']:null];
        }
        $catalogos[$area]=['estado'=>$c['estado']??'PENDIENTE','archivos'=>count($keys),
            'procesados'=>count(array_filter($keys,fn($k)=>$files[$k]['procesado']))];
    }
    krsort($files);
    return ['build'=>XU_BUILD,'catalogos'=>$catalogos,'archivos'=>$files,
        'procesados'=>count(array_filter($files,fn($f)=>$f['procesado'])),
        'total'=>count($files),'produccionSinCambios'=>true,'soloLecturaExcel'=>true];
}
function xqData(string $key,array $state):?array {
    if(!xqKey($key)||empty($state['archivos'][$key]['procesado']))return null;
    $area=$state['archivos'][$key]['area'];
    $a=hsRead('xu_'.$key.'.json');
    if(empty($a['id'])||empty($a['etag'])||($a['schema']??null)!==XU_BUILD.'-'.$area||!is_array($a['data']??null))return null;
    return ['verificadoUTC'=>$a['verificadoUTC']??null,'data'=>$a['data']];
}
function xqMonth(array $state,string $m):array {
    if(!preg_match('/^20\d{2}-(?:0[1-9]|1[0-2])$/D',$m))throw new RuntimeException('PERIODO_INVALIDO');
    $y=substr($m,0,4);$r=['mes'=>$m,'ingresos'=>null,'egresos'=>null,'ventas'=>null,'contratos'=>null,'marketing'=>null];
    $c=xqData('ingresos-'.$m,$state);
    if(($c['data']['validado']??false)===true&&($c['data']['mes']??null)===$m){
        $d=$c['data'];$r['ingresos']=xqPick($d,['registros','total','totalCaratula','diferenciaCentavos','porBanco','porCategoriaCentavos']);
        $r['ingresos']['metasCaratula']=count($d['filasMetaCaratula']??[]);
        $r['ingresos']['verificadoUTC']=$c['verificadoUTC'];
    }unset($c,$d);
    $c=xqData('egresos-'.$y,$state);$a=$c['data']['meses'][$m]['auditoria']??null;
    if(($a['validado']??false)===true){
        $r['egresos']=xqPick($a,['registros','totales']);
        $r['egresos']['advertencias']=count($a['advertencias']??[]);
        $t=$a['totalesMicros']??[];
        $r['egresos']['diferenciaOrigen']=isset($t['importe'],$t['pagado'],$t['porPagar'])?($t['importe']-$t['pagado']-$t['porPagar'])/1000000:null;
        $r['egresos']['verificadoUTC']=$c['verificadoUTC'];
    }unset($c,$a,$t);
    $c=xqData('ventas-'.$y,$state);$a=$c['data']['auditoria']['meses'][$m]??null;
    if(is_array($a)){
        $r['ventas']=xqPick($a,['registros','ventasCentavos','semanasCentavos','diferenciaCentavos','metaCentavos','metaDireccionCentavos','metaUiDireccionCentavos','uiVentasCentavos','ventas2025Centavos','uiVentas2025Centavos','referencia2025MesCompleto']);
        $ui=$c['data']['auditoria']['uiDetalle']['meses'][$m]??null;
        $r['ventas']['uiDetalle']=is_array($ui)?xqPick($ui,['registros','ventasCentavos','capillas','parque']):null;
        $r['ventas']['verificadoUTC']=$c['verificadoUTC'];
    }unset($c,$a,$ui);
    $c=xqData('contratos-todo',$state);$a=$c['data']['auditoria']['porMes'][$m]??null;
    if(is_array($a)){
        $r['contratos']=xqPick($a,['candidatos','contratosUnicosNoRepetidos','filasRepetidasIgnoradas','marcasCancelacion','importesSinValor','porHoja']);
        $r['contratos']['verificadoUTC']=$c['verificadoUTC'];
    }unset($c,$a);
    $c=xqData('marketing-'.$y,$state);
    foreach($c['data']['marketing']??[] as $row)if(($row['mes']??null)===$m){
        $r['marketing']=xqPick($row,['fuente','estado','metaMinima','metaMaxima','leadsGenerados','leadsEfectivos','numeroVentas','conversionLeads','ventaTotalDigital','inversionTotalDigital','costoPorLead','costoPorVenta','roi']);
        $r['marketing']['verificadoUTC']=$c['verificadoUTC'];break;
    }
    if(is_array($r['marketing'])){
        $r['marketing']['medios']=[];
        foreach($c['data']['marketingMedios']??[] as $row)if(($row['mes']??null)===$m)
            $r['marketing']['medios'][]=xqPick($row,['medio','fuente','atribucion','leadsGenerados','leadsEfectivos','numeroVentas','ventaTotalDigital','inversionTotalDigital','roi']);
        $r['marketing']['redes']=[];
        foreach($c['data']['marketingRedes']??[] as $row)if(($row['mes']??null)===$m)
            $r['marketing']['redes'][]=xqPick($row,['red','alcanceTotal','interacciones','seguidoresGanados','visualizaciones','tasaEngagement']);
        $r['marketing']['incidencias']=array_values(array_map(fn($a)=>xqPick($a,['mes','campo','codigo']),array_filter($c['data']['incidencias']??[],fn($a)=>($a['mes']??null)===$m)));
    }unset($c);
    return $r;
}
function xqProcess(string $key,array $state):array {
    if(!xqKey($key)||!isset($state['archivos'][$key]))throw new RuntimeException('FUENTE_NO_CATALOGADA');
    $f=$state['archivos'][$key];
    if($f['procesado'])return ['estado'=>'YA_PROCESADO','fuente'=>$key];
    // Solo un archivo por solicitud. No programa cron ni ejecuta shell.
    // disk_free_space es espacio fisico; no certifica la cuota de la cuenta.
    $free=disk_free_space(XQ_DIR);
    if($free===false||$free<268435456)throw new RuntimeException('ESPACIO_FISICO_INSUFICIENTE');
    umask(0077);
    $lock=fopen(XQ_DIR.'/unificado.lock','c');
    if(!$lock||!flock($lock,LOCK_EX|LOCK_NB))throw new RuntimeException('QA_OCUPADA');
    try{
        $config=require XQ_DIR.'/fuentes.php';$token=hsToken();
        $cut=(new DateTimeImmutable('now',new DateTimeZone('America/Monterrey')))->format('Y-m');
        $area=$f['area'];$found=xuDiscover($area,$config[$area],$token,$cut);
        if(!isset($found[$key]))throw new RuntimeException('ORIGEN_NO_LOCALIZADO');
        $result=xuProcessSource($found[$key],$token);
        $s=hsRead('unificado_estado.json',['fuentes'=>[],'catalogos'=>[]]);$s['build']=XU_BUILD;
        $s['catalogos'][$area]=['estado'=>'VALIDADO','fuentes'=>array_keys($found),'verificadoUTC'=>hsNow()];
        $s['fuentes'][$key]=$result+['ultimoIntentoUTC'=>hsNow()];
        if(in_array($result['estado']??'', ['VALIDADO','SIN_CAMBIOS'],true))
            $s['pendientes']=array_values(array_filter($s['pendientes']??[],fn($k)=>$k!==$key));
        hsWrite('unificado_estado.json',$s);
        return $result;
    }finally{flock($lock,LOCK_UN);fclose($lock);}
}
if(PHP_SAPI==='cli'){
    if(($argv[1]??'')!=='--test')exit(1);
    foreach(['ingresos-2026-09','egresos-2022','ventas-2026','contratos-todo','marketing-2026'] as $k)if(!xqKey($k))exit(2);
    foreach(['../config','contratos-2026','ingresos-2026-13','ingresos-2026','ventas-2026/../'] as $k)if(xqKey($k))exit(3);
    if(xqPick(['total'=>123,'cliente'=>'privado'],['total'])!==['total'=>123])exit(4);
    echo "Validacion de claves y filtro de campos OK\n";exit;
}
require_once dirname(__DIR__).'/includes/bootstrap.php';
require_once dirname(__DIR__).'/includes/portal-access.php';
portal_require_authentication();
if(strtolower(trim((string)(portal_user()['email']??'')))!=='gabriel.guerra@juanpablo.com.mx'||!portal_user_can_tool('dashboard')){http_response_code(403);exit('QA restringida.');}
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');
if(empty($_SESSION['excel_unificado_control_csrf']))$_SESSION['excel_unificado_control_csrf']=bin2hex(random_bytes(32));
$csrf=$_SESSION['excel_unificado_control_csrf'];
$version=xqVersion();
if($version==='INVALIDA'){http_response_code(409);exit('Integridad del motor instalado no certificada; no se hicieron cambios.');}
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
    header('Content-Type: application/json; charset=utf-8');
    if(!is_string($_POST['csrf']??null)||!hash_equals($csrf,$_POST['csrf'])){http_response_code(403);exit('{"error":"CSRF_INVALIDO"}');}
    session_write_close();
    try{
        $action=$_POST['accion']??'';
        if($action==='actualizarMotor'){$out=xqUpgrade();}
        else{
        if(xqVersion()!=='ACTUALIZADA')throw new RuntimeException('ACTUALIZAR_CORRECCION_PRIMERO');
        require_once XQ_DIR.'/ejecucion.php';
        if(!function_exists('egLegacySharedSums'))throw new RuntimeException('VERSION_PHP_NO_ACTUALIZADA');
        $s=xqState();
        if($action==='estado')$out=$s+['historicosEgresos'=>xqLegacySummary($s)];
        elseif($action==='mes'&&is_string($_POST['mes']??null))$out=xqMonth($s,$_POST['mes']);
        elseif($action==='procesar'&&is_string($_POST['fuente']??null))$out=xqProcess($_POST['fuente'],$s);
        else throw new RuntimeException('ACCION_INVALIDA');
        }
        echo json_encode($out,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    }catch(Throwable $e){http_response_code(409);$m=$e->getMessage();echo json_encode(['estado'=>'INCIDENCIA','codigo'=>preg_match('/^[A-Z0-9_]{3,80}$/D',$m)?$m:'OPERACION_NO_CERTIFICADA']);}
    exit;
}
if(($_SERVER['REQUEST_METHOD']??'GET')!=='GET'){http_response_code(405);exit;}
session_write_close();
$cut=(new DateTimeImmutable('now',new DateTimeZone('America/Monterrey')))->format('Y-m');
?><!doctype html>
<html lang="es"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Dashboard Dirección · Conciliación Excel QA</title>
<style>
:root{color-scheme:light;font-family:system-ui;color:#173e36;background:#f5f7f6}body{max-width:1200px;margin:28px auto;padding:0 18px}h1{font-size:26px;margin-bottom:6px}h2{font-size:20px;margin:24px 0 10px}p{line-height:1.45}button,select,input{font:inherit;padding:8px;border-radius:5px;border:1px solid #bacbc4}button{background:#145d51;color:white;cursor:pointer}button:disabled{background:#777;cursor:default}section{background:white;border:1px solid #d5e0da;border-radius:10px;padding:14px;margin:12px 0}.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:12px}.card{background:#fff;border:1px solid #d5e0da;padding:14px;border-radius:8px}.card h3{font-size:15px;margin:0 0 10px}.kpi{font-size:23px;font-weight:650;letter-spacing:-.6px}.note{font-size:13px;color:#52645d}.warn{color:#985700}table{width:100%;border-collapse:collapse;font-size:14px}th,td{text-align:left;border-bottom:1px solid #e1e8e3;padding:8px;overflow-wrap:anywhere}thead{background:#eaf1ee}progress{width:100%;height:14px;accent-color:#145d51}.scroll{overflow:auto;max-height:440px}dl{margin:6px 0}dt{font-size:13px;color:#52645d}dd{margin:0 0 7px;font-weight:550}a{color:#145d51}#msg{white-space:pre-wrap}
</style>
<h1>Dashboard de Dirección · Conciliación Excel QA</h1>
<p>Vista administrativa de validación. Lee exclusivamente la caché privada del motor unificado. No sustituye el Dashboard productivo, no escribe Excel y no modifica Servicios, Power Automate ni cron.</p>
<section><h2 style="margin-top:0">Corrección de Egresos 2022 y 2023 · fórmulas compartidas</h2><p>Motor privado: <strong id="version"><?=htmlspecialchars($version,ENT_QUOTES)?></strong>. La actualización respalda y sustituye exclusivamente motor-excel.php, manteniendo el esquema de las 38 cachés anteriores.</p><p><button id="upgrade">Instalar corrección</button> <button id="retry" disabled>Reprocesar Egresos 2022 y 2023</button></p><div id="upgradeStatus" role="status"></div><table><thead><tr><th>Ejercicio</th><th>Meses</th><th>Movimientos</th><th>Importe</th><th>Pagado</th><th>Por pagar</th><th>Control</th></tr></thead><tbody id="legacy"></tbody></table><p class="note">Comparación con extracción independiente de las versiones consultadas el 11/12/2026. Si el original cambia, una diferencia requiere revisión y no se fuerza a coincidir.</p></section>
<section><h2 style="margin-top:0">Cobertura histórica</h2><p id="count">Consultando caché…</p><progress id="progress" value="0" max="1"></progress><div id="catalog" class="grid"></div>
<p><button id="refresh">Actualizar estado</button> <button id="batch">Procesar hasta 3 pendientes</button> <button id="stop" disabled>Detener lote</button></p>
<p class="note">El lote ejecuta una petición por archivo, secuencialmente, solo mientras la página está abierta. Se detiene ante una incidencia. No programa trabajos. Espacio disponible de la cuota no certificado.</p><div id="msg" role="status" aria-live="polite"></div>
<details><summary>Ver archivos e incidencias</summary><div class="scroll"><table><thead><tr><th>Fuente</th><th>Estado</th><th>Última comprobación UTC</th><th>Incidencia</th></tr></thead><tbody id="files"></tbody></table></div></details></section>
<section><h2 style="margin-top:0">Comparación mensual</h2><label>Mes <input id="month" type="month" value="<?=htmlspecialchars($cut,ENT_QUOTES)?>" min="2000-01" max="<?=htmlspecialchars($cut,ENT_QUOTES)?>"></label> <button id="view">Consultar cifras</button><p class="note">Importes en MXN. Los meses no procesados se muestran como «Información no disponible», nunca como cero. Contratos candidatos no equivalen a ventas vigentes.</p><div class="grid" id="cards"></div><details><summary>Controles de Marketing y desglose</summary><div id="marketing"></div></details></section>
<p><a href="./">Abrir Dashboard actual (sin cambios)</a></p>
<script>
const csrf=<?=json_encode($csrf,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>;
const $=id=>document.getElementById(id);
const money=v=>typeof v==='number'&&Number.isFinite(v)?new Intl.NumberFormat('es-MX',{style:'currency',currency:'MXN'}).format(v):'Información no disponible';
const num=v=>typeof v==='number'&&Number.isFinite(v)?new Intl.NumberFormat('es-MX',{maximumFractionDigits:2}).format(v):'Información no disponible';
const cent=v=>typeof v==='number'?money(v/100):money(null);
const node=(tag,txt,cls)=>{const el=document.createElement(tag);el.textContent=txt;if(cls)el.className=cls;return el};
let state=null,busy=false,stop=false,version=<?=json_encode($version)?>;
const historical=['egresos-2022','egresos-2023'];
async function api(accion,params={}){
 const r=await fetch(location.pathname,{method:'POST',credentials:'same-origin',cache:'no-store',body:new URLSearchParams({csrf,accion,...params})});
 const data=await r.json();if(!r.ok)throw Error(data.codigo||data.error||'Solicitud no confirmada');return data;
}
function setBusy(b){busy=b;['refresh','batch','view','retry'].forEach(id=>$(id).disabled=b||version!=='ACTUALIZADA');$('upgrade').disabled=b||version==='ACTUALIZADA';$('stop').disabled=!b;}
function tableRows(target,rows){target.replaceChildren();for(const row of rows){const tr=node('tr','');for(const v of row)tr.append(node('td',v??'—'));target.append(tr);}}
function renderState(s){
 state=s;$('count').textContent=s.procesados+' / '+s.total+' archivos con caché y último estado satisfactorio';
 $('progress').max=Math.max(1,s.total);$('progress').value=s.procesados;$('catalog').replaceChildren();
 for(const [k,a] of Object.entries(s.catalogos)){const el=node('div','','card');el.append(node('h3',k),node('div',a.procesados+' / '+a.archivos,'kpi'),node('p',a.estado,'note'));$('catalog').append(el)}
 tableRows($('files'),Object.entries(s.archivos).map(([k,a])=>[k,a.procesado?'PROCESADO':a.estado,a.ultimoIntentoUTC,a.codigo]));
 const expected={'egresos-2022':[4347,57098440.82,46185213.26,10911179.82],'egresos-2023':[4782,64819491.15,49643840.79,15205564.24]};
 tableRows($('legacy'),historical.map(k=>{const a=s.historicosEgresos?.[k];if(!a)return [k.slice(-4),'—','—','—','—','—','Pendiente'];
 const ex=expected[k],t=a.totales,match=a.validado&&a.registros===ex[0]&&[t.importe,t.pagado,t.porPagar].every((v,i)=>Math.round(v*100)===Math.round(ex[i+1]*100));
 return [k.slice(-4),a.meses,num(a.registros),money(t.importe),money(t.pagado),money(t.porPagar),match?'Coincide con control independiente':'Revisar diferencias'];
 }));
}
function card(title,headline,data,entries){const el=node('div','','card');el.append(node('h3',title),node('div',headline,'kpi'));const dl=node('dl','');for(const [k,v] of entries){dl.append(node('dt',k),node('dd',v))}el.append(dl);if(data?.verificadoUTC)el.append(node('p','Verificación UTC: '+data.verificadoUTC,'note'));$('cards').append(el);}
async function view(){
 const m=await api('mes',{mes:$('month').value});$('cards').replaceChildren();$('marketing').replaceChildren();
 const i=m.ingresos,e=m.egresos,v=m.ventas,c=m.contratos,k=m.marketing;
 card('Ingresos',money(i?.total),i,[['Carátula',money(i?.totalCaratula)],['Movimientos',num(i?.registros)],['Diferencia contra carátula',cent(i?.diferenciaCentavos)],['Filas de control de metas',num(i?.metasCaratula)]]);
 card('Egresos · pagado',money(e?.totales?.pagado),e,[['Importe',money(e?.totales?.importe)],['Por pagar',money(e?.totales?.porPagar)],['Movimientos',num(e?.registros)],['Descuadre de origen',money(e?.diferenciaOrigen)]]);
 card('Ventas Previsión',cent(v?.ventasCentavos),v,[['Meta Dirección',cent(v?.metaDireccionCentavos)],['Meta asesores',cent(v?.metaCentavos)],['Comparativa 2025 (mes completo)',cent(v?.ventas2025Centavos)],['Diferencia semanal',cent(v?.diferenciaCentavos)]]);
 card('Ventas UI',cent(v?.uiVentasCentavos),v,[['Meta UI Dirección',cent(v?.metaUiDireccionCentavos)],['UI 2025 (mes completo)',cent(v?.uiVentas2025Centavos)],['Registros de UI_DETALLE',num(v?.uiDetalle?.registros)],['Importe UI_DETALLE',cent(v?.uiDetalle?.ventasCentavos)]]);
 card('Contratos · candidatos',num(c?.candidatos),c,[['Claves no repetidas',num(c?.contratosUnicosNoRepetidos)],['Filas de grupos repetidos',num(c?.filasRepetidasIgnoradas)],['No implica vigencia confirmada','Validación pendiente']]);
 card('Marketing · venta digital',money(k?.ventaTotalDigital),k,[['Inversión',money(k?.inversionTotalDigital)],['Leads',num(k?.leadsGenerados)],['Ventas',num(k?.numeroVentas)],['Venta / inversión',num(k?.roi)],['Fuente',k?.fuente??'Información no disponible']]);
 if(k){for(const a of k.incidencias??[])$('marketing').append(node('p',a.codigo+' '+(a.campo??''),'warn'));
 for(const a of k.medios??[])$('marketing').append(node('p',a.medio+' · venta '+money(a.ventaTotalDigital)+' · inversión '+money(a.inversionTotalDigital)+' · '+a.atribucion));
 for(const a of k.redes??[])$('marketing').append(node('p',a.red+' · alcance '+num(a.alcanceTotal)+' · visualizaciones '+num(a.visualizaciones)));}
}
async function refresh(){renderState(await api('estado'));await view();}
async function run(fn){if(busy)return;setBusy(true);try{await fn()}catch(e){$('msg').textContent='Incidencia: '+e.message;}finally{setBusy(false)}}
$('refresh').onclick=()=>run(refresh);$('view').onclick=()=>run(view);$('stop').onclick=()=>{stop=true;$('stop').disabled=true;};
$('batch').onclick=()=>run(async()=>{
 stop=false;renderState(await api('estado'));const pending=Object.entries(state.archivos).filter(([_,a])=>!a.procesado&&a.estado!=='INCIDENCIA').slice(0,3);
 if(!pending.length){$('msg').textContent='No hay pendientes nuevos. Revisar las incidencias, si existen.';return;}
 const messages=[];
 for(const [key] of pending){if(stop)break;$('msg').textContent=messages.concat('Procesando '+key+'…').join('\n');
 const r=await api('procesar',{fuente:key});messages.push(key+': '+r.estado+(r.codigo?' · '+r.codigo:''));$('msg').textContent=messages.join('\n');
 renderState(await api('estado'));if(!['VALIDADO','SIN_CAMBIOS','YA_PROCESADO'].includes(r.estado))break;}
 await view();});
$('upgrade').onclick=()=>run(async()=>{
 const r=await api('actualizarMotor');version='ACTUALIZADA';$('version').textContent=version;$('upgradeStatus').textContent=r.estado+' · Respaldo privado y cachés conservadas.';
 await refresh();
});
$('retry').onclick=()=>run(async()=>{
 stop=false;renderState(await api('estado'));const lines=[];
 for(const key of historical){
  if(stop)break;if(state.archivos[key]?.procesado){lines.push(key+': ya validado');continue;}
  $('upgradeStatus').textContent=lines.concat('Procesando '+key+'…').join(' | ');
  const r=await api('procesar',{fuente:key});lines.push(key+': '+r.estado+(r.codigo?' · '+r.codigo:''));
  $('upgradeStatus').textContent=lines.join(' | ');renderState(await api('estado'));
  if(!['VALIDADO','SIN_CAMBIOS','YA_PROCESADO'].includes(r.estado))break;
 }await view();
});
if(version==='ACTUALIZADA')run(refresh);else{setBusy(false);$('count').textContent='Instala primero la corrección. No se han modificado las cachés.';}
</script></html>
