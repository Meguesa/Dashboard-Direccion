<?php
declare(strict_types=1);
/* Refresh the existing private QA cache, only on explicit authorized POST.
 * Reuse installed engine and lock. No new reader, scheduler or production writer.
 */
const QR_DIR='/home/juanpab1/bi-ingresos-privado/excel-unificado-qa';
const QR_HASHES=__QR_HASHES__;
function qrPlan(string $current):array{
    if(!preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/D',$current))throw new RuntimeException('PERIODO_INVALIDO');
    $previous=(new DateTimeImmutable($current.'-01'))->modify('-1 month')->format('Y-m');
    $year=substr($current,0,4);
    // The commercial reader is certified only for 2026.
    return ['ingresos-'.$current,'ingresos-'.$previous,'egresos-'.$year,'ventas-'.$year,'contratos-todo','marketing-'.$year];
}
function qrIntegrity():bool{
    if(realpath(QR_DIR)!==QR_DIR||is_link(QR_DIR))return false;
    foreach(QR_HASHES as $file=>$hash){
        $p=QR_DIR.'/'.$file;
        if(is_link($p)||!is_file($p)||!hash_equals($hash,(string)hash_file('sha256',$p)))return false;
    }
    return true;
}
function qrArea(string $key):string{return explode('-',$key,2)[0];}
function qrStatus(array $plan):array{
    $state=hsRead('unificado_estado.json',['fuentes'=>[],'catalogos'=>[]]);
    $out=[];
    foreach($plan as $key){
        $a=$state['fuentes'][$key]??[];
        $p=QR_DIR.'/xu_'.$key.'.json';
        $available=!is_link($p)&&is_file($p)&&filesize($p)>0;
        $c=$available?hsRead('xu_'.$key.'.json'):null;
        $valid=$available&&is_array($c)&&!empty($c['id'])&&!empty($c['etag'])&&($c['schema']??null)===XU_BUILD.'-'.qrArea($key)&&isset($c['data']);
        $out[$key]=['estado'=>$a['estado']??'PENDIENTE','cacheDisponible'=>$valid,
          'verificadoUTC'=>$valid?($c['verificadoUTC']??null):null,
          'ultimoIntentoUTC'=>$a['ultimoIntentoUTC']??null,
          'codigo'=>is_string($a['codigo']??null)&&preg_match('/^[A-Z0-9_]{3,80}$/D',$a['codigo'])?$a['codigo']:null];
        unset($c);
    }
    return $out;
}
function qrRefresh(string $key,string $cut,array $plan):array{
    if(!in_array($key,$plan,true))throw new RuntimeException('FUENTE_NO_AUTORIZADA');
    if(!qrIntegrity())throw new RuntimeException('MOTOR_NO_CERTIFICADO');
    if(str_starts_with($key,'ventas-')&&$key!=='ventas-2026')throw new RuntimeException('EJERCICIO_COMERCIAL_NO_CERTIFICADO');
    $free=disk_free_space(QR_DIR);
    if($free===false||$free<268435456)throw new RuntimeException('ESPACIO_FISICO_INSUFICIENTE');
    umask(0077);
    $lock=fopen(QR_DIR.'/unificado.lock','c');
    if(!$lock||!flock($lock,LOCK_EX|LOCK_NB))throw new RuntimeException('QA_OCUPADA');
    try{
        $state=hsRead('unificado_estado.json',['fuentes'=>[],'catalogos'=>[]]);
        $area=qrArea($key);
        // A refresh is limited to the previously processed catalog. Do not introduce a new workbook.
        if(!in_array($key,$state['catalogos'][$area]['fuentes']??[],true))throw new RuntimeException('FUENTE_NO_CATALOGADA');
        $cfg=require QR_DIR.'/fuentes.php';
        $token=hsToken();
        $found=xuDiscover($area,$cfg[$area],$token,$cut);
        if(!isset($found[$key]))throw new RuntimeException('ORIGEN_NO_LOCALIZADO');
        $prior=hsRead('xu_'.$key.'.json');
        // Refuse a replacement with a different identity; requires independent validation.
        if(empty($prior['id'])||$prior['id']!==$found[$key]['id'])throw new RuntimeException('IDENTIDAD_ORIGEN_CAMBIADA');
        unset($prior);
        $r=xuProcessSource($found[$key],$token);
        $state['build']=XU_BUILD;
        $state['fuentes'][$key]=$r+['ultimoIntentoUTC'=>hsNow()];
        if(in_array($r['estado']??'',['VALIDADO','SIN_CAMBIOS'],true))
            $state['pendientes']=array_values(array_filter($state['pendientes']??[],fn($v)=>$v!==$key));
        // Preserve the validated catalog, including all historical entries.
        hsWrite('unificado_estado.json',$state);
        return ['resultado'=>$r,'fuentes'=>qrStatus($plan)];
    }finally{flock($lock,LOCK_UN);fclose($lock);}
}
if(PHP_SAPI==='cli'){
    if(($argv[1]??'')!=='--test')exit(1);
    if(qrPlan('2026-12')!==['ingresos-2026-12','ingresos-2026-11','egresos-2026','ventas-2026','contratos-todo','marketing-2026'])exit(2);
    if(qrPlan('2027-01')[1]!=='ingresos-2026-12')exit(3);
    if(qrArea('contratos-todo')!=='contratos'||in_array('../config',qrPlan('2026-12'),true))exit(4);
    echo "OK: plan limitado a fuentes recientes, cambio de año y lista de autorización.\n";exit;
}
require_once dirname(__DIR__).'/includes/bootstrap.php';
require_once dirname(__DIR__).'/includes/portal-access.php';
portal_require_authentication();
if(strtolower(trim((string)(portal_user()['email']??'')))!=='gabriel.guerra@juanpablo.com.mx'||!portal_user_can_tool('dashboard')){http_response_code(403);exit('QA restringida.');}
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');header('X-Robots-Tag: noindex, nofollow');header('Referrer-Policy: no-referrer');header('X-Frame-Options: DENY');
if(!qrIntegrity()){http_response_code(409);exit('Motor QA no certificado; no se realizaron cambios.');}
require_once QR_DIR.'/ejecucion.php';
$cut=(new DateTimeImmutable('now',new DateTimeZone('America/Monterrey')))->format('Y-m');
$plan=qrPlan($cut);
if(empty($_SESSION['qa_corte_csrf']))$_SESSION['qa_corte_csrf']=bin2hex(random_bytes(32));
$csrf=$_SESSION['qa_corte_csrf'];
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
    header('Content-Type: application/json; charset=utf-8');
    if(!is_string($_POST['csrf']??null)||!hash_equals($csrf,$_POST['csrf'])){http_response_code(403);exit('{"codigo":"CSRF_INVALIDO"}');}
    session_write_close();
    try{
        $action=$_POST['accion']??'';
        if($action==='estado')$out=['fuentes'=>qrStatus($plan)];
        elseif($action==='actualizar'&&is_string($_POST['fuente']??null))$out=qrRefresh($_POST['fuente'],$cut,$plan);
        else throw new RuntimeException('ACCION_INVALIDA');
        echo json_encode($out,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    }catch(Throwable $e){http_response_code(409);echo json_encode(['estado'=>'INCIDENCIA','codigo'=>preg_match('/^[A-Z0-9_]{3,80}$/D',$e->getMessage())?$e->getMessage():'ACTUALIZACION_NO_CERTIFICADA']);}
    exit;
}
if(($_SERVER['REQUEST_METHOD']??'GET')!=='GET'){http_response_code(405);exit;}
session_write_close();
?><!doctype html>
<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Actualizar corte Excel · QA</title>
<style>:root{color-scheme:light;font-family:system-ui;color:#173e36;background:#f5f7f6}body{max-width:1050px;margin:32px auto;padding:0 20px}h1{font-size:26px}section{background:white;border:1px solid #d5e0da;padding:20px;border-radius:10px;margin:16px 0}button{font:inherit;background:#145d51;border:0;border-radius:5px;color:white;padding:10px 16px;margin:5px 5px 5px 0;cursor:pointer}button:disabled{background:#777;cursor:default}table{width:100%;border-collapse:collapse;font-size:14px}td,th{text-align:left;border-bottom:1px solid #dde6e1;padding:10px}thead{background:#eaf1ee}p{line-height:1.5}small{color:#50635a}a{color:#145d51}#log{white-space:pre-wrap;font-size:14px}.scroll{overflow-x:auto}</style></head>
<body><h1>Actualizar corte Excel · QA</h1><p>Motor unificado existente · periodo <?=htmlspecialchars($cut,ENT_QUOTES,'UTF-8')?>.</p>
<section><p>Comprueba las seis fuentes del corte reciente. Descarga únicamente cuando cambió la versión de SharePoint. Si hay una incidencia se conserva la última caché válida; no se modifica Excel, producción, Power Automate ni cron. Los archivos históricos restantes no se reprocesan.</p>
<button id="start">Actualizar corte QA</button><button id="stop" disabled>Detener después del archivo actual</button><button id="status">Consultar estado</button>
<p id="log" role="status" aria-live="polite"></p><div class="scroll"><table><thead><tr><th>Fuente</th><th>Estado</th><th>Caché disponible</th><th>Verificación Monterrey</th><th>Incidencia</th></tr></thead><tbody id="rows"></tbody></table></div>
<p><small>La hora indica la comprobación del archivo, no un cierre contable. Si no existe acceso a la versión guardada, se detiene el lote. La cuota real de cPanel no se modifica ni se certifica desde esta página.</small></p>
<p><a href="dashboard-finanzas-unificado-qa-48852388011-1.php">Volver al Dashboard QA de integración comercial</a></p></section>
<script>
const csrf=<?=json_encode($csrf,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>,plan=<?=json_encode($plan,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>;
const $=id=>document.getElementById(id);let busy=false,stopped=false;
function setBusy(v){busy=v;$("start").disabled=v;$("status").disabled=v;$("stop").disabled=!v;}
async function request(accion,fuente=""){
 const r=await fetch(location.pathname,{method:"POST",credentials:"same-origin",cache:"no-store",body:new URLSearchParams({csrf,accion,fuente})});
 const d=await r.json();if(!r.ok)throw Error(d.codigo||"HTTP "+r.status);return d;
}
function render(data){
 const body=$("rows");body.replaceChildren();
 for(const key of plan){
  const a=data?.[key]||{},tr=document.createElement("tr");
  const stamp=a.verificadoUTC?new Date(a.verificadoUTC).toLocaleString("es-MX",{timeZone:"America/Monterrey"}):"—";
  for(const v of [key,a.estado||"PENDIENTE",a.cacheDisponible?"Sí":"No",stamp,a.codigo||"—"]){const td=document.createElement("td");td.textContent=v;tr.append(td);}
  body.append(tr);
 }
}
async function status(){if(busy)return;setBusy(true);try{render((await request("estado")).fuentes);}catch(e){$("log").textContent="Incidencia: "+e.message;}finally{setBusy(false);}}
$("status").onclick=status;
$("stop").onclick=()=>{stopped=true;$("stop").disabled=true;};
$("start").onclick=async()=>{
 if(busy)return;stopped=false;setBusy(true);const lines=[];
 try{
  for(const key of plan){
   if(stopped)break;
   $("log").textContent=lines.concat("Comprobando "+key+"…").join("\n");
   const d=await request("actualizar",key),r=d.resultado;
   lines.push(key+": "+r.estado+(r.codigo?" · "+r.codigo:""));
   render(d.fuentes);
   if(!["VALIDADO","SIN_CAMBIOS"].includes(r.estado))break;
  }
 }catch(e){lines.push("Incidencia: "+e.message);}
 finally{
  $("log").textContent=lines.join("\n")+"\n"+(stopped?"Lote detenido.":"Comprobación finalizada. Revisa los resultados antes de volver a QA.");
  setBusy(false);
 }
};
status();
</script></body></html>