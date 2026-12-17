<?php
declare(strict_types=1);
// Temporary proof-of-access. No data, principal IDs or tokens returned. Removed after deployment check.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store');
header('X-Robots-Tag: noindex, nofollow');
if (($_SERVER['REQUEST_METHOD']??'')!=='POST' || time()>__EXPIRES__ || !hash_equals('__PROOF_HASH__',hash('sha256',(string)($_SERVER['HTTP_X_JJP_RELEASE_PROOF']??'')))) {
    http_response_code(404);exit('{"ok":false}');
}
set_time_limit(80);
require_once dirname(__DIR__).'/includes/bootstrap.php';
require_once dirname(__DIR__).'/includes/portal-access.php';
require_once __DIR__.'/__AUTH__';
require_once __DIR__.'/__LISTS__';
$r=['ok'=>false,'roles'=>false,'listas'=>[]];
try {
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
}catch(Throwable $e){$r['roles']=false;}
foreach(JJP_DASHBOARD_LISTS as $id=>$s){
    try{[$path,$url]=jjp_dashboard_list_query($id,[],true);$p=jjp_dashboard_graph_get($url,$path);$r['listas'][$s['name']]=is_array($p['value']??null);}
    catch(Throwable $e){$r['listas'][$s['name']]=false;}
}
$r['ok']=$r['roles']&&!in_array(false,$r['listas'],true);
echo json_encode($r,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
