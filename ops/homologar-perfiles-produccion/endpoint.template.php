<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/includes/bootstrap.php';
require_once dirname(__DIR__).'/includes/portal-access.php';
require_once __DIR__.'/__AUTH__';
require_once __DIR__.'/__LISTS__';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
if (($_SERVER['REQUEST_METHOD']??'')!=='GET') {http_response_code(405);exit('{"error":"SOLO_LECTURA"}');}
if (!portal_is_authenticated()) {http_response_code(401);exit('{"error":"SESION_REQUERIDA"}');}
try {
    $id=$_GET['lista']??'';
    if(!is_string($id)||!isset(JJP_DASHBOARD_LISTS[$id])){http_response_code(403);exit('{"error":"LISTA_NO_AUTORIZADA"}');}
    $role=jjp_dashboard_session_role();
    if(!jjp_dashboard_can($role,JJP_DASHBOARD_LISTS[$id]['area'])){http_response_code(403);exit('{"error":"SECCION_NO_AUTORIZADA"}');}
    $months=jjp_dashboard_list_filter($_GET['meses']??'');
    session_write_close();
    echo json_encode(['value'=>jjp_dashboard_list_rows($id,$months)],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
}catch(InvalidArgumentException $e){
    http_response_code(400);echo '{"error":"PARAMETRO_INVALIDO"}';
}catch(Throwable $e){
    error_log('Dashboard lista: consulta no disponible');
    http_response_code(503);echo '{"error":"FUENTE_NO_DISPONIBLE"}';
}
