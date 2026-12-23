<?php
declare(strict_types=1);
/* Read-only, one aggregate for the selected period; no breakdown fields. */
const MKT_KPI_DIR='/home/juanpab1/bi-ingresos-privado/excel-unificado-qa';
const MKT_KPI_SCHEMA='20261211-qa-3-marketing';
function mktKpiMonth(mixed $m): bool {
    return is_string($m) && preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/D',$m)===1;
}
function mktKpiPeriod(mixed $start,mixed $end): array {
    if(!mktKpiMonth($start)||!mktKpiMonth($end)||substr($start,0,4)!==substr($end,0,4)||$start>$end)
        throw new InvalidArgumentException('PERIODO_INVALIDO');
    $months=[];
    for($i=(int)substr($start,5);$i<=(int)substr($end,5);$i++) $months[]=sprintf('%s-%02d',substr($start,0,4),$i);
    return $months;
}
function mktKpiRead(string $name): array {
    if(!preg_match('/^(unificado_estado|xu_marketing-20\d{2})\.json$/D',$name)) throw new RuntimeException('ARCHIVO_INVALIDO');
    $p=MKT_KPI_DIR.'/'.$name;
    if(realpath(MKT_KPI_DIR)!==MKT_KPI_DIR||is_link($p)||!is_file($p)||filesize($p)>64000000) return [];
    $data=json_decode((string)file_get_contents($p),true,512,JSON_THROW_ON_ERROR);
    return is_array($data)?$data:[];
}
function mktKpiAggregate(array $state,array $cache,array $months,int $now): array {
    $year=substr($months[0],0,4); $key='marketing-'.$year;
    $missing=['ok'=>true,'ventaTotalDigital'=>null,'verificadoUTC'=>null,'antigua'=>true,'estado'=>'SIN_COBERTURA'];
    if(!in_array($key,$state['catalogos']['marketing']['fuentes']??[],true)
        ||($cache['schema']??null)!==MKT_KPI_SCHEMA||empty($cache['id'])||empty($cache['etag'])
        ||!is_string($cache['sha256']??null)||!preg_match('/^[0-9a-f]{64}$/D',$cache['sha256'])
        ||!is_string($cache['verificadoUTC']??null)||!is_array($cache['data']['marketing']??null)) return $missing;
    $verified=strtotime($cache['verificadoUTC']);
    if($verified===false||$verified>$now+60) return $missing;
    $by=[];
    foreach($cache['data']['marketing'] as $row) {
        if(!is_array($row)||!mktKpiMonth($row['mes']??null)||substr($row['mes'],0,4)!==$year
           ||(string)($row['anio']??'')!==$year||array_key_exists($row['mes'],$by)
           ||!array_key_exists('ventaTotalDigital',$row)) return $missing;
        $v=$row['ventaTotalDigital'];
        if($v!==null&&((!is_int($v)&&!is_float($v))||!is_finite((float)$v)||abs($v)>=1e12)) return $missing;
        $by[$row['mes']]=$v;
    }
    $cents=0; $complete=true;
    foreach($months as $m) {
        if(!isset($by[$m])) { $complete=false; break; }
        $cents+=(int)round($by[$m]*100,0,PHP_ROUND_HALF_UP);
    }
    $stale=($state['catalogos']['marketing']['estado']??null)!=='VALIDADO'
       ||!in_array($state['fuentes'][$key]['estado']??null,['VALIDADO','SIN_CAMBIOS'],true)||$now-$verified>1200;
    return ['ok'=>true,'ventaTotalDigital'=>$complete?$cents/100:null,
        'verificadoUTC'=>gmdate('c',$verified),'antigua'=>$stale,
        'estado'=>$complete?($stale?'ULTIMA_VALIDADA':'VALIDADO'):'SIN_COBERTURA'];
}
if(PHP_SAPI==='cli') return; // pure functions are exercised by the workflow
ini_set('display_errors','0');
require_once dirname(__DIR__).'/includes/bootstrap.php';
require_once dirname(__DIR__).'/includes/portal-access.php';
require_once __DIR__.'/dashboard-perfiles-authorization-50101617434-1.php';
portal_require_authentication();
if(!portal_user_can_tool('dashboard')) {http_response_code(403);exit;}
jjp_dashboard_require_profile();
session_write_close();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
if(($_SERVER['REQUEST_METHOD']??'')!=='GET'){http_response_code(405);exit('{"ok":false}');}
try {
    $months=mktKpiPeriod($_GET['inicio']??null,$_GET['fin']??null);
    $year=substr($months[0],0,4);
    echo json_encode(mktKpiAggregate(mktKpiRead('unificado_estado.json'),mktKpiRead('xu_marketing-'.$year.'.json'),$months,time()),JSON_THROW_ON_ERROR);
} catch (InvalidArgumentException $e) {http_response_code(400);echo '{"ok":false}';}
catch (Throwable $e) {http_response_code(503);echo '{"ok":false}';}
