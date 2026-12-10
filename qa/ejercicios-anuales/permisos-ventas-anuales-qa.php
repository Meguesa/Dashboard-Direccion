<?php
declare(strict_types=1);
/* Diagnóstico de permisos de lectura: no modifica recursos ni guarda datos. */
require_once dirname(__DIR__).'/includes/bootstrap.php';
require_once dirname(__DIR__).'/includes/portal-access.php';
portal_require_authentication();
if(strtolower(trim((string)(portal_user()['email']??'')))!=='gabriel.guerra@juanpablo.com.mx'||!portal_user_can_tool('dashboard')){
    http_response_code(403);exit('QA restringida.');
}
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
if(($_SERVER['REQUEST_METHOD']??'GET')!=='GET'){http_response_code(405);exit('{"error":"METODO_NO_PERMITIDO"}');}
session_write_close();
require_once __DIR__.'/ventas-qa-private/ventas_engine.php';
require_once __DIR__.'/ventas-qa-private/ejercicios-anuales/motor-ejercicios.php';
function jjpPermError(Throwable $e):array{
    $msg=$e->getMessage();
    if(preg_match('/\bHTTP\s+([1-5]\d\d)\b/',$msg,$m))return ['httpGraph'=>(int)$m[1],'codigo'=>'GRAPH_HTTP_'.$m[1]];
    $safe=['CARPETA_NO_VALIDADA','CATALOGO_INCOMPLETO','LIBRO_ANUAL_DUPLICADO_O_INVALIDO','ANCLA_2026_NO_LOCALIZADA'];
    return ['httpGraph'=>null,'codigo'=>in_array($msg,$safe,true)?$msg:'ERROR_NO_CLASIFICADO'];
}
function jjpPermCheck(callable $query,callable $test):array{
    try{$data=$query();return ['httpGraph'=>200]+$test($data);}
    catch(Throwable $e){return ['validado'=>false]+jjpPermError($e);}
}
try{
    $token=hsToken();
    $drive=JJP_ANUAL_VE_DRIVE;$anchor=JJP_ANUAL_VE_ANCHOR;
    $folder='01ZBUZ3OSAB76UGGC2UJF327IDNJCWFCLZ';
    $get=fn($path)=>hsRemoteJson($drive,$path,$token);
    $checks=[];
    $checks['libro2026']=jjpPermCheck(
        fn()=>$get('/items/'.rawurlencode($anchor).'?%24select=id,name,parentReference,eTag'),
        fn($d)=>['validado'=>($d['id']??null)===$anchor&&($d['name']??null)==='Ventas 2026.xlsx'&&!empty($d['eTag']),
            'parentReferencePresente'=>is_array($d['parentReference']??null),
            'carpetaCoincide'=>($d['parentReference']['id']??null)===$folder,
            'driveCoincide'=>($d['parentReference']['driveId']??null)===$drive]);
    $checks['carpetaVENTAS']=jjpPermCheck(
        fn()=>$get('/items/'.rawurlencode($folder).'?%24select=id,name,folder,parentReference'),
        fn($d)=>['validado'=>($d['id']??null)===$folder&&($d['name']??null)==='VENTAS'&&isset($d['folder'])]);
    $checks['enumerarCarpeta']=jjpPermCheck(
        fn()=>$get('/items/'.rawurlencode($folder).'/children?%24top=200&%24select=id,name,file,folder'),
        function($d)use($anchor){
            $annual=[];$anchorFound=false;$complete=is_array($d['value']??null)&&empty($d['@odata.nextLink']);
            foreach($d['value']??[] as $f){
                if(!isset($f['file'])||!preg_match('/^Ventas (20\d{2})\.xlsx$/iD',(string)($f['name']??''),$m))continue;
                $annual[]=(int)$m[1];
                if($m[1]==='2026'&&($f['id']??null)===$anchor)$anchorFound=true;
            }
            sort($annual,SORT_NUMERIC);
            return ['validado'=>$complete&&$anchorFound&&count($annual)===count(array_unique($annual)),
                'catalogoCompleto'=>$complete,'ancla2026Detectada'=>$anchorFound,'ejercicios'=>$annual];
        });
    try{
        $books=jaLibros($drive,$anchor,'Ventas 2026.xlsx','Ventas',fn($d,$p)=>hsRemoteJson($d,$p,$token));
        $checks['reglaMotor']=['validado'=>true,'ejercicios'=>array_keys($books)];
    }catch(Throwable $e){$checks['reglaMotor']=['validado'=>false]+jjpPermError($e);}
    echo json_encode(['build'=>'20261210-permisos-ventas-anuales-1','fechaUTC'=>gmdate('c'),
        'soloLectura'=>true,'modificoPermisos'=>false,'modificoProduccion'=>false,
        'recurso'=>'Comercial / VENTAS','comprobaciones'=>$checks],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
}catch(Throwable $e){http_response_code(503);echo '{"error":"DIAGNOSTICO_NO_COMPLETADO"}';}
