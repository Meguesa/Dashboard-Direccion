<?php
declare(strict_types=1);
require __DIR__.'/dashboard-authorization.php';
function check(bool $ok, string $name): void {
    if (!$ok) throw new RuntimeException('FAIL '.$name);
    echo 'OK '.$name.PHP_EOL;
}
$oid='11111111-1111-1111-1111-111111111111';
$other='22222222-2222-2222-2222-222222222222';
$spId='33333333-3333-3333-3333-333333333333';
$sp=['id'=>$spId,'appId'=>JJP_DASHBOARD_APP_ID,'accountEnabled'=>true,'appRoles'=>[]];
$ids=[];
foreach (JJP_DASHBOARD_ROLE_PRIORITY as $i=>$role) {
    $ids[$role]=sprintf('00000000-0000-0000-0000-%012d',$i+1);
    $sp['appRoles'][]=['id'=>$ids[$role],'isEnabled'=>true,'allowedMemberTypes'=>['User'],'value'=>$role];
}
$grant=static fn($role,$user=null,$target=null,$type='User')=>[
    'principalId'=>$user??$oid,'principalType'=>$type,'resourceId'=>$target??$spId,'appRoleId'=>$ids[$role]
];
foreach(JJP_DASHBOARD_ROLE_PRIORITY as $role) {
    check(jjp_dashboard_role_from_assignments($sp,[$grant($role)],$oid)===$role,$role);
}
check(jjp_dashboard_role_from_assignments($sp,[$grant('Direccion',$other)],$oid)===null,'other account denied');
check(jjp_dashboard_role_from_assignments($sp,[$grant('Direccion',null,$other)],$oid)===null,'other app denied');
check(jjp_dashboard_role_from_assignments($sp,[$grant('Direccion',null,null,'Group')],$oid)===null,'group not inferred');
check(jjp_dashboard_role_from_assignments($sp,[['principalId'=>$oid,'principalType'=>'User','resourceId'=>$spId,'appRoleId'=>'00000000-0000-0000-0000-000000000000']],$oid)===null,'Default Access denied');
check(jjp_dashboard_role_from_assignments($sp,[$grant('Comercial'),$grant('Direccion')],$oid)==='Direccion','role priority unchanged');
check(!jjp_dashboard_can('Marketing','servicios') && jjp_dashboard_can('Marketing','ventas'),'Marketing matrix');
check(!jjp_dashboard_can('Operaciones','marketing') && jjp_dashboard_can('Operaciones','servicios'),'Operaciones matrix');
check(!jjp_dashboard_can('FinanzasCobranza','ventas') && jjp_dashboard_can('FinanzasCobranza','ingresos'),'Finanzas matrix');
check(!jjp_dashboard_can(null,'ingresos'),'unassigned denied');
