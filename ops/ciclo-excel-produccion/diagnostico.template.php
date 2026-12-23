<?php
declare(strict_types=1);
// One-time release diagnostics. Only fixed runtime files; no code extraction,
// external requests, Excel contents, credentials, or arbitrary paths.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
$proof=$_SERVER['HTTP_X_JJP_RELEASE_PROOF']??'';
if($proof==='')$proof=$_POST['proof']??'';
if(($_SERVER['REQUEST_METHOD']??'')!=='POST'||!is_string($proof)||
    !preg_match('/\A[0-9a-f]{64}\z/D',$proof)||time()>__EXPIRES__||
    !hash_equals('__PROOF_HASH__',hash('sha256',$proof))){
    http_response_code(404);exit('{"ok":false}');
}
ini_set('display_errors','0');umask(0077);
ob_start();
$stage='INICIO';
$sent=false;
$reserve=str_repeat(' ',262144);
function jjpDiagRespond(array $result,string $proof):void {
    if(ob_get_level()>0)ob_clean();
    $payload=json_encode($result,JSON_THROW_ON_ERROR);
    echo json_encode(['payload'=>$payload,'firma'=>hash_hmac('sha256',$payload,$proof)],JSON_THROW_ON_ERROR);
}
register_shutdown_function(static function()use(&$stage,&$sent,&$reserve,$proof):void {
    if($sent)return;
    $reserve='';
    $last=error_get_last();
    $kind=is_array($last)&&str_contains(strtolower((string)($last['message']??'')),'allowed memory size')
        ?'MEMORIA_PHP':'EJECUCION_PHP_NO_CERTIFICADA';
    jjpDiagRespond(['schema'=>'JJP_DIAGNOSTICO_CICLO_EXCEL_V1','tag'=>DIAG_TAG,'ok'=>false,'error'=>$kind,'etapa'=>$stage],$proof);
});
const DIAG_TAG='__TAG__';
const P='/home/juanpab1/bi-ingresos-privado';
const M=P.'/excel-unificado-qa';
function jjpDiagReadState(string $path):array {
    if(is_link($path)||!is_file($path)||!is_readable($path)||filesize($path)>12000000)return [];
    $data=json_decode((string)file_get_contents($path),true);
    return is_array($data)?$data:[];
}
function jjpDiagCacheStamp(string $path):?string {
    if(is_link($path)||!is_file($path)||!is_readable($path))return null;
    $head=file_get_contents($path,false,null,0,32768);
    if(!is_string($head))return null;
    $parts=preg_split('/"data"\s*:/',$head,2);
    if(count($parts)!==2)return null;
    if(!preg_match('/"verificadoUTC"\s*:\s*"([^"]{1,40})"/',$parts[0],$m))return null;
    return jjpDiagStamp($m[1]);
}
function jjpDiagStamp(mixed $s):?string {
    if(!is_string($s)||strlen($s)>40)return null;
    $t=strtotime($s);return $t!==false&&$t>0&&$t<=time()+60?gmdate('c',$t):null;
}
function jjpDiagFlag(mixed $s):string {
    $v=is_string($s)?strtolower($s):'';
    return in_array($v,['validado','sin_cambios','auditado','ocupado','incidencia','pendiente','no_disponible','ultima_validada_con_error','ultima_validada_con_actualizacion_pendiente','ultima_validada_con_incidencia','pendiente_nuevo_ejercicio','error'],true)?$v:'no_identificado';
}
function jjpDiagCategory(mixed $s):?string{
    if(!is_string($s)||$s==='')return null;
    if(preg_match('/\bHTTP\s+([1-5][0-9]{2}|0)\b/i',$s,$match))return 'HTTP_'.$match[1];
    $s=strtolower($s);
    foreach([
        'COPIA_INCOMPLETA_O_LIMITE'=>['copia incompleta o fuera de límite','tamaño de versión incompleto','descarga actual incompleta','descarga de versión incompleta'],
        'EXCEL_NO_INTEGRO'=>['excel íntegro','zip válido','xml inválido','xml incompleto'],
        'METADATA_INVALIDA'=>['etag ausente','metadata inválida','respuesta inesperada'],
        'PHP_FUNCION_NO_DISPONIBLE'=>['call to undefined function','class not found'],
        'PHP_TIPO'=>['must be of type','cannot access offset','unsupported operand'],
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
function jjpDiagMeta(string $path):array{
    if(is_link($path)||!is_file($path))return ['existe'=>false,'modificadoUTC'=>null];
    return ['existe'=>true,'modificadoUTC'=>gmdate('c',(int)filemtime($path))];
}
function jjpDiagTail(string $path,int $limit=65536):string {
    if(is_link($path)||!is_file($path)||!is_readable($path))return '';
    $f=fopen($path,'rb');if(!$f)return '';
    try{if(filesize($path)>$limit)fseek($f,-$limit,SEEK_END);return (string)stream_get_contents($f,$limit);}
    finally{fclose($f);}
}
function jjpDiagMonthStatus(array $d):array{
    return ['estado'=>jjpDiagFlag($d['estado']??null),'cacheDisponible'=>($d['cacheDisponible']??null)===true,
        'auditoriaValida'=>($d['auditoria']['validado']??null)===true,
        'verificadoUTC'=>jjpDiagStamp($d['verificadoUTC']??null),'generadoUTC'=>jjpDiagStamp($d['generadoUTC']??null),
        'ultimoIntentoUTC'=>jjpDiagStamp($d['ultimoIntentoUTC']??null),
        'nuevaVersionPendiente'=>!empty($d['nuevaVersionPendiente']),
        'incidencia'=>jjpDiagCategory($d['error']??null)];
}
$result=['schema'=>'JJP_DIAGNOSTICO_CICLO_EXCEL_V1','tag'=>DIAG_TAG,'ok'=>false];
try{
    if(realpath(P)!==P||realpath(M)!==M)throw new RuntimeException('DIRECTORIOS_NO_VALIDADOS');
    $now=new DateTimeImmutable('now',new DateTimeZone('America/Monterrey'));
    $month=$now->format('Y-m');$year=$now->format('Y');$key='marketing-'.$year;
    $stage='INGRESOS';
    $i=jjpDiagReadState(P.'/historico_estado.json');
    $income=jjpDiagMonthStatus($i['meses'][$month]??[]);
    unset($i);
    $stage='EGRESOS';
    $e=jjpDiagReadState(P.'/egresos_estado.json');
    $expense=jjpDiagMonthStatus($e['meses'][$month]??[])+[
        'archivoVerificadoUTC'=>jjpDiagStamp($e['archivos'][$year]['verificadoUTC']??null),
        'archivoIncidencia'=>jjpDiagCategory($e['archivos'][$year]['error']??$e['error']??null)];
    unset($e);
    $stage='MARKETING';
    $m=jjpDiagReadState(M.'/unificado_estado.json');
    $marketing=['estado'=>jjpDiagFlag($m['fuentes'][$key]['estado']??null),
        'catalogo'=>jjpDiagFlag($m['catalogos']['marketing']['estado']??null),
        'cacheVerificadaUTC'=>jjpDiagCacheStamp(M.'/xu_'.$key.'.json'),
        'ultimoIntentoUTC'=>jjpDiagStamp($m['fuentes'][$key]['ultimoIntentoUTC']??null),
        'finUTC'=>jjpDiagStamp($m['marketingFinUTC']??null),
        'incidencia'=>jjpDiagCategory($m['fuentes'][$key]['codigo']??$m['catalogos']['marketing']['codigo']??null)];
    unset($m);
    $stage='VENTAS_Y_CRON';
    $sales=jjpDiagReadState(P.'/cron_ventas_qa.log');
    $financialLog=jjpDiagTail(P.'/cron_excel.log');
    $syntaxLog=jjpDiagTail(P.'/cron_excel_sintaxis.log',4096);
    $cycles=[];
    foreach(explode("\n",jjpDiagTail(P.'/historico_ciclos.jsonl',131072)) as $line){
        $r=json_decode($line,true);if(!is_array($r))continue;
        $s=$r['meses'][$month]??[];
        $cycles[]=['inicioUTC'=>jjpDiagStamp($r['inicioUTC']??null),'finUTC'=>jjpDiagStamp($r['finUTC']??null),
            'origen'=>in_array($r['origen']??null,['manual','cron'],true)?$r['origen']:null,
            'mesActivo'=>jjpDiagFlag($s['estado']??null),'verificadoUTC'=>jjpDiagStamp($s['verificadoUTC']??null),
            'incidencia'=>jjpDiagCategory($r['errores'][$month]??$r['errores']['general']??null)];
    }
    $events=[];
    foreach(['VALIDADO','INCIDENCIA','OCUPADO','CATALOGO_O_PERMISO_NO_CERTIFICADO','EJECUCION_NO_CERTIFICADA'] as $v)
        if(str_contains($financialLog,'"marketing":"'.$v.'"'))$events[]=$v;
    if(str_contains($financialLog,'Marketing: no se pudo iniciar lectura privada.'))$events[]='CLI_NO_INICIADO';
    if(str_contains($financialLog,'Marketing: consulta no certificada'))$events[]='CLI_NO_CERTIFICADO';
    $receipt=jjpDiagReadState(P.'/ciclo_excel_estado.json');
    $unified=null;
    if(($receipt['schema']??null)==='JJP_CICLO_EXCEL_V1'){
        $sources=[];
        foreach(['ingresos','egresos','marketing','ventas'] as $area){
            $r=$receipt['fuentes'][$area]??[];
            $code=$r['incidencia']??null;
            $sources[$area]=['ok'=>($r['ok']??null)===true,'verificadoUTC'=>jjpDiagStamp($r['verificadoUTC']??null),
                'incidencia'=>is_string($code)&&preg_match('/^[A-Z0-9_]{1,64}$/D',$code)?$code:null];
        }
        $unified=['inicioUTC'=>jjpDiagStamp($receipt['inicioUTC']??null),'finUTC'=>jjpDiagStamp($receipt['finUTC']??null),
            'completo'=>($receipt['completo']??null)===true,'fuentes'=>$sources];
    }
    $result+=['periodo'=>$month,'servidorUTC'=>gmdate('c'),'cicloUnificado'=>$unified,
        'ingresos'=>$income,
        'ultimosCiclosIngresos'=>array_slice($cycles,-4),
        'egresos'=>$expense,
        'marketing'=>$marketing,
        'ventas'=>['cronUTC'=>jjpDiagStamp($sales['fechaUTC']??null),
            'estado2026'=>jjpDiagFlag($sales['resultados']['2026']['estado']??null),
            'estadoAnual'=>jjpDiagFlag($sales['resultados']['anuales']['estado']??null)],
        'cron'=>['financiero'=>jjpDiagMeta(P.'/cron_excel.log'),'ventas'=>jjpDiagMeta(P.'/cron_ventas_qa.log'),
            'sintaxis'=>jjpDiagMeta(P.'/cron_excel_sintaxis.log'),
            'errorSintaxis'=>str_contains($syntaxLog,'Parse error')||str_contains($syntaxLog,'Errors parsing'),
            'errorFatal'=>str_contains($financialLog,'Fatal error'),
            'eventosMarketing'=>$events,
            'runnerMarketingExiste'=>is_file(M.'/marketing-cron.php')&&!is_link(M.'/marketing-cron.php'),
            'procOpenWebDisponible'=>function_exists('proc_open')]];
    $result['ok']=true;
}catch(Throwable $e){$result['error']='DIAGNOSTICO_NO_CERTIFICADO';$result['etapa']=$stage;}
jjpDiagRespond($result,$proof);
$sent=true;
