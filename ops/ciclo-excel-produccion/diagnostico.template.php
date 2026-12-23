<?php
declare(strict_types=1);
// One-time release diagnostics. Only fixed runtime files; no code extraction,
// external requests, Excel contents, credentials, or arbitrary paths.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
$proof=$_SERVER['HTTP_X_JJP_RELEASE_PROOF']??'';
if(($_SERVER['REQUEST_METHOD']??'')!=='POST'||!is_string($proof)||
    !preg_match('/\A[0-9a-f]{64}\z/D',$proof)||time()>__EXPIRES__||
    !hash_equals('__PROOF_HASH__',hash('sha256',$proof))){
    http_response_code(404);exit('{"ok":false}');
}
ini_set('display_errors','0');umask(0077);
const P='/home/juanpab1/bi-ingresos-privado';
const M=P.'/excel-unificado-qa';
function readState(string $path):array {
    if(is_link($path)||!is_file($path)||!is_readable($path)||filesize($path)>64000000)return [];
    $data=json_decode((string)file_get_contents($path),true);
    return is_array($data)?$data:[];
}
function stamp(mixed $s):?string {
    if(!is_string($s)||strlen($s)>40)return null;
    $t=strtotime($s);return $t!==false&&$t>0&&$t<=time()+60?gmdate('c',$t):null;
}
function flag(mixed $s):string {
    $v=is_string($s)?strtolower($s):'';
    return in_array($v,['validado','sin_cambios','auditado','ocupado','incidencia','pendiente','no_disponible','ultima_validada_con_error','ultima_validada_con_actualizacion_pendiente','ultima_validada_con_incidencia','pendiente_nuevo_ejercicio','error'],true)?$v:'no_identificado';
}
function category(mixed $s):?string{
    if(!is_string($s)||$s==='')return null;
    $s=strtolower($s);
    foreach([
        'VERSION_ACTUAL_NO_DISPONIBLE'=>['version_actual_no_disponible','versión actual','lectura actual','version guardada','versión guardada'],
        'CAMBIO_DURANTE_LECTURA'=>['durante la lectura','modificado durante','cambio de versión'],
        'AUTORIZACION'=>['403','401','accessdenied','forbidden','permiso','unauthorized'],
        'LIMITE_O_RED'=>['429','timeout','timed out','throttl','curl','503','504'],
        'AUDITORIA'=>['auditor','concili','diferencia','encabezado','columna','fila'],
        'ARCHIVO_O_CATALOGO'=>['404','catálogo','catalogo','no localizado','identidad','no existe'],
        'BLOQUEO'=>['ocupado','lock','bloqueo'],
    ] as $code=>$patterns)foreach($patterns as $pattern)if(str_contains($s,$pattern))return $code;
    return 'INCIDENCIA_NO_CLASIFICADA';
}
function meta(string $path):array{
    if(is_link($path)||!is_file($path))return ['existe'=>false,'modificadoUTC'=>null];
    return ['existe'=>true,'modificadoUTC'=>gmdate('c',(int)filemtime($path))];
}
function tail(string $path,int $limit=65536):string {
    if(is_link($path)||!is_file($path)||!is_readable($path))return '';
    $f=fopen($path,'rb');if(!$f)return '';
    try{if(filesize($path)>$limit)fseek($f,-$limit,SEEK_END);return (string)stream_get_contents($f,$limit);}
    finally{fclose($f);}
}
function monthStatus(array $d):array{
    return ['estado'=>flag($d['estado']??null),'cacheDisponible'=>($d['cacheDisponible']??null)===true,
        'auditoriaValida'=>($d['auditoria']['validado']??null)===true,
        'verificadoUTC'=>stamp($d['verificadoUTC']??null),'generadoUTC'=>stamp($d['generadoUTC']??null),
        'ultimoIntentoUTC'=>stamp($d['ultimoIntentoUTC']??null),
        'nuevaVersionPendiente'=>!empty($d['nuevaVersionPendiente']),
        'incidencia'=>category($d['error']??null)];
}
$result=['schema'=>'JJP_DIAGNOSTICO_CICLO_EXCEL_V1','tag'=>'__TAG__','ok'=>false];
try{
    if(realpath(P)!==P||realpath(M)!==M)throw new RuntimeException('DIRECTORIOS_NO_VALIDADOS');
    $now=new DateTimeImmutable('now',new DateTimeZone('America/Monterrey'));
    $month=$now->format('Y-m');$year=$now->format('Y');$key='marketing-'.$year;
    $i=readState(P.'/historico_estado.json');
    $e=readState(P.'/egresos_estado.json');
    $m=readState(M.'/unificado_estado.json');
    $mc=readState(M.'/xu_'.$key.'.json');
    $sales=readState(P.'/cron_ventas_qa.log');
    $financialLog=tail(P.'/cron_excel.log');
    $syntaxLog=tail(P.'/cron_excel_sintaxis.log',4096);
    $cycles=[];
    foreach(explode("\n",tail(P.'/historico_ciclos.jsonl',131072)) as $line){
        $r=json_decode($line,true);if(!is_array($r))continue;
        $s=$r['meses'][$month]??[];
        $cycles[]=['inicioUTC'=>stamp($r['inicioUTC']??null),'finUTC'=>stamp($r['finUTC']??null),
            'origen'=>in_array($r['origen']??null,['manual','cron'],true)?$r['origen']:null,
            'mesActivo'=>flag($s['estado']??null),'verificadoUTC'=>stamp($s['verificadoUTC']??null),
            'incidencia'=>category($r['errores'][$month]??$r['errores']['general']??null)];
    }
    $events=[];
    foreach(['VALIDADO','INCIDENCIA','OCUPADO','CATALOGO_O_PERMISO_NO_CERTIFICADO','EJECUCION_NO_CERTIFICADA'] as $v)
        if(str_contains($financialLog,'"marketing":"'.$v.'"'))$events[]=$v;
    if(str_contains($financialLog,'Marketing: no se pudo iniciar lectura privada.'))$events[]='CLI_NO_INICIADO';
    if(str_contains($financialLog,'Marketing: consulta no certificada'))$events[]='CLI_NO_CERTIFICADO';
    $result+=['periodo'=>$month,'servidorUTC'=>gmdate('c'),
        'ingresos'=>monthStatus($i['meses'][$month]??[]),
        'ultimosCiclosIngresos'=>array_slice($cycles,-4),
        'egresos'=>monthStatus($e['meses'][$month]??[])+[
            'archivoVerificadoUTC'=>stamp($e['archivos'][$year]['verificadoUTC']??null),
            'archivoIncidencia'=>category($e['archivos'][$year]['error']??$e['error']??null)],
        'marketing'=>['estado'=>flag($m['fuentes'][$key]['estado']??null),
            'catalogo'=>flag($m['catalogos']['marketing']['estado']??null),
            'cacheVerificadaUTC'=>stamp($mc['verificadoUTC']??null),
            'ultimoIntentoUTC'=>stamp($m['fuentes'][$key]['ultimoIntentoUTC']??null),
            'finUTC'=>stamp($m['marketingFinUTC']??null),
            'incidencia'=>category($m['fuentes'][$key]['codigo']??$m['catalogos']['marketing']['codigo']??null)],
        'ventas'=>['cronUTC'=>stamp($sales['fechaUTC']??null),
            'estado2026'=>flag($sales['resultados']['2026']['estado']??null),
            'estadoAnual'=>flag($sales['resultados']['anuales']['estado']??null)],
        'cron'=>['financiero'=>meta(P.'/cron_excel.log'),'ventas'=>meta(P.'/cron_ventas_qa.log'),
            'sintaxis'=>meta(P.'/cron_excel_sintaxis.log'),
            'errorSintaxis'=>str_contains($syntaxLog,'Parse error')||str_contains($syntaxLog,'Errors parsing'),
            'errorFatal'=>str_contains($financialLog,'Fatal error'),
            'eventosMarketing'=>$events,
            'runnerMarketingExiste'=>is_file(M.'/marketing-cron.php')&&!is_link(M.'/marketing-cron.php'),
            'procOpenWebDisponible'=>function_exists('proc_open')]];
    $result['ok']=true;
}catch(Throwable $e){$result['error']='DIAGNOSTICO_NO_CERTIFICADO';}
$payload=json_encode($result,JSON_THROW_ON_ERROR);
echo json_encode(['payload'=>$payload,'firma'=>hash_hmac('sha256',$payload,$proof)],JSON_THROW_ON_ERROR);
