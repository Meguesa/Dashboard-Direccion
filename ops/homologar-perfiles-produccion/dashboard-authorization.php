<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli' && realpath((string)($_SERVER['SCRIPT_FILENAME']??''))===__FILE__){http_response_code(404);exit;}

/*
 * Server-side ACL, using immutable Entra principal ID from the
 * authenticated Portal session. Current dashboard assignments are individual.
 * No email exceptions; no roles or identifiers are accepted from the request.
 * Requires Application.Read.All on the Portal application's Graph token.
 */
const JJP_DASHBOARD_APP_ID = '48963b90-d7b4-4447-af2f-ff186f1014f3';
const JJP_DASHBOARD_TENANT_ID = '888d54c0-f785-49d1-b967-54da8b0aed94';
const JJP_PORTAL_APP_ID = '9cfc9e30-6dd2-45b4-96fe-5d5b69de0015';
const JJP_DASHBOARD_ROLE_PRIORITY = ['Direccion','FinanzasCobranza','Comercial','Marketing','Operaciones'];
const JJP_DASHBOARD_ROLE_AREAS = [
    'Direccion'=>['ingresos','egresos','ventas','servicios','marketing','marketingMedios','marketingRedes','metasCobranza','metasVentas','alertas','parquePropiedades'],
    'FinanzasCobranza'=>['ingresos','egresos','metasCobranza'],
    'Comercial'=>['ventas','servicios','marketing','marketingMedios','marketingRedes','metasVentas'],
    'Marketing'=>['ventas','marketing','marketingMedios','marketingRedes','metasVentas'],
    'Operaciones'=>['ventas','servicios']
];

function jjp_dashboard_guid($value): bool {
    return is_string($value) && preg_match('/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/i', $value) === 1;
}
function jjp_dashboard_role_from_assignments(array $sp, array $assignments, string $oid): ?string {
    if (!jjp_dashboard_guid($oid) || !jjp_dashboard_guid($sp['id']??null)
        || strtolower((string)($sp['appId']??''))!==JJP_DASHBOARD_APP_ID
        || ($sp['accountEnabled']??null)!==true) return null;
    $roles=[];
    foreach (($sp['appRoles']??[]) as $r) {
        if (!is_array($r) || !jjp_dashboard_guid($r['id']??null) ||
            ($r['isEnabled']??null)!==true ||
            !in_array('User', $r['allowedMemberTypes']??[], true) ||
            !in_array($r['value']??null, JJP_DASHBOARD_ROLE_PRIORITY, true)) continue;
        $roles[strtolower($r['id'])]=$r['value'];
    }
    $granted=[];
    foreach ($assignments as $a) {
        if (!is_array($a) || ($a['principalType']??'')!=='User' ||
            strtolower((string)($a['principalId']??''))!==strtolower($oid) ||
            strtolower((string)($a['resourceId']??''))!==strtolower($sp['id'])) continue;
        $id=strtolower((string)($a['appRoleId']??''));
        if (isset($roles[$id])) $granted[$roles[$id]]=true;
    }
    foreach(JJP_DASHBOARD_ROLE_PRIORITY as $role) if(isset($granted[$role])) return $role;
    return null;
}
function jjp_dashboard_can(?string $role, string $area): bool {
    return $role!==null && in_array($area, JJP_DASHBOARD_ROLE_AREAS[$role]??[], true);
}

/* Usar exclusivamente la identidad propia del Portal. */
function jjp_dashboard_portal_graph_config(array $raw): array {
    $config = [
        'tenantId' => trim((string) ($raw['tenant_id'] ?? '')),
        'clientId' => trim((string) ($raw['client_id'] ?? '')),
        'clientSecret' => (string) ($raw['client_secret'] ?? ''),
    ];

    if (strtolower($config['tenantId']) !== JJP_DASHBOARD_TENANT_ID
        || strtolower($config['clientId']) !== JJP_PORTAL_APP_ID
        || $config['clientSecret'] === '') {
        throw new RuntimeException('DASHBOARD_GRAPH_CONFIGURATION_INVALID');
    }

    return $config;
}

function jjp_dashboard_graph_token(): string {
    static $token = null;
    if ($token !== null) return $token;

    $path = '/home/juanpab1/portal-config/config.php';

    if (!is_readable($path)) {
        throw new RuntimeException('DASHBOARD_GRAPH_CONFIGURATION_INVALID');
    }

    $raw = require $path;

    if (!is_array($raw)) {
        throw new RuntimeException('DASHBOARD_GRAPH_CONFIGURATION_INVALID');
    }

    if (!function_exists('portal_graph_app_token')) {
        require_once dirname(__DIR__) . '/includes/portal-sharepoint.php';
    }

    return $token = portal_graph_app_token(
        jjp_dashboard_portal_graph_config($raw)
    );
}

