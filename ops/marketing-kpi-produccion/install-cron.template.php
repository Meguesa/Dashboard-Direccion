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
ini_set('display_errors','0');umask(0077);set_time_limit(190);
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
        $token=hsToken();
        $items=xuDiscover('marketing',$config['marketing'],$token,$cut);
        if(!isset($items['marketing-'.substr($cut,0,4)]))throw new RuntimeException('MARKETING_ANIO_VIGENTE_NO_LOCALIZADO');
        if(!is_file($run))mktInstallWrite($run,$runner);
        mktInstallVerify($cron,$active);
        if($active!==hash('sha256',$new))mktInstallWrite($cron,$new);
        mktInstallVerify($cron,hash('sha256',$new));
        $result['ok']=true;
        $result['cron']='INSTALADO';
        // Confirm a real refresh immediately, not just permission to read metadata.
        // Diagnostic only: never return financial figures, log lines, or credentials.
        $result['cronObservado']='NO_CONFIRMADO';
        $log=$private.'/cron_excel.log';
        if(is_file($log)&&!is_link($log)&&is_readable($log)){
            $handle=fopen($log,'rb');
            if($handle){
                $size=filesize($log);if(is_int($size)&&$size>65536)fseek($handle,-65536,SEEK_END);
                $tail=stream_get_contents($handle,65536);fclose($handle);
                if(is_string($tail)){
                    if(str_contains($tail,'Marketing: no se pudo iniciar lectura privada.'))$result['cronObservado']='CLI_NO_INICIADO';
                    elseif(str_contains($tail,'"marketing":"VALIDADO"'))$result['cronObservado']='LECTURA_CLI_VALIDADA';
                    elseif(str_contains($tail,'"marketing":"INCIDENCIA"'))$result['cronObservado']='INCIDENCIA_CLI';
                    elseif(str_contains($tail,'"marketing":"CATALOGO_O_PERMISO_NO_CERTIFICADO"'))$result['cronObservado']='CATALOGO_CLI_NO_CERTIFICADO';
                    elseif(str_contains($tail,'"marketing":"OCUPADO"'))$result['cronObservado']='CLI_OCUPADO';
                }
            }
        }
        $syncLock=fopen(HS_DIR.'/unificado.lock','c');
        $locked=false;
        if($syncLock){
            $until=microtime(true)+25;
            do {
                $locked=flock($syncLock,LOCK_EX|LOCK_NB);
                if(!$locked)usleep(250000);
            } while(!$locked&&microtime(true)<$until);
        }
        if(!$locked){
            if($syncLock)fclose($syncLock);
            $result['refresh']='NO_CERTIFICADO';$result['codigo']='MARKETING_OCUPADO';
        } else {
            try {
                $key='marketing-'.substr($cut,0,4);
                $started=time();
                $state=hsRead('unificado_estado.json',['fuentes'=>[],'catalogos'=>[]]);
                $state['build']=XU_BUILD;
                $state['catalogos']['marketing']=['estado'=>'VALIDADO','fuentes'=>array_keys($items),'verificadoUTC'=>hsNow()];
                $r=xuProcessSource($items[$key],$token);
                $r['ultimoIntentoUTC']=hsNow();$state['fuentes'][$key]=$r;
                if(in_array($r['estado']??null,['VALIDADO','SIN_CAMBIOS'],true)){
                    $state['pendientes']=array_values(array_filter($state['pendientes']??[],static fn($k)=>$k!==$key));
                    $state['marketingFinUTC']=hsNow();
                }
                hsWrite('unificado_estado.json',$state);
                $cache=hsRead('xu_'.$key.'.json');
                $verified=is_string($cache['verificadoUTC']??null)?strtotime($cache['verificadoUTC']):false;
                $monthValid=false;
                foreach($cache['data']['marketing']??[] as $row){
                    if(($row['mes']??null)===$cut && array_key_exists('ventaTotalDigital',$row)){
                        $v=$row['ventaTotalDigital'];
                        $monthValid=$v===null||((is_int($v)||is_float($v))&&is_finite((float)$v));
                    }
                }
                if(in_array($r['estado']??null,['VALIDADO','SIN_CAMBIOS'],true)&&$verified!==false&&$verified>=$started&&($cache['schema']??null)===XU_BUILD.'-marketing'&&$monthValid){
                    $result['refresh']=$r['estado'];$result['verificadoUTC']=gmdate('c',$verified);
                } else {
                    $result['refresh']='NO_CERTIFICADO';
                    $code=$r['codigo']??'CACHE_NO_CERTIFICADA';
                    $result['codigo']=is_string($code)&&preg_match('/^[A-Z0-9_]{3,80}$/D',$code)?$code:'LECTURA_NO_CERTIFICADA';
                }
            }catch(Throwable $e){
                $result['refresh']='NO_CERTIFICADO';$result['codigo']='LECTURA_NO_CERTIFICADA';
            }finally{flock($syncLock,LOCK_UN);fclose($syncLock);}
        }
    } finally {flock($lock,LOCK_UN);fclose($lock);}
} catch(Throwable $e) {
    $safe=['VERSION_NO_COINCIDE','DIRECTORIO_PRIVADO_NO_VALIDADO','CRON_VERSION_DISTINTA','CRON_NO_VALIDADO','RESPALDO_NO_DISPONIBLE','INSTALACION_OCUPADA','MARKETING_ANIO_VIGENTE_NO_LOCALIZADO','ESCRITURA_NO_CERTIFICADA','TEMPORAL_NO_DISPONIBLE'];
    $result['error']=in_array($e->getMessage(),$safe,true)?$e->getMessage():'MARKETING_PERMISO_O_INSTALACION_NO_CERTIFICADA';
}
ob_end_clean();
$payload=json_encode($result,JSON_THROW_ON_ERROR);
echo json_encode(['payload'=>$payload,'firma'=>hash_hmac('sha256',$payload,$proof)],JSON_THROW_ON_ERROR);
