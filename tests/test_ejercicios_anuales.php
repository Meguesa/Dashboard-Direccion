<?php
declare(strict_types=1);
require_once __DIR__.'/../.ci-ventas-2026/cpanel-preview-20261105/private-code/ventas_engine.php';
require_once __DIR__.'/../qa/ejercicios-anuales/motor-ejercicios.php';
function test(bool $b,string $m):void{if(!$b)throw new RuntimeException($m);}
function throws(callable $fn,string $msg):void{
    $caught=false;try{$fn();}catch(RuntimeException|InvalidArgumentException $e){$caught=true;}
    test($caught,$msg);
}
// Simulate Graph discovery: exact annual paths, unrelated copies ignored, no Graph credentials.
$add=true;$duplicate=false;$page=false;
$get=function($drive,$path)use(&$add,&$duplicate,&$page){
    if($drive===JJP_ANUAL_ING_DRIVE){
        if(str_contains($path,'/root:/')){
            $items=[['name'=>'2026','folder'=>['childCount'=>1],'id'=>'f26']];
            if($add)$items[]=['name'=>'2027','folder'=>['childCount'=>1],'id'=>'f27'];
            return ['value'=>$items];
        }
        $y=str_contains($path,'f27')?2027:2026;
        return ['value'=>[
            ['name'=>'ENERO '.$y.'.xlsx','id'=>'i'.$y,'file'=>[]],
            ['name'=>'FEBRERO '.$y.' copia.xlsx','id'=>'c'.$y,'file'=>[]]
        ]];
    }
    $e=$drive===JJP_ANUAL_EG_DRIVE;
    $anchor=$e?JJP_ANUAL_EG_ANCHOR:JJP_ANUAL_VE_ANCHOR;
    $prefix=$e?'RELACION DE PAGOS':'Ventas';
    if(str_contains($path,rawurlencode($anchor)))return ['id'=>$anchor,'name'=>$prefix.' 2026.xlsx','parentReference'=>['id'=>'parent','driveId'=>$drive]];
    $items=[['id'=>$anchor,'name'=>$prefix.' 2026.xlsx','file'=>[]],['id'=>'copy','name'=>$prefix.' 2027 copia.xlsx','file'=>[]]];
    if($add)$items[]=['id'=>'new2027','name'=>$prefix.' 2027.xlsx','file'=>[]];
    if($duplicate)$items[]=['id'=>'duplicate','name'=>strtoupper($prefix).' 2027.xlsx','file'=>[]];
    return ['value'=>$items]+($page?['@odata.nextLink'=>'next']:[]);
};
$c=jaCatalogo($get);
foreach(['ingresos','egresos','ventas'] as $k)test($c[$k]['catalogoValidado']&&isset($c[$k]['anios'][2027]),'Descubrimiento de '.$k);
test($c['ingresos']['anios'][2027]['meses']===['2027-01'=>'ENERO 2027.xlsx'],'Ruta mensual exacta');
$add=false;$c=jaCatalogo($get);
foreach($c as $v)test($v['catalogoValidado']&&!isset($v['anios'][2027]),'Nuevo origen ausente no es error');
$add=true;$duplicate=true;$c=jaCatalogo($get);test(!$c['ventas']['catalogoValidado']&&!$c['egresos']['catalogoValidado'],'Duplicados rechazados');
$duplicate=false;$page=true;$c=jaCatalogo($get);test(!$c['ventas']['catalogoValidado']&&!$c['egresos']['catalogoValidado'],'Catálogo parcial no validado');
throws(fn()=>jaSnapshotName(2026),'No sobrescribir ejercicio 2026');
test(jaSnapshotName(2027)!==jaSnapshotName(2028),'Cache separada por ejercicio');
test(jaStateName(2027)!==jaStateName(2028),'Estado separado por ejercicio');
$fixture=$argv[1];
$r=jaAuditVentas($fixture,2027,'2027-02');
test($r['meses']['2027-01']['cacheDisponible']===true,'Enero válido');
test($r['meses']['2027-01']['auditoria']['ventasCentavos']===300000,'Columna G conciliada');
test($r['meses']['2027-01']['auditoria']['semanasCentavos']===300000,'Semanas conciliadas');
test($r['meses']['2027-01']['metaCentavos']===400000,'Solo meta explícita del año');
test($r['meses']['2027-01']['metaDireccionCentavos']===null,'No inventar meta Dirección');
test($r['meses']['2027-01']['uiVentasCentavos']===null,'No suponer UI comercial 2027');
test(count($r['ventas'])===2&&$r['ventas'][0]['fuente']==='Ventas 2027','Fuente por ejercicio');
test($r['ventas'][0]['mes']==='2027-01'&&$r['ventas'][0]['totalUnidades']===3.0,'Unidades originales');
test($r['ventas'][1]['metaMensual']===null,'No copiar meta no identificada');
test(!$r['meses']['2027-02']['cacheDisponible']&&$r['meses']['2027-02']['motivo']==='CERO_SIN_CAPTURA_CONFIRMADA','Plantilla en cero no acreditada');
test($r['meses']['2027-03']['motivo']==='MES_FUTURO','No mostrar futuro');
$r=jaAuditVentas($fixture,2027,'2027-12');
test(!$r['meses']['2027-03']['cacheDisponible'],'Total incorrecto rechazado');
test(!$r['meses']['2027-04']['cacheDisponible'],'Asesor repetido rechazado');
test(!$r['meses']['2027-05']['cacheDisponible'],'Categorías cambiadas rechazadas');
test(!$r['meses']['2027-06']['cacheDisponible'],'Hoja ausente no se inventa');
$r=jaAuditVentas($fixture,2027,'2026-12');test(count($r['ventas'])===0,'Antes de enero, no cargar plantillas futuras');
echo "PASS: catálogo 2027 de tres motores, ausencia, duplicados, paginación, año, XLSX, metas, unidades y meses no validados.\n";