/* GET only. Callers construct fixed paths; pagination must stay on that path. */
function jjp_dashboard_graph_get(string $url, string $path): array {
    $parts=parse_url($url);
    if (!is_array($parts) || ($parts['scheme']??'')!=='https'
        || ($parts['host']??'')!=='graph.microsoft.com'
        || isset($parts['user']) || isset($parts['pass']) || isset($parts['port']) || isset($parts['fragment'])
        || strcasecmp(rawurldecode($parts['path']??''),rawurldecode($path))!==0) {
        throw new RuntimeException('DASHBOARD_GRAPH_PATH_INVALID');
    }
    $curl=curl_init($url);
    if ($curl===false) throw new RuntimeException('DASHBOARD_GRAPH_UNAVAILABLE');
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER=>true,
        CURLOPT_FOLLOWLOCATION=>false,
        CURLOPT_CONNECTTIMEOUT=>8,
        CURLOPT_TIMEOUT=>20,
        CURLOPT_SSL_VERIFYPEER=>true,
        CURLOPT_SSL_VERIFYHOST=>2,
        CURLOPT_HTTPHEADER=>['Authorization: Bearer '.jjp_dashboard_graph_token(),'Accept: application/json',
            'Prefer: HonorNonIndexedQueriesWarningMayFailRandomly']
    ]);
    $body=curl_exec($curl);
    $http=(int)curl_getinfo($curl,CURLINFO_HTTP_CODE);
    curl_close($curl);
    if (!is_string($body) || $http!==200) {
        throw new RuntimeException('DASHBOARD_GRAPH_HTTP_'.$http);
    }
    $data=json_decode($body,true,512,JSON_THROW_ON_ERROR);
    if (!is_array($data)) throw new RuntimeException('DASHBOARD_GRAPH_INVALID_RESPONSE');
    return $data;
}
function jjp_dashboard_graph_pages(string $url, string $path, int $maxPages=100): iterable {
    $seen=[];
    while ($url!=='') {
        if (count($seen)>=$maxPages || isset($seen[$url])) throw new RuntimeException('DASHBOARD_GRAPH_PAGINATION_INVALID');
        $seen[$url]=true;
        $page=jjp_dashboard_graph_get($url,$path);
        if (!is_array($page['value']??null) || !array_is_list($page['value'])) throw new RuntimeException('DASHBOARD_GRAPH_INVALID_LIST');
        yield from $page['value'];
        $next=$page['@odata.nextLink']??'';
        if (!is_string($next)) throw new RuntimeException('DASHBOARD_GRAPH_INVALID_NEXTLINK');
        $url=$next;
    }
}

/* The authenticated Portal session plus the live Entra role is authoritative.
 * SharePoint group membership no longer selects the data version. */
function jjp_dashboard_session_role(): ?string {
    if (!portal_is_authenticated()) return null;
    $oid=portal_user()['id']??null;
    if (!jjp_dashboard_guid($oid)) return null;
    $oid=strtolower($oid);
    $cache=$_SESSION['jjp_dashboard_entra_role_v2']??null;
    if (is_array($cache) && ($cache['oid']??null)===$oid && time()<(int)($cache['until']??0)
        && (($cache['role']??null)===null || in_array($cache['role'],JJP_DASHBOARD_ROLE_PRIORITY,true))) {
        return $cache['role']??null;
    }
    $sp=jjp_dashboard_service_principal();
    $grants=jjp_dashboard_assignments($sp,$oid);
    $role=jjp_dashboard_role_from_assignments($sp,$grants,$oid);
    $_SESSION['jjp_dashboard_entra_role_v2']=['oid'=>$oid,'role'=>$role,'until'=>time()+120];
    return $role;
}

function jjp_dashboard_service_principal(): array {
    // Query the single Dashboard service principal; never enumerate tenant applications.
    $path="/v1.0/servicePrincipals(appId='".JJP_DASHBOARD_APP_ID."')";
    $sp=jjp_dashboard_graph_get('https://graph.microsoft.com'.$path.'?%24select=id,appId,appRoles,accountEnabled',$path);
    if (!jjp_dashboard_guid($sp['id']??null) || strtolower((string)($sp['appId']??''))!==JJP_DASHBOARD_APP_ID || ($sp['accountEnabled']??null)!==true) {
        throw new RuntimeException('DASHBOARD_SERVICE_PRINCIPAL_INVALID');
    }
    return $sp;
}
function jjp_dashboard_assignments(array $sp, ?string $oid=null): array {
    if (!jjp_dashboard_guid($sp['id']??null) || ($oid!==null && !jjp_dashboard_guid($oid))) {
        throw new RuntimeException('DASHBOARD_ASSIGNMENT_QUERY_INVALID');
    }
    $path='/v1.0/servicePrincipals/'.strtolower($sp['id']).'/appRoleAssignedTo';
    $query=['$select'=>'principalId,principalType,resourceId,appRoleId'];
    $url='https://graph.microsoft.com'.$path.'?'.http_build_query($query,'','&',PHP_QUERY_RFC3986);
    $assignments=iterator_to_array(jjp_dashboard_graph_pages($url,$path,20),false);
    if ($oid===null) return $assignments;

    // Graph rejects the principalId filter. Filter locally only by the authenticated principal.
    $oid=strtolower($oid);
    return array_values(array_filter($assignments, static function ($assignment) use ($oid): bool {
        return is_array($assignment)
            && jjp_dashboard_guid($assignment['principalId']??null)
            && strtolower($assignment['principalId'])===$oid;
    }));
}
function jjp_dashboard_require_profile(): string {
    try { $role=jjp_dashboard_session_role(); }
    catch(Throwable $e) {
        error_log('Dashboard: no fue posible validar perfil Entra');
        http_response_code(503); header('Cache-Control: private, no-store'); exit('No se pudo validar el perfil. Intenta nuevamente.');
    }
    if ($role===null) {http_response_code(403);header('Cache-Control: private, no-store');exit('Perfil no autorizado.');}
    return $role;
}
function jjp_dashboard_require_area(string $area): string {
    $role=jjp_dashboard_require_profile();
    if (!jjp_dashboard_can($role,$area)) {http_response_code(403);header('Cache-Control: private, no-store');exit('Sección no autorizada.');}
    return $role;
}
