<?php
declare(strict_types=1);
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
ini_set('display_errors','0');umask(0077);ob_start();
const CYCLE_DIR='/home/juanpab1/bi-ingresos-privado';
function cycleInstallFile(string $name,string $bytes):void{
    $p=CYCLE_DIR.'/'.$name;$hash=hash('sha256',$bytes);
    if(is_link($p))throw new RuntimeException('DESTINO_NO_VALIDADO');
    if(is_file($p)){
        if(!hash_equals($hash,(string)hash_file('sha256',$p)))throw new RuntimeException('VERSION_EXISTENTE_DISTINTA');
        return;
    }
    $tmp=tempnam(CYCLE_DIR,'ciclo_instalar_');if($tmp===false)throw new RuntimeException('TEMPORAL_NO_DISPONIBLE');
    try{
        if(!chmod($tmp,0600)||file_put_contents($tmp,$bytes,LOCK_EX)!==strlen($bytes)||
            !hash_equals($hash,(string)hash_file('sha256',$tmp))||!rename($tmp,$p)||
            !hash_equals($hash,(string)hash_file('sha256',$p)))throw new RuntimeException('ESCRITURA_NO_CERTIFICADA');
    }finally{if(is_file($tmp))unlink($tmp);}
}
$result=['schema'=>'JJP_CICLO_EXCEL_INSTALL_V1','tag'=>'__TAG__','ok'=>false];
try{
    if(realpath(CYCLE_DIR)!==CYCLE_DIR||!is_writable(CYCLE_DIR))throw new RuntimeException('DIRECTORIO_NO_VALIDADO');
    // This is the path already documented in GitHub and used by the current
    // Sales cron. Only verify existence; never open or modify its PHP source.
    $sales=realpath(__DIR__.'/ventas-qa-private/ejercicios-anuales/cron-ventas-anuales.php');
    if(!is_string($sales)||!preg_match('~^/home/juanpab1/[a-zA-Z0-9._/-]+/dashboard/ventas-qa-private/ejercicios-anuales/cron-ventas-anuales\.php$~D',$sales)||!is_readable($sales))throw new RuntimeException('MOTOR_VENTAS_NO_LOCALIZADO');
    foreach(['ingresos_engine.php','egresos_engine.php','excel-unificado-qa/marketing-cron.php','dashboard_excel_cron.php'] as $file){
        $p=CYCLE_DIR.'/'.$file;if(is_link($p)||!is_file($p)||!is_readable($p))throw new RuntimeException('MOTOR_PRIVADO_NO_LOCALIZADO');
    }
    $lock=fopen(CYCLE_DIR.'/ciclo_instalar.lock','c');
    if(!$lock||!flock($lock,LOCK_EX|LOCK_NB))throw new RuntimeException('INSTALACION_OCUPADA');
    try{
        $files=json_decode(base64_decode('__PACKAGE_B64__',true),true,512,JSON_THROW_ON_ERROR);
        $expected=['dashboard_excel_cycle_worker_v1.php','dashboard_excel_cycle_report_v1.php','dashboard_excel_cycle_v1.sh'];
        if(array_keys($files)!==$expected)throw new RuntimeException('PAQUETE_NO_VALIDADO');
        $shell=base64_decode($files['dashboard_excel_cycle_v1.sh'],true);
        if(!is_string($shell)||substr_count($shell,'__SALES_RUNNER__')!==1)throw new RuntimeException('PAQUETE_NO_VALIDADO');
        $files['dashboard_excel_cycle_v1.sh']=base64_encode(str_replace('__SALES_RUNNER__',$sales,$shell));
        // Validate all destinations before adding any. No existing version is replaced.
        foreach($files as $n=>$b){
            $bytes=base64_decode($b,true);if(!is_string($bytes)||$bytes==='')throw new RuntimeException('PAQUETE_NO_VALIDADO');
            $p=CYCLE_DIR.'/'.$n;
            if(is_link($p)||(file_exists($p)&&(!is_file($p)||!hash_equals(hash('sha256',$bytes),(string)hash_file('sha256',$p)))))throw new RuntimeException('VERSION_EXISTENTE_DISTINTA');
        }
        foreach($files as $n=>$b)cycleInstallFile($n,base64_decode($b,true));
        $result['ok']=true;
        $result['archivos']=array_keys($files);
        $result['programacion']='PENDIENTE_ACTIVACION_USUARIO';
        // Check known input error signatures, not raw runtime log messages.
        $statePath=CYCLE_DIR.'/historico_estado.json';
        $active=(new DateTimeImmutable('now',new DateTimeZone('America/Monterrey')))->format('Y-m');
        $state=is_file($statePath)&&!is_link($statePath)&&filesize($statePath)<12000000?json_decode((string)file_get_contents($statePath),true):[];
        $err=$state['meses'][$active]['error']??null;
        $code=null;
        if(is_string($err)&&$err!==''){
            $code='INCIDENCIA_NO_CLASIFICADA';
            if(preg_match('/\bHTTP\s+([1-5][0-9]{2}|0)\b/i',$err,$match))$code='HTTP_'.$match[1];
            else foreach([
                'COPIA_INCOMPLETA_O_LIMITE'=>['copia incompleta o fuera de límite','tamaño de versión incompleto','descarga actual incompleta','descarga de versión incompleta'],
                'EXCEL_NO_INTEGRO'=>['excel íntegro','zip válido','xml inválido','xml incompleto'],
                'VERSION_NO_DISPONIBLE'=>['versión actual','lectura actual','url guardada no disponible'],
                'METADATA_INVALIDA'=>['etag ausente','metadata inválida','respuesta inesperada'],
                'PHP_FUNCION_NO_DISPONIBLE'=>['call to undefined function','class not found','not found'],
                'PHP_TIPO'=>['must be of type','cannot access offset','unsupported operand'],
                'CATALOGO'=>['catálogo','no se localizaron originales','mes fuera del catálogo'],
            ] as $c=>$terms)foreach($terms as $term)if(str_contains(strtolower($err),$term)){$code=$c;break 2;}
        }
        $result['ingresosIncidencia']=$code;
    }finally{flock($lock,LOCK_UN);fclose($lock);}
}catch(Throwable $e){
    $safe=['DIRECTORIO_NO_VALIDADO','MOTOR_VENTAS_NO_LOCALIZADO','MOTOR_PRIVADO_NO_LOCALIZADO','INSTALACION_OCUPADA','PAQUETE_NO_VALIDADO','VERSION_EXISTENTE_DISTINTA','DESTINO_NO_VALIDADO','TEMPORAL_NO_DISPONIBLE','ESCRITURA_NO_CERTIFICADA'];
    $result['error']=in_array($e->getMessage(),$safe,true)?$e->getMessage():'INSTALACION_NO_CERTIFICADA';
}
ob_end_clean();
$payload=json_encode($result,JSON_THROW_ON_ERROR);
echo json_encode(['payload'=>$payload,'firma'=>hash_hmac('sha256',$payload,$proof)],JSON_THROW_ON_ERROR);
