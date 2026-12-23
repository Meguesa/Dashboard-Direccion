<?php
declare(strict_types=1);
/* Fixed, ephemeral release. Never return private source or financial data. */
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
const INCOME_DIR='/home/juanpab1/bi-ingresos-privado';
function incomeStabilityWrite(string $path,string $bytes):void{
    if(is_link($path))throw new RuntimeException('DESTINO_NO_VALIDADO');
    $tmp=tempnam(INCOME_DIR,'ingresos_estabilidad_');
    if($tmp===false)throw new RuntimeException('TEMPORAL_NO_DISPONIBLE');
    try{
        if(!chmod($tmp,0600)||file_put_contents($tmp,$bytes,LOCK_EX)!==strlen($bytes)||
           !hash_equals(hash('sha256',$bytes),(string)hash_file('sha256',$tmp))||
           !rename($tmp,$path)||!hash_equals(hash('sha256',$bytes),(string)hash_file('sha256',$path)))
            throw new RuntimeException('ESCRITURA_NO_CERTIFICADA');
    }finally{if(is_file($tmp))unlink($tmp);}
}
$result=['schema'=>'JJP_INGRESOS_ESTABILIDAD_V1','tag'=>'__TAG__','ok'=>false];
$locks=[];
try{
    if(realpath(INCOME_DIR)!==INCOME_DIR||!is_writable(INCOME_DIR))throw new RuntimeException('DIRECTORIO_NO_VALIDADO');
    $path=INCOME_DIR.'/ingresos_engine.php';
    if(is_link($path)||!is_file($path)||!is_readable($path)||filesize($path)>2000000)
        throw new RuntimeException('MOTOR_NO_VALIDADO');
    foreach(['historico.lock','egresos.lock'] as $name){
        $lockPath=INCOME_DIR.'/'.$name;
        if(is_link($lockPath))throw new RuntimeException('LOCK_NO_VALIDADO');
        $lock=fopen($lockPath,'c');
        if(!$lock)throw new RuntimeException('LOCK_NO_VALIDADO');
        $locks[]=$lock;
        $until=microtime(true)+12;
        do{$acquired=flock($lock,LOCK_EX|LOCK_NB);if(!$acquired)usleep(250000);}while(!$acquired&&microtime(true)<$until);
        if(!$acquired)throw new RuntimeException('MOTOR_OCUPADO');
    }
    $before=base64_decode('__BEFORE_B64__',true);
    $after=base64_decode('__AFTER_B64__',true);
    if(!is_string($before)||!is_string($after)||$before===$after)throw new RuntimeException('PAQUETE_NO_VALIDADO');
    $actual=file_get_contents($path);
    if(!is_string($actual))throw new RuntimeException('MOTOR_NO_VALIDADO');
    // Exact function anchor from GitHub, not a broad replacement of the
    // historical engine. Preserve every byte outside the verified function.
    if(substr_count($actual,$after)===1&&substr_count($actual,$before)===0){
        $result['estado']='YA_APLICADO';
    }else{
        if(substr_count($actual,$before)!==1||substr_count($actual,$after)!==0)
            throw new RuntimeException('FUNCION_GITHUB_NO_COINCIDE');
        $patched=str_replace($before,$after,$actual,$count);
        if($count!==1||str_replace($after,$before,$patched)!==$actual)
            throw new RuntimeException('PARCHE_NO_CERTIFICADO');
        $backup=INCOME_DIR.'/ingresos_engine.php.pre-estabilidad-__BACKUP_TAG__.bak';
        if(file_exists($backup)||is_link($backup))throw new RuntimeException('RESPALDO_EXISTENTE');
        incomeStabilityWrite($backup,$actual);
        if(!hash_equals(hash('sha256',$actual),(string)hash_file('sha256',$path)))throw new RuntimeException('MOTOR_MODIFICADO');
        incomeStabilityWrite($path,$patched);
        $result['estado']='APLICADO';
        $result['respaldo']=basename($backup);
    }
    $result['ok']=true;
    $result['validacionCopia']='ETAG_ANTES_Y_DESPUES_DESCARGA';
    $result['validacion']='PENDIENTE_SIGUIENTE_CRON';
}catch(Throwable $e){
    $safe=['DESTINO_NO_VALIDADO','TEMPORAL_NO_DISPONIBLE','ESCRITURA_NO_CERTIFICADA','DIRECTORIO_NO_VALIDADO','MOTOR_NO_VALIDADO','LOCK_NO_VALIDADO','MOTOR_OCUPADO','PAQUETE_NO_VALIDADO','FUNCION_GITHUB_NO_COINCIDE','PARCHE_NO_CERTIFICADO','RESPALDO_EXISTENTE','MOTOR_MODIFICADO'];
    $result['error']=in_array($e->getMessage(),$safe,true)?$e->getMessage():'PARCHE_NO_CERTIFICADO';
}finally{
    foreach(array_reverse($locks) as $lock){flock($lock,LOCK_UN);fclose($lock);}
}
ob_end_clean();
$payload=json_encode($result,JSON_THROW_ON_ERROR);
echo json_encode(['payload'=>$payload,'firma'=>hash_hmac('sha256',$payload,$proof)],JSON_THROW_ON_ERROR);
