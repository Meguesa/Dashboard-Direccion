<?php
declare(strict_types=1);
require __DIR__.'/marketing-kpi.php';
function check(bool $ok):void {if(!$ok)throw new RuntimeException('TEST_KPI');}
$now=strtotime('2026-12-23T18:00:00Z');
$months=mktKpiPeriod('2026-11','2026-12');
$state=['catalogos'=>['marketing'=>['estado'=>'VALIDADO','fuentes'=>['marketing-2026']]],'fuentes'=>['marketing-2026'=>['estado'=>'VALIDADO']]];
$cache=['schema'=>MKT_KPI_SCHEMA,'id'=>'fake','etag'=>'fake','sha256'=>str_repeat('a',64),'verificadoUTC'=>gmdate('c',$now),
'data'=>['marketing'=>[['mes'=>'2026-11','anio'=>2026,'ventaTotalDigital'=>120.10],['mes'=>'2026-12','anio'=>2026,'ventaTotalDigital'=>315.20,'leadsGenerados'=>99]],'marketingMedios'=>[['privado'=>123]]]];
$r=mktKpiAggregate($state,$cache,$months,$now);
check(abs($r['ventaTotalDigital']-435.30)<0.001&&!$r['antigua']&&count($r)===5);
check(!str_contains(json_encode($r),'leads')&&!str_contains(json_encode($r),'privado'));
check(mktKpiAggregate($state,$cache,['2026-10'],$now)['ventaTotalDigital']===null);
check(mktKpiAggregate($state,$cache,$months,$now+1201)['antigua']);
$cache['data']['marketing'][1]['ventaTotalDigital']=0;
check(mktKpiAggregate($state,$cache,['2026-12'],$now)['ventaTotalDigital']==0);
$cache['data']['marketing'][]=$cache['data']['marketing'][1];
check(mktKpiAggregate($state,$cache,$months,$now)['ventaTotalDigital']===null);
try{mktKpiPeriod('2026-12','2027-01');throw new RuntimeException('PERIODO_ACEPTADO');}catch(InvalidArgumentException $e){}
echo "KPI: aggregate, privacy, null, zero, duplicates, freshness and period OK\n";
