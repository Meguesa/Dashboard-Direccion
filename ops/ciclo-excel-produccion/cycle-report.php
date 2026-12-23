<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||realpath(__DIR__)!=='/home/juanpab1/bi-ingresos-privado')exit(1);
umask(0077);
function cycleRead(string $p,int $max=12000000):array{
    if(is_link($p)||!is_file($p)||filesize($p)>$max)return [];
    $d=json_decode((string)file_get_contents($p),true);return is_array($d)?$d:[];
}
function cycleWrite(string $p,array $d):void{
    $tmp=tempnam(dirname($p),'ciclo_');if($tmp===false)throw new RuntimeException('TEMPORAL_NO_DISPONIBLE');
    try{
        $s=json_encode($d,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
        if(!chmod($tmp,0600)||file_put_contents($tmp,$s,LOCK_EX)!==strlen($s)||!rename($tmp,$p))throw new RuntimeException('ESCRITURA_NO_CERTIFICADA');
    }finally{if(is_file($tmp))unlink($tmp);}
}
function cycleStamp(mixed $s,int $start):?string{
    if(!is_string($s)||strlen($s)>40)return null;
    $t=strtotime($s);return $t!==false&&$t>=$start&&$t<=time()+60?gmdate('c',$t):null;
}
function cycleCachedStamp(string $path,int $start):?string{
    if(is_link($path)||!is_file($path))return null;
    $head=file_get_contents($path,false,null,0,32768);
    if(!is_string($head))return null;
    $parts=preg_split('/"data"\s*:/',$head,2);
    return count($parts)===2&&preg_match('/"verificadoUTC"\s*:\s*"([^"]{1,40})"/',$parts[0],$m)?cycleStamp($m[1],$start):null;
}
$start=(int)($argv[1]??0);$dir=$argv[2]??'';
if($start<=0||$start>time()||time()-$start>1000||!preg_match('~^/home/juanpab1/bi-ingresos-privado/ciclo-run-[a-zA-Z0-9]+$~D',$dir)||realpath($dir)!==$dir)exit(2);
$month=(new DateTimeImmutable('@'.$start))->setTimezone(new DateTimeZone('America/Monterrey'))->format('Y-m');
$year=substr($month,0,4);$key='marketing-'.$year;
$results=[];
foreach(['ingresos','egresos'] as $area){
    $d=cycleRead($dir.'/'.$area.'.json',32768);
    $stamp=cycleStamp($d['verificadoUTC']??null,$start);
    $ok=($d['area']??null)===$area&&($d['ok']??null)===true&&$stamp!==null;
    $code=$d['incidencia']??'NO_CERTIFICADO';
    if(!is_string($code)||!preg_match('/^[A-Z0-9_]{1,64}$/D',$code))$code='NO_CERTIFICADO';
    $results[$area]=['ok'=>$ok,'verificadoUTC'=>$stamp,'incidencia'=>$ok?null:$code];
}
$m=cycleRead(__DIR__.'/excel-unificado-qa/unificado_estado.json');
$t=cycleCachedStamp(__DIR__.'/excel-unificado-qa/xu_'.$key.'.json',$start);
$ok=$t!==null&&($m['catalogos']['marketing']['estado']??null)==='VALIDADO'&&
    in_array($m['fuentes'][$key]['estado']??null,['VALIDADO','SIN_CAMBIOS'],true);
$results['marketing']=['ok'=>$ok,'verificadoUTC'=>$t,'incidencia'=>$ok?null:'CORTE_NO_VALIDADO'];
// Preserve the existing authenticated Sales status reader. Only promote a
// properly structured receipt from the known annual runner, never raw stdout.
$sales=cycleRead($dir.'/ventas.json',65536);
$t=cycleStamp($sales['fechaUTC']??null,$start);
$known=($sales['build']??null)==='20261210-ejercicios-2027-1'&&$t!==null;
$old=in_array($sales['resultados']['2026']['estado']??null,['auditado','sin_cambios'],true);
$annual=in_array($sales['resultados']['anuales']['estado']??null,['AUDITADO','SIN_CAMBIOS'],true);
$annualPending=($sales['resultados']['anuales']['estado']??null)==='PENDIENTE_NUEVO_EJERCICIO';
$ok=$known&&($year==='2026'?($old&&($annual||$annualPending)):$annual);
if($known)cycleWrite(__DIR__.'/cron_ventas_qa.log',$sales);
$results['ventas']=['ok'=>$ok,'verificadoUTC'=>$t,'incidencia'=>$ok?null:'CORTE_NO_VALIDADO'];
$all=count(array_filter($results,static fn($r)=>$r['ok']))===4;
$receipt=['schema'=>'JJP_CICLO_EXCEL_V1','inicioUTC'=>gmdate('c',$start),'finUTC'=>gmdate('c'),'periodo'=>$month,'completo'=>$all,'fuentes'=>$results];
cycleWrite(__DIR__.'/ciclo_excel_estado.json',$receipt);
echo json_encode($receipt,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES).PHP_EOL;
exit($all?0:1);
