<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/includes/bootstrap.php';
require_once dirname(__DIR__).'/includes/portal-access.php';
portal_require_authentication();
if(strtolower(trim((string)(portal_user()['email']??'')))!=='gabriel.guerra@juanpablo.com.mx'||!portal_user_can_tool('dashboard')){
    http_response_code(403);exit('QA restringida.');
}
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow');
if(($_SERVER['REQUEST_METHOD']??'GET')!=='GET'){http_response_code(405);exit('{"error":"METODO_NO_PERMITIDO"}');}
session_write_close();
require_once __DIR__.'/ventas-qa-private/ventas_engine.php';
require_once __DIR__.'/ventas-qa-private/ejercicios-anuales/motor-ejercicios.php';
try{
    $mode=(string)($_GET['modo']??'estado');
    if($mode==='estado'){
        $token=hsToken();$catalog=jaCatalogo(fn($d,$p)=>hsRemoteJson($d,$p,$token));$out=[];
        $next=max(2027,(int)jaFecha()->format('Y'));
        foreach($catalog as $k=>$entry){
            $out[$k]=['catalogoValidado'=>$entry['catalogoValidado'],'aniosDetectados'=>array_keys($entry['anios']),
                'nuevoEjercicio'=>$next,'nuevoOrigenDetectado'=>isset($entry['anios'][$next]),
                'estado'=>!$entry['catalogoValidado']?'ACCESO_O_CATALOGO_NO_CERTIFICADO':
                    (isset($entry['anios'][$next])?'ORIGEN_DETECTADO':'PENDIENTE_CREAR_ORIGEN')];
            if($k==='ingresos')$out[$k]['mesesNuevoEjercicio']=array_keys($entry['anios'][$next]['meses']??[]);
        }
        $result=['build'=>JJP_ANUAL_BUILD,'fechaUTC'=>gmdate('c'),'soloLectura'=>true,'fuenteProductivaSinCambios'=>true,
            'catalogos'=>$out,'ventasNuevoEjercicio'=>jaManifest($next)];
    }elseif($mode==='manifest'){
        $y=(string)($_GET['anio']??'');
        if(!preg_match('/^20\d{2}$/D',$y))throw new InvalidArgumentException('EJERCICIO_INVALIDO');
        $result=jaManifest((int)$y);
    }elseif($mode==='detalle'){
        $result=jaDetail((string)($_GET['mes']??''));
    }else throw new InvalidArgumentException('MODO_INVALIDO');
    echo json_encode($result,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
}catch(InvalidArgumentException $e){http_response_code(400);echo '{"error":"PARAMETRO_INVALIDO"}';}
catch(Throwable $e){http_response_code(409);echo '{"error":"ORIGEN_O_SNAPSHOT_NO_VALIDADO"}';}
