<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/includes/bootstrap.php';
require_once dirname(__DIR__).'/includes/portal-access.php';
portal_require_authentication();
if(strtolower(trim((string)(portal_user()['email']??'')))!=='gabriel.guerra@juanpablo.com.mx'||!portal_user_can_tool('dashboard')){
    http_response_code(403);exit('QA restringida.');
}
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');
const QA_DIR='/home/juanpab1/bi-ingresos-privado/excel-unificado-qa';
const QA_STAGE='excel-unificado-stage-20261211-v3';
const QA_FILES=['motor-excel.php','fuentes.php','ejecucion.php','cron-excel-qa.php'];
const QA_HASHES=__QA_HASHES__;
function qaReady():bool{
    if(is_link(QA_DIR)||realpath(QA_DIR)!==QA_DIR)return false;
    foreach(QA_FILES as $f)if(is_link(QA_DIR.'/'.$f)||!is_file(QA_DIR.'/'.$f)||!hash_equals(QA_HASHES[$f],(string)hash_file('sha256',QA_DIR.'/'.$f)))return false;
    return true;
}
function qaInstall():array{
    umask(0077);$parent=dirname(QA_DIR);
    if(realpath($parent)!==$parent||!is_writable($parent))throw new RuntimeException('CARPETA_PRIVADA_NO_ESCRIBIBLE');
    if(qaReady())return ['estado'=>'YA_INSTALADO','build'=>'20261211-qa-3'];
    if(file_exists(QA_DIR)||is_link(QA_DIR))throw new RuntimeException('QA_PREEXISTENTE_DISTINTA_NO_SOBRESCRIBIR');
    $stage=__DIR__.'/'.QA_STAGE;
    if(realpath($stage)!==$stage)throw new RuntimeException('STAGING_NO_VALIDADO');
    $tmp=$parent.'/.excel-unificado-qa-'.bin2hex(random_bytes(12));
    if(!mkdir($tmp,0700))throw new RuntimeException('NO_SE_CREO_TEMPORAL');
    try{
        foreach(QA_FILES as $f){
            $src=$stage.'/'.$f;
            if(is_link($src)||!is_file($src))throw new RuntimeException('FUENTE_STAGING_NO_VALIDADA');
            $data=file_get_contents($src);
            if(!is_string($data)||!hash_equals(QA_HASHES[$f],hash('sha256',$data)))throw new RuntimeException('SHA_NO_COINCIDE');
            token_get_all($data,TOKEN_PARSE);
            if(file_put_contents($tmp.'/'.$f,$data,LOCK_EX)!==strlen($data))throw new RuntimeException('ESCRITURA_INCOMPLETA');
            chmod($tmp.'/'.$f,0600);
            if(!hash_equals(QA_HASHES[$f],(string)hash_file('sha256',$tmp.'/'.$f)))throw new RuntimeException('SHA_PRIVADO_NO_COINCIDE');
        }
        if(file_exists(QA_DIR)||!rename($tmp,QA_DIR))throw new RuntimeException('NO_SE_INSTALO_QA');
        if(!qaReady())throw new RuntimeException('INTEGRIDAD_QA_NO_CONFIRMADA');
        return ['estado'=>'INSTALADO','build'=>'20261211-qa-3','produccionSinCambios'=>true];
    }finally{
        if(is_dir($tmp)){foreach(QA_FILES as $f)if(is_file($tmp.'/'.$f))unlink($tmp.'/'.$f);rmdir($tmp);}
    }
}
function qaSafeCode(Throwable $e):string {
    $m=$e->getMessage();
    return preg_match('/^[A-Z0-9_]{3,80}$/D',$m)?$m:'OPERACION_NO_CERTIFICADA';
}
if(empty($_SESSION['excel_unificado_qa_csrf']))$_SESSION['excel_unificado_qa_csrf']=bin2hex(random_bytes(32));
$csrf=$_SESSION['excel_unificado_qa_csrf'];
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
    header('Content-Type: application/json; charset=utf-8');
    if(!is_string($_POST['csrf']??null)||!hash_equals($csrf,$_POST['csrf'])){http_response_code(403);exit('{"error":"CSRF_INVALIDO"}');}
    session_write_close();
    $action=$_POST['accion']??'';
    try{
        if($action==='instalar'){$out=qaInstall();}
        else{
            if(!qaReady())throw new RuntimeException('INSTALAR_QA_PRIMERO');
            require_once QA_DIR.'/ejecucion.php';
            $config=require QA_DIR.'/fuentes.php';
            $cut=(new DateTimeImmutable('now',new DateTimeZone('America/Monterrey')))->format('Y-m');
            $area=$_POST['area']??'';
            if(!is_string($area)||!isset($config[$area]))throw new RuntimeException('AREA_INVALIDA');
            $cfg=$config[$area];$token=hsToken();
            $out=['build'=>XU_BUILD,'area'=>$area,'soloLecturaExcel'=>true,'produccionSinCambios'=>true];
            if($action==='catalogo'){
                $anchor=$cfg['anchor']??$cfg['id']??null;
                if(is_string($anchor)){
                    try{
                        $meta=hsRemoteJson($cfg['drive'],'/items/'.rawurlencode($anchor).'?%24select=id,name,eTag',$token);
                        $out['archivoAnclaAccesible']=($meta['id']??null)===$anchor&&!empty($meta['eTag']);
                    }catch(Throwable $e){$out['archivoAnclaAccesible']=false;}
                }
                try{$sources=xuDiscover($area,$cfg,$token,$cut);$out['catalogoValidado']=true;$out['periodos']=array_values(array_map(fn($s)=>$s['period'],$sources));}
                catch(Throwable $e){$out['catalogoValidado']=false;$out['codigo']=qaSafeCode($e);}
            }elseif($action==='auditar'||$action==='estado'){
                $period=$_POST['periodo']??'';
                if(!is_string($period)||!preg_match('/^(todo|20\d{2}(-(?:0[1-9]|1[0-2]))?)$/D',$period))throw new RuntimeException('PERIODO_INVALIDO');
                $sources=xuDiscover($area,$cfg,$token,$cut);
                $s=$sources[$area.'-'.$period]??null;
                if(!is_array($s))throw new RuntimeException('ORIGEN_NO_LOCALIZADO');
                $out['periodo']=$period;
                if($action==='auditar'){
                    $lock=fopen(QA_DIR.'/unificado.lock','c');
                    if(!$lock||!flock($lock,LOCK_EX|LOCK_NB))throw new RuntimeException('QA_OCUPADA');
                    try{
                        $out['resultado']=xuProcessSource($s,$token);
                        $state=hsRead('unificado_estado.json',['fuentes'=>[],'catalogos'=>[]]);
                        $state['build']=XU_BUILD;$state['fuentes'][$s['key']]=$out['resultado']+['ultimoIntentoUTC'=>hsNow()];
                        hsWrite('unificado_estado.json',$state);
                    }finally{flock($lock,LOCK_UN);fclose($lock);}
                }
                $out['resumen']=xuQaSummary($s);
            }else throw new RuntimeException('ACCION_INVALIDA');
        }
        echo json_encode($out,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    }catch(Throwable $e){http_response_code(409);echo json_encode(['estado'=>'INCIDENCIA','codigo'=>qaSafeCode($e)]);}
    exit;
}
if(($_SERVER['REQUEST_METHOD']??'GET')!=='GET'){http_response_code(405);exit;}
$ready=qaReady();
?>
<!doctype html><html lang="es"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>QA Excel unificado | JdJP</title>
<style>body{font:16px system-ui;max-width:900px;margin:32px auto;padding:0 20px;color:#203d3a}button,select,input{font:inherit;padding:9px;margin:4px 0}button{background:#145d51;color:white;border:0;border-radius:5px;cursor:pointer}button:disabled{background:#777}fieldset{border:1px solid #cddbd7;padding:16px;margin:16px 0}pre{white-space:pre-wrap;overflow-wrap:anywhere;background:#f0f5f3;padding:14px}</style>
<h1>Motor Excel unificado — QA privada</h1>
<p>Solo lectura de Excel. No cambia el Dashboard productivo, los servicios, los cron ni Power Automate.</p>
<p>Versión 20261211-qa-3. Instalación privada: <strong id="ready"><?= $ready?'Validada':'Pendiente' ?></strong>.</p>
<button id="install" <?= $ready?'disabled':'' ?>>Instalar código QA privado</button>
<fieldset><legend>Comprobar un origen a la vez</legend>
<label>Área <select id="area"><option value="marketing">Marketing</option><option value="ingresos">Ingresos / metas</option><option value="egresos">Egresos</option><option value="ventas">Ventas</option><option value="contratos">Contratos</option></select></label>
<button id="catalog">Verificar permisos y catálogo</button><br>
<label>Periodo <input id="period" value="2026" maxlength="7"></label>
<button id="audit">Auditar Excel original</button>
<button id="state">Consultar caché QA</button>
<p>Ingresos: AAAA-MM. Egresos, Ventas y Marketing: AAAA. Contratos: todo. No se muestran expedientes ni movimientos individuales.</p>
</fieldset>
<pre id="result" role="status"></pre>
<script>
const csrf=<?=json_encode($csrf)?>;
const area=document.getElementById('area'),period=document.getElementById('period'),result=document.getElementById('result'),buttons=[...document.querySelectorAll('button')];let ready=<?= $ready?'true':'false' ?>;
function enable(){buttons.forEach(b=>b.disabled=b.id==='install'?ready:!ready);}
area.onchange=()=>period.value=area.value==='contratos'?'todo':area.value==='ingresos'?'2026-12':'2026';
async function run(accion){
 buttons.forEach(b=>b.disabled=true);result.textContent='Comprobando...';
 try{
   const res=await fetch(location.pathname,{method:'POST',credentials:'same-origin',cache:'no-store',body:new URLSearchParams({csrf,accion,area:area.value,periodo:period.value})});
   const data=await res.json();result.textContent=JSON.stringify(data,null,2);
   if(accion==='instalar'&&res.ok){ready=true;document.getElementById('ready').textContent='Validada';}
 }catch(e){result.textContent='La solicitud no pudo confirmarse. Consultar caché antes de repetir.';}
 finally{enable();}
}
document.getElementById('install').onclick=()=>run('instalar');
document.getElementById('catalog').onclick=()=>run('catalogo');
document.getElementById('audit').onclick=()=>run('auditar');
document.getElementById('state').onclick=()=>run('estado');enable();
</script></html>
