<?php
declare(strict_types=1);
/* Diagnostico QA independiente, solo lectura y datos agregados. */
require_once dirname(__DIR__).'/includes/bootstrap.php';
require_once dirname(__DIR__).'/includes/portal-access.php';
portal_require_authentication();
$user=portal_user();
if(strtolower(trim((string)($user['email']??'')))!=='gabriel.guerra@juanpablo.com.mx'
   ||!portal_user_can_tool('dashboard')){http_response_code(403);exit('Acceso restringido.');}
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
if(($_GET['modo']??'')!=='json'){
?><!doctype html><html lang="es"><meta charset="utf-8"><title>QA · Ventas Excel</title>
<style>body{max-width:850px;margin:40px auto;font:16px system-ui;padding:0 20px;color:#233b37}a{color:#175f50}</style>
<h1>QA · Lectura directa de Ventas</h1>
<p>Auditoría independiente de las hojas originales de Ventas 2026.xlsx y CONTRATOS.xlsx. La comparación no modifica el dashboard ni Power Automate, y no publica nombres de clientes o números de contrato.</p>
<p><a href="?modo=json">Ejecutar auditoría con el token de aplicación</a></p>
<p>El resultado informa las diferencias contra las hojas auxiliares y el control de la versión de ambos archivos. No autoriza el corte a producción.</p>
<a href="./">Regresar al Dashboard de pruebas</a></html><?php
exit;}
header('Content-Type: application/json; charset=utf-8');
session_write_close();
@set_time_limit(180);
$out=['build'=>'20261210-ventas-originales-qa-1','modo'=>'auditoria_solo_lectura','corteProduccion'=>false,
      'sharepointModificado'=>false,'cachePublicada'=>false,'fechaUTC'=>gmdate('c'),'archivos'=>[]];
try{
    require_once '/home/juanpab1/bi-ingresos-privado/ingresos_engine.php';
    require_once __DIR__.'/lector-ventas-qa-20261210.php';
    $token=hsToken();
    $files=[
        'VENTAS_2026'=>['source'=>'VENTAS 2026','name'=>'Ventas 2026.xlsx',
          'drive'=>'b!tzGM-V4TiUKbUyHUBBu214AiW7yUyvxPnueBG9lB85Wh0Tv-5FAnQqSNjE7rlEJv','id'=>'01ZBUZ3OT6NWPAZOQW5BDZ77XXJW7IQXPD'],
        'CONTRATOS'=>['source'=>'CONTRATOS','name'=>'CONTRATOS.xlsx',
          'drive'=>'b!EAWNGReAT02APufy0uQPFnDnY1ILcuZGv2EfFdV9rplPAV4rL4C_QoZl8LbKac5c','id'=>'01E77UG3RSCUNOWXES7JGJHWKPBVXHOAE2']
    ];
    foreach($files as $code=>$spec){
        try{$out['archivos'][$code]=['lecturaValidada'=>true]+veAuditRemote($spec,$token);}
        catch(Throwable $e){
            $m=[];$http=preg_match('/\bHTTP\s+(\d{3})\b/i',$e->getMessage(),$m)?(int)$m[1]:null;
            $out['archivos'][$code]=['lecturaValidada'=>false,'nombre'=>$spec['name'],'httpGraph'=>$http,
                'mensaje'=>match($http){403=>'Permiso de aplicacion denegado al archivo.',404=>'Identidad o permiso del archivo no confirmado.',
                429=>'Limite temporal de Graph.',default=>'Identidad, descarga, version o estructura no validada; no usar para corte.'}];
        }
    }
}catch(Throwable $e){$out['error']='No se pudo inicializar el lector privado o el token de aplicacion.';}
echo json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE);
