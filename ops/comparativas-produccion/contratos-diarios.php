<?php
declare(strict_types=1);
/* Read only the existing validated contract cache; return calendar aggregates,
 * not contract IDs, customer names, references, personal data or workbook rows. */
const DC_DIR='/home/juanpab1/bi-ingresos-privado/excel-unificado-qa';
const DC_SCHEMA='20261211-qa-3-contratos';
function dcDate($v):bool{
    if(!is_string($v)||!preg_match('/^20\d{2}-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/D',$v))return false;
    return checkdate((int)substr($v,5,2),(int)substr($v,8,2),(int)substr($v,0,4));
}
function dcRead(string $name):array{
    if(!in_array($name,['unificado_estado.json','xu_contratos-todo.json'],true))throw new RuntimeException('ARCHIVO_INVALIDO');
    $p=DC_DIR.'/'.$name;
    if(realpath(DC_DIR)!==DC_DIR||is_link(DC_DIR)||is_link($p)||!is_file($p)||filesize($p)>64000000)throw new RuntimeException('CACHE_AUSENTE');
    $d=json_decode((string)file_get_contents($p),true,512,JSON_THROW_ON_ERROR);
    if(!is_array($d))throw new RuntimeException('CACHE_INVALIDA');
    return $d;
}
function dcAmount($v):?int{
    if($v===null)return null;
    if((!is_int($v)&&!is_float($v))||!is_finite((float)$v)||abs((float)$v)>9000000000000)throw new RuntimeException('IMPORTE_INVALIDO');
    return (int)round($v*100);
}
function dcAggregate(array $cache,array $state):array{
    $stamp=$cache['verificadoUTC']??null;$time=is_string($stamp)?strtotime($stamp):false;
    if(($cache['schema']??null)!==DC_SCHEMA||empty($cache['id'])||empty($cache['etag'])||
       !is_string($cache['sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$cache['sha256'])||$time===false||$time>time()+300||
       !in_array('contratos-todo',$state['catalogos']['contratos']['fuentes']??[],true))throw new RuntimeException('CACHE_NO_CERTIFICADA');
    $data=$cache['data']??[];$audit=$data['auditoria']??[];$raw=$audit['porMes']??null;
    if(($audit['origen']??null)!=='HOJAS_ORIGINALES_CONTRATOS'||!is_array($raw)||!is_array($data['registros']??null)||
       array_values($audit['origenes']??[])!==['LOTES','CHURUBUSCO','AGUA FRIA'])throw new RuntimeException('AUDITORIA_NO_DISPONIBLE');
    $days=[];$months=[];$seen=[];$undated=0;$expected=[];
    $empty=['contratos'=>0,'nominalCentavos'=>0,'sinImporte'=>0];
    foreach($raw as $m=>$r){
        if(!is_string($m)||!dcDate($m.'-01')||!is_array($r))continue;
        $n=$r['contratosUnicosNoRepetidos']??0;$amount=$r['importeNominalSinRepetidosCentavos']??0;
        if(!is_int($n)||$n<0||!is_int($amount)||!is_int($r['candidatos']??null)||$n>$r['candidatos'])throw new RuntimeException('CONTROL_MENSUAL_INVALIDO');
        $months[$m]=$empty;$expected[$m]=[$n,$amount];
    }
    if(!$months)throw new RuntimeException('SIN_MESES');
    foreach($data['registros'] as $r){
        if(!is_array($r))throw new RuntimeException('REGISTRO_INVALIDO');
        $id=$r['id']??null;
        if(!is_string($id)||$id===''||isset($seen[$id])||($r['repeticionesOrigen']??null)!==1||
          ($r['aportaTotalComercial']??null)!==false||!in_array($r['hojaOrigen']??null,['LOTES','CHURUBUSCO','AGUA FRIA'],true))
            throw new RuntimeException('CLAVE_CONTRACTUAL_INVALIDA');
        $seen[$id]=true;
        $d=$r['fechaContrato']??null;$m=$r['mes']??null;
        if($d===null&&$m===null){$undated++;continue;}
        if(!dcDate($d)||substr($d,0,7)!==$m||!isset($months[$m]))throw new RuntimeException('FECHA_CONTRACTUAL_INVALIDA');
        $c=dcAmount($r['importeContrato']??null);
        if(!isset($days[$d]))$days[$d]=$empty;
        foreach([&$days[$d],&$months[$m]] as &$bucket){
            $bucket['contratos']++;
            if($c===null)$bucket['sinImporte']++;
            else{
                $next=$bucket['nominalCentavos']+$c;
                if(!is_int($next)||abs($next)>9007199254740991)throw new RuntimeException('TOTAL_INVALIDO');
                $bucket['nominalCentavos']=$next;
            }
        }
        unset($bucket);
    }
    foreach($months as $m=>$r){
        if($r['contratos']!==$expected[$m][0]||$r['nominalCentavos']!==$expected[$m][1])throw new RuntimeException('CONTROL_MENSUAL_NO_COINCIDE');
    }
    if(!is_int($audit['clavesUnicasNoRepetidas']??null)||count($seen)!==$audit['clavesUnicasNoRepetidas'])throw new RuntimeException('CONTROL_GLOBAL_NO_COINCIDE');
    ksort($months);ksort($days);
    $st=$state['fuentes']['contratos-todo']['estado']??'PENDIENTE';
    return ['ok'=>true,'fuente'=>'CONTRATOS_ORIGINALES_AGREGADOS','soloLectura'=>true,'meses'=>$months,'dias'=>$days,
      'verificadoUTC'=>$stamp,'antigua'=>!in_array($st,['VALIDADO','SIN_CAMBIOS'],true)||time()-$time>1200,
      'sinFechaIdentificada'=>$undated,'repetidosExcluidos'=>(int)($audit['filasRepetidasIgnoradas']??0),
      'vigenciaCertificada'=>false,'aportaTotalComercial'=>false];
}
if(PHP_SAPI==='cli'){
    if(($argv[1]??'')!=='--test')exit(1);
    $r=fn($id,$d,$amount)=>['id'=>$id,'fechaContrato'=>$d,'mes'=>$d===null?null:substr($d,0,7),'importeContrato'=>$amount,'repeticionesOrigen'=>1,'aportaTotalComercial'=>false,'hojaOrigen'=>'LOTES','cliente'=>'NO_ENVIAR'];
    $c=['schema'=>DC_SCHEMA,'id'=>'fixture','etag'=>'fixture','sha256'=>str_repeat('a',64),'verificadoUTC'=>gmdate('c'),'data'=>['auditoria'=>['origen'=>'HOJAS_ORIGINALES_CONTRATOS','origenes'=>['LOTES','CHURUBUSCO','AGUA FRIA'],'clavesUnicasNoRepetidas'=>4,'porMes'=>['2025-12'=>['candidatos'=>1,'contratosUnicosNoRepetidos'=>1,'importeNominalSinRepetidosCentavos'=>10000],'2026-12'=>['candidatos'=>2,'contratosUnicosNoRepetidos'=>2,'importeNominalSinRepetidosCentavos'=>20000]]],'registros'=>[$r('1','2025-12-05',100),$r('2','2026-12-05',200),$r('3','2026-12-06',null),$r('4',null,300)]]];
    $s=['catalogos'=>['contratos'=>['fuentes'=>['contratos-todo']]],'fuentes'=>['contratos-todo'=>['estado'=>'VALIDADO']]];
    $d=dcAggregate($c,$s);
    if($d['dias']['2026-12-05']['nominalCentavos']!==20000||$d['meses']['2026-12']['contratos']!==2||$d['dias']['2026-12-06']['sinImporte']!==1||$d['sinFechaIdentificada']!==1||str_contains(json_encode($d),'NO_ENVIAR'))exit(2);
    $c['data']['auditoria']['porMes']['2026-12']['contratosUnicosNoRepetidos']=1;
    try{dcAggregate($c,$s);exit(3);}catch(RuntimeException $e){if($e->getMessage()!=='CONTROL_MENSUAL_NO_COINCIDE')throw $e;}
    echo "OK: agregados por fecha y mes, importes ausentes, conciliacion de controles y privacidad.\n";exit;
}
require_once dirname(__DIR__).'/includes/bootstrap.php';
require_once dirname(__DIR__).'/includes/portal-access.php';
portal_require_authentication();
$ctx=portal_authorization_context();
$groups=$ctx['dashboard_memberships']??[];
$admin=strtolower(trim((string)(portal_user()['email']??'')))==='gabriel.guerra@juanpablo.com.mx';
if(!portal_user_can_tool('dashboard',$ctx)||empty($ctx['resolved'])||!($admin||(is_array($groups)&&in_array('BI_COMERCIAL_LECTURA',$groups,true)))){http_response_code(403);exit('Acceso restringido.');}
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');header('X-Robots-Tag: noindex, nofollow');
if(($_SERVER['REQUEST_METHOD']??'')!=='GET'){http_response_code(405);exit('{"error":"SOLO_LECTURA"}');}
session_write_close();
try{
    $d=dcAggregate(dcRead('xu_contratos-todo.json'),dcRead('unificado_estado.json'));
    echo json_encode($d,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
}catch(Throwable $e){http_response_code(409);echo json_encode(['ok'=>false,'error'=>'CONTRATOS_NO_DISPONIBLES']);}
