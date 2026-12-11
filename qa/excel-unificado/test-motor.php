<?php
declare(strict_types=1);
require_once __DIR__.'/motor-excel.php';
function check(bool $ok,string $name):void{if(!$ok)throw new RuntimeException($name);}
check(xuCents('2.345')===235,'redondeo');
check(xuCount(null)===null&&xuCount('0')===0,'nulos');
check(xuRatio(10,0)===null,'division');
$rows=[4=>[0=>'Mes',1=>'Semana',4=>"Leads\ngenerados",12=>"Valor venta\ndigital total ($)"],
 5=>[0=>'Noviembre',1=>'S1',4=>4,12=>12.50],
 6=>[0=>'Noviembre',1=>'S2',4=>6,12=>25],
 7=>[0=>'Noviembre',1=>'S3',4=>null,12=>null],
 8=>[0=>'TOTAL NOVIEMBRE',4=>10,12=>37.50]];
$fields=['leadsGenerados'=>[4,'count'],'venta'=>[12,'money']];
$headers=[0=>'Mes',1=>'Semana',4=>'Leads generados',12=>'Valor venta digital total ($)'];
$r=xuLedger($rows,$fields,$headers,11);
check($r['data']['leadsGenerados']===10&&$r['data']['venta']===3750&&$r['weeks']===2,'semanas');
$bad=$rows;$bad[8][12]=0;
try{xuLedger($bad,$fields,$headers,11);throw new LogicException('No detecto descuadre');}catch(RuntimeException $e){check($e->getMessage()==='TOTAL_SEMANAL_NO_CONCILIADO','control');}
$cache=[];$source=['key'=>'prueba-2026','id'=>'x','name'=>'test.xlsx','schema'=>'v1','cutoff'=>'2026-11'];
$etag='A';$metadata=function($s)use(&$etag){return ['id'=>'x','name'=>'test.xlsx','eTag'=>$etag];};
$read=function($id)use(&$cache){return $cache[$id]??[];};
$publish=function($id,$data)use(&$cache){$cache[$id]=$data;};
$download=function(){ $p=tempnam(sys_get_temp_dir(),'xu_test_');file_put_contents($p,'synthetic');return $p;};
$extract=fn()=>['verified'=>true];
$r=xuSync($source,$metadata,$download,$extract,$read,$publish);
check($r['estado']==='VALIDADO'&&$cache['prueba-2026']['etag']==='A','publicacion');
$r=xuSync($source,$metadata,fn()=>throw new RuntimeException('NO_DEBE_DESCARGAR'),$extract,$read,$publish);
check($r['estado']==='SIN_CAMBIOS','etag');
$etag='B';$r=xuSync($source,$metadata,$download,function()use(&$etag){$etag='C';return ['new'=>true];},$read,$publish);
check($r['estado']==='INCIDENCIA'&&$cache['prueba-2026']['etag']==='A','cambio concurrente');
$etag='D';$r=xuSync($source,$metadata,$download,fn()=>throw new RuntimeException('FALLO_CONTROL'),$read,$publish);
check($r['estado']==='INCIDENCIA'&&$cache['prueba-2026']['etag']==='A','conservar cache');
echo "OK: pruebas sinteticas de control y cache; no implican conciliacion productiva.\n";

check(xuCount('-5',true)===-5,'crecimiento neto negativo permitido');
