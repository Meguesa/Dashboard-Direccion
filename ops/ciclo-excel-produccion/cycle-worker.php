<?php
declare(strict_types=1);
/* One source in each PHP CLI process, preventing namespace and HS_DIR collisions. */
if(PHP_SAPI!=='cli'||realpath(__DIR__)!=='/home/juanpab1/bi-ingresos-privado')exit(1);
umask(0077);
$mode=$argv[1]??'';
if(!in_array($mode,['ingresos','egresos'],true))exit(2);
function cycleErrorCode(mixed $error):?string{
    if(!is_string($error)||$error==='')return null;
    if(preg_match('/\bHTTP\s+([1-5][0-9]{2}|0)\b/i',$error,$m))return 'HTTP_'.$m[1];
    $s=strtolower($error);
    foreach([
      'COPIA_INCOMPLETA_O_LIMITE'=>['copia incompleta o fuera de límite','tamaño de versión incompleto','descarga actual incompleta','descarga de versión incompleta'],
      'EXCEL_NO_INTEGRO'=>['excel íntegro','zip válido','xml inválido','xml incompleto'],
      'VERSION_NO_DISPONIBLE'=>['versión actual','lectura actual','versión guardada','url guardada no disponible'],
      'METADATA_INVALIDA'=>['etag ausente','metadata inválida','respuesta inesperada'],
      'CAMBIO_DURANTE_LECTURA'=>['durante la lectura','modificado durante'],
      'CATALOGO'=>['catálogo','no se localizaron originales','mes fuera del catálogo'],
      'AUDITORIA'=>['auditor','concili','importe no numérico','encabezado'],
      'PERMISO'=>['permiso','accessdenied','unauthorized','forbidden'],
      'PHP_FUNCION_NO_DISPONIBLE'=>['call to undefined function','class not found','not found'],
      'PHP_MEMORIA'=>['allowed memory size'],
      'PHP_TIPO'=>['must be of type','cannot access offset','unsupported operand'],
      'RED'=>['timeout','timed out','no respondió','curl'],
    ] as $code=>$terms)foreach($terms as $term)if(str_contains($s,$term))return $code;
    return 'INCIDENCIA_NO_CLASIFICADA';
}
$start=time();
$month=(new DateTimeImmutable('now',new DateTimeZone('America/Monterrey')))->format('Y-m');
try{
    require_once __DIR__.'/ingresos_engine.php';
    if($mode==='ingresos'){
        $run=hsRun();
        $raw=$run['errores'][$month]??$run['errores']['general']??null;
        $code=cycleErrorCode($raw);
        // Retry at most once for a short, transient failure. Never force a
        // stale or unaudited snapshot to become valid and respect throttling.
        $retried=false;
        $transient=['HTTP_423','HTTP_500','HTTP_502','HTTP_503','HTTP_504','HTTP_0','RED','COPIA_INCOMPLETA_O_LIMITE','CAMBIO_DURANTE_LECTURA'];
        if(time()-$start<60&&in_array($code,$transient,true)){
            sleep(3);
            $retried=true;
            $run=hsRun(false,false,[$month]);
            $code=cycleErrorCode($run['errores'][$month]??$run['errores']['general']??null);
        }
        $data=hsRead('historico_estado.json')['meses'][$month]??[];
        $verified=strtotime((string)($data['verificadoUTC']??''));
        // hsProcess may retain an old error on the unchanged-eTag path.
        // If it actually observed a fresh eTag but kept an old error, perform
        // one real audit; never clear an error merely from a timestamp.
        if(!$retried&&time()-$start<60&&$verified!==false&&$verified>=$start&&
           !empty($data['error'])&&empty($data['nuevaVersionPendiente'])&&
           strtotime((string)($data['ultimoIntentoUTC']??'1970-01-01'))<$start){
            $run=hsRun(false,false,[$month],true);
            $code=cycleErrorCode($run['errores'][$month]??$run['errores']['general']??null);
            $data=hsRead('historico_estado.json')['meses'][$month]??[];
        }
    }else{
        require_once __DIR__.'/egresos_engine.php';
        $run=egRun();
        $state=hsRead('egresos_estado.json');
        $data=$state['meses'][$month]??[];
        $code=cycleErrorCode($run['errores'][substr($month,0,4)]??$run['errores']['general']??null);
    }
    $verified=strtotime((string)($data['verificadoUTC']??''));
    $ok=($data['estado']??null)==='validado'&&($data['cacheDisponible']??null)===true&&
        ($data['auditoria']['validado']??null)===true&&empty($data['error'])&&empty($data['nuevaVersionPendiente'])&&
        $verified!==false&&$verified>=$start&&$verified<=time()+60;
    echo json_encode(['area'=>$mode,'ok'=>$ok,'verificadoUTC'=>$verified===false?null:gmdate('c',$verified),
        'incidencia'=>$ok?null:($code??cycleErrorCode($data['error']??null)??'CORTE_NO_VALIDADO')],JSON_THROW_ON_ERROR).PHP_EOL;
    exit($ok?0:1);
}catch(Throwable $e){
    echo json_encode(['area'=>$mode,'ok'=>false,'incidencia'=>cycleErrorCode($e->getMessage())??'EJECUCION_NO_CERTIFICADA'],JSON_THROW_ON_ERROR).PHP_EOL;
    exit(1);
}
