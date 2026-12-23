<?php
declare(strict_types=1);
/* Ephemeral, scoped release installer. No request-controlled files or code. */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
$proof=$_SERVER['HTTP_X_JJP_RELEASE_PROOF']??'';
if ($proof==='') $proof=$_POST['proof']??'';
if(($_SERVER['REQUEST_METHOD']??'')!=='POST'||!is_string($proof)
    ||!preg_match('/\A[0-9a-f]{64}\z/D',$proof)||time()>__EXPIRES__
    ||!hash_equals('__PROOF_HASH__',hash('sha256',$proof))) {
    http_response_code(404);exit('{"ok":false}');
}
ini_set('display_errors','0');umask(0077);set_time_limit(100);
function mktInstallVerify(string $path,string $hash): void {
    if(is_link($path)||!is_file($path)||!hash_equals($hash,(string)hash_file('sha256',$path)))
        throw new RuntimeException('VERSION_NO_COINCIDE');
}
function mktInstallWrite(string $path,string $bytes): void {
    $temp=tempnam(dirname($path),'.mkt-install-');
    if($temp===false)throw new RuntimeException('TEMPORAL_NO_DISPONIBLE');
    try {
        if(!chmod($temp,0600)||file_put_contents($temp,$bytes,LOCK_EX)!==strlen($bytes)
           ||!hash_equals(hash('sha256',$bytes),(string)hash_file('sha256',$temp))||!rename($temp,$path))
            throw new RuntimeException('ESCRITURA_NO_CERTIFICADA');
        mktInstallVerify($path,hash('sha256',$bytes));
    } finally {if(is_file($temp))@unlink($temp);}
}
$result=['schema'=>'JJP_MARKETING_CRON_INSTALL_V1','tag'=>'__TAG__','ok'=>false];
ob_start();
try{
    $private='/home/juanpab1/bi-ingresos-privado';
    $dir=$private.'/excel-unificado-qa';
    if(realpath($private)!==$private||realpath($dir)!==$dir||!is_writable($private)||!is_writable($dir))
        throw new RuntimeException('DIRECTORIO_PRIVADO_NO_VALIDADO');
    mktInstallVerify($dir.'/motor-excel.php','__MOTOR_SHA__');
    mktInstallVerify($dir.'/ejecucion.php','__EXEC_SHA__');
    mktInstallVerify($dir.'/fuentes.php','__SOURCES_SHA__');
    mktInstallVerify(__DIR__.'/dashboard-perfiles-authorization-50101617434-1.php','__AUTH_SHA__');
    $runner=base64_decode('__RUNNER_B64__',true);
    $old=base64_decode('__OLD_B64__',true);
    $new=base64_decode('__NEW_B64__',true);
    if(!is_string($runner)||!is_string($old)||!is_string($new))throw new RuntimeException('PAQUETE_INVALIDO');
    $cron=$private.'/dashboard_excel_cron.php';
    $backup=$private.'/dashboard_excel_cron.php.pre-marketing-v1.bak';
    $run=$dir.'/marketing-cron.php';
    $lock=fopen($private.'/marketing-install-v1.lock','c');
    if(!$lock||!flock($lock,LOCK_EX|LOCK_NB))throw new RuntimeException('INSTALACION_OCUPADA');
    try {
        if(is_link($cron)||!is_file($cron))throw new RuntimeException('CRON_NO_VALIDADO');
        $active=hash_file('sha256',$cron);
        if(!in_array($active,[hash('sha256',$old),hash('sha256',$new)],true))
            throw new RuntimeException('CRON_VERSION_DISTINTA');
        if(is_link($backup)||file_exists($backup))mktInstallVerify($backup,hash('sha256',$old));
        elseif($active===hash('sha256',$old))mktInstallWrite($backup,$old);
        else throw new RuntimeException('RESPALDO_NO_DISPONIBLE');
        if(is_link($run)||file_exists($run))mktInstallVerify($run,hash('sha256',$runner));
        // Application-only Microsoft Graph read; metadata only, no raw file or token in response.
        require_once $dir.'/ejecucion.php';
        $config=require $dir.'/fuentes.php';
        $cut=(new DateTimeImmutable('now',new DateTimeZone('America/Monterrey')))->format('Y-m');
        $items=xuDiscover('marketing',$config['marketing'],hsToken(),$cut);
        if(!isset($items['marketing-'.substr($cut,0,4)]))throw new RuntimeException('MARKETING_ANIO_VIGENTE_NO_LOCALIZADO');
        if(!is_file($run))mktInstallWrite($run,$runner);
        mktInstallVerify($cron,$active);
        if($active!==hash('sha256',$new))mktInstallWrite($cron,$new);
        mktInstallVerify($cron,hash('sha256',$new));
        $result['ok']=true;
        $result['cron']='INSTALADO';
    } finally {flock($lock,LOCK_UN);fclose($lock);}
} catch(Throwable $e) {
    $safe=['VERSION_NO_COINCIDE','DIRECTORIO_PRIVADO_NO_VALIDADO','CRON_VERSION_DISTINTA','CRON_NO_VALIDADO','RESPALDO_NO_DISPONIBLE','INSTALACION_OCUPADA','MARKETING_ANIO_VIGENTE_NO_LOCALIZADO','ESCRITURA_NO_CERTIFICADA','TEMPORAL_NO_DISPONIBLE'];
    $result['error']=in_array($e->getMessage(),$safe,true)?$e->getMessage():'MARKETING_PERMISO_O_INSTALACION_NO_CERTIFICADA';
}
ob_end_clean();
$payload=json_encode($result,JSON_THROW_ON_ERROR);
echo json_encode(['payload'=>$payload,'firma'=>hash_hmac('sha256',$payload,$proof)],JSON_THROW_ON_ERROR);
