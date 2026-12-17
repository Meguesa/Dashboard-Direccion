<?php
declare(strict_types=1);
// Temporary, bounded deployment check. Only proof holder can request it.
// No user data, principal IDs, tokens, raw Graph errors or credentials returned.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
$method=(string)($_SERVER['REQUEST_METHOD']??'');
$proof=$_SERVER['HTTP_X_JJP_RELEASE_PROOF']??'';
if ($method==='POST' && $proof==='') $proof=$_POST['proof']??'';
if (!in_array($method,['GET','POST'],true) || !is_string($proof) || !preg_match('/\A[0-9a-f]{64}\z/D',$proof) || time()>__EXPIRES__ || !hash_equals('__PROOF_HASH__',hash('sha256',$proof))) {
    http_response_code(404);exit('{"ok":false}');
}
ini_set('display_errors','0');
set_time_limit(80);
ob_start();
$r=['schema'=>'JJP_DASHBOARD_PREFLIGHT_V3','tag'=>'__TAG__','ok'=>false,'roles'=>false,'listas'=>[], 'errores'=>[]];
function jjp_preflight_error(Throwable $e): string {
    // Only stable non-sensitive diagnostic labels are returned.
    $m=$e->getMessage();
    if(preg_match('/\ADASHBOARD_GRAPH_HTTP_(\d{3})\z/D',$m,$a))return 'GRAPH_HTTP_'.$a[1];
    if(preg_match('/\bHTTP (\d{3})\b/',$m,$a))return 'SERVICIO_HTTP_'.$a[1];
    if(in_array($m,['DASHBOARD_GRAPH_CONFIGURATION_INVALID','DASHBOARD_SERVICE_PRINCIPAL_INVALID','DASHBOARD_GRAPH_PAGINATION_INVALID','DASHBOARD_GRAPH_INVALID_RESPONSE','DASHBOARD_GRAPH_INVALID_LIST','ROLE_MISMATCH'],true))return $m;
    return 'NO_VALIDADO';
}
try {
    // The diagnostic is an app-only read. No portal login/bootstrap/session
    // or user OAuth redirect should run in this short-lived proof endpoint.
    require_once dirname(__DIR__).'/includes/portal-sharepoint.php';
    require_once __DIR__.'/__AUTH__';
    require_once __DIR__.'/__LISTS__';
    $sp=jjp_dashboard_service_principal();
    $all=jjp_dashboard_assignments($sp);
    $counts=array_fill_keys(JJP_DASHBOARD_ROLE_PRIORITY,0);
    $seen=[];$sampleChecked=false;
    foreach($all as $a) {
        if (($a['principalType']??'')!=='User' || !jjp_dashboard_guid($a['principalId']??null)) continue;
        $oid=strtolower($a['principalId']);
        if(isset($seen[$oid]))continue;
        $seen[$oid]=true;
        $role=jjp_dashboard_role_from_assignments($sp,$all,$oid);
        if($role!==null){
            if(!$sampleChecked){
                $filtered=jjp_dashboard_assignments($sp,$oid);
                if(jjp_dashboard_role_from_assignments($sp,$filtered,$oid)!==$role)throw new RuntimeException('ROLE_MISMATCH');
                $sampleChecked=true;
            }
            $counts[$role]++;
        }
    }
    $r['roles']=min($counts)>0;$r['perfiles']=$counts;
    if(!$r['roles'])$r['errores']['roles']='PERFILES_INCOMPLETOS';
}catch(Throwable $e){$r['errores']['roles']=jjp_preflight_error($e);}
if(defined('JJP_DASHBOARD_LISTS')){
    foreach(JJP_DASHBOARD_LISTS as $id=>$s){
        try{[$path,$url]=jjp_dashboard_list_query($id,[],true);$p=jjp_dashboard_graph_get($url,$path);$r['listas'][$s['name']]=is_array($p['value']??null);if(!$r['listas'][$s['name']])$r['errores'][$s['name']]='RESPUESTA_NO_VALIDADA';}
        catch(Throwable $e){$r['listas'][$s['name']]=false;$r['errores'][$s['name']]=jjp_preflight_error($e);}
    }
}
$r['ok']=$r['roles']&&count($r['listas'])===6&&!in_array(false,$r['listas'],true);
ob_end_clean();
// Bind the result to the one-time secret, not to an HTML redirect or stale response.
$r['listas']=(object)$r['listas'];
$payload=json_encode($r,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
http_response_code(200);
echo json_encode(['payload'=>$payload,'firma'=>hash_hmac('sha256',$payload,$proof)],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
