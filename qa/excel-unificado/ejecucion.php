<?php
declare(strict_types=1);
/* Private runtime shared by CLI and authenticated QA. Never serve HTTP directly. */
if(realpath(__DIR__)!=='/home/juanpab1/bi-ingresos-privado/excel-unificado-qa'){
    throw new RuntimeException('DIRECTORIO_QA_PRIVADO_REQUERIDO');
}
require_once __DIR__.'/motor-excel.php';
const XU_BUILD='20261211-qa-3';
function xuChildren(string $drive,string $path,string $token):array {
    $data=hsRemoteJson($drive,$path,$token);
    xuRequire(isset($data['value'])&&is_array($data['value'])&&empty($data['@odata.nextLink']),'CATALOGO_INCOMPLETO');
    return $data['value'];
}
function xuDiscover(string $area,array $cfg,string $token,string $cutoff):array {
    $d=$cfg['drive'];$out=[];
    $add=function(array $item,string $period,string $parent='')use(&$out,$cfg,$area,$d,$cutoff){
        if($period!=='todo'&&(substr($period,0,4)>substr($cutoff,0,4)||strlen($period)===7&&$period>$cutoff))return;
        $key=$area.'-'.$period;
        xuRequire(!empty($item['id'])&&!isset($out[$key]),'FUENTE_DUPLICADA_O_INVALIDA');
        $out[$key]=['key'=>$key,'area'=>$area,'drive'=>$d,'id'=>$item['id'],'name'=>$item['name'],
            'parent'=>$parent,'period'=>$period,'schema'=>XU_BUILD.'-'.$cfg['schema'],
            'cutoff'=>strlen($period)===4&&$period===substr($cutoff,0,4)?$cutoff:null];
    };
    if($cfg['layout']==='unico'){$add($cfg,'todo');return $out;}
    if($cfg['layout']==='mensual_por_anio'){
        $root='/root:/'.rawurlencode($cfg['folder']).':/children?%24top=200';
        foreach(xuChildren($d,$root,$token) as $folder){
            if(!isset($folder['folder'])||!preg_match('/^20\d{2}$/D',$folder['name']??'')||$folder['name']>substr($cutoff,0,4))continue;
            foreach(xuChildren($d,'/items/'.rawurlencode($folder['id']).'/children?%24top=200',$token) as $item){
                if(!isset($item['file'])||!preg_match($cfg['pattern'],$item['name']??'',$m))continue;
                xuRequire($m[2]===$folder['name'],'MES_EN_CARPETA_INCORRECTA');
                $add($item,xuKey((int)$m[2],VE_MESES[strtoupper($m[1])]),$folder['id']);
            }
        }
    }else{
        $anchor=hsRemoteJson($d,'/items/'.rawurlencode($cfg['anchor']).'?%24select=id,name,parentReference',$token);
        $parent=$anchor['parentReference']['id']??null;
        xuRequire(($anchor['id']??null)===$cfg['anchor']&&($anchor['name']??null)===$cfg['anchorName']&&
            ($anchor['parentReference']['driveId']??null)===$d&&is_string($parent)&&$parent!=='','CARPETA_ORIGEN_NO_VALIDADA');
        foreach(xuChildren($d,'/items/'.rawurlencode($parent).'/children?%24top=200',$token) as $item){
            if(isset($item['file'])&&preg_match($cfg['pattern'],$item['name']??'',$m))$add($item,$m[1],$parent);
        }
    }
    xuRequire((bool)$out,'CATALOGO_VACIO');
    ksort($out);return $out;
}
function xuExtractWorkbook(string $temp,array $src):array {
    switch($src['area']){
        case 'ingresos':
            $a=hsAudit($temp,$src['period']);
            xuRequire(($a['validado']??false)===true,'INGRESOS_NO_CONCILIADOS');
            return $a;
        case 'egresos':
            $a=egAudit($temp,$src['period']);
            foreach($a['meses'] as $m)xuRequire(($m['auditoria']['validado']??false)===true,'EGRESOS_NO_CONCILIADOS');
            return $a;
        case 'ventas':
            // La version historica existente tiene reglas especificas de 2026.
            // No aplicar ciegamente esas reglas a 2025/2027 ni fabricar metas.
            xuRequire($src['period']==='2026','ESQUEMA_VENTAS_ANUAL_PENDIENTE');
            $a=veParseComercialOriginal($temp);
            xuRequire(empty($a['auditoria']['incidencias']),'VENTAS_NO_CONCILIADAS');
            return $a;
        case 'contratos':
            $a=veProcesarContratosOriginales($temp,null,true);
            xuRequire(isset($a['auditoria']['porMes'])&&isset($a['registros']),'CONTRATOS_NO_CONCILIADOS');
            return $a;
        case 'marketing':
            $z=new ZipArchive();xuRequire($z->open($temp,ZipArchive::CHECKCONS)===true,'XLSX_INVALIDO');
            try{
                $names=veSheetNames($z);$ss=readStrings($z);$sheets=[];
                foreach(['Datos Base '.$src['period'],'Seguimiento Semanal','Redes Sociales','Leads-Ventas por Medio (Est)'] as $name){
                    if(!in_array($name,$names,true))continue;
                    foreach(hsRows($z,$name,$ss) as [$rn,$values,$formula]){
                        if($rn>500)break;
                        $sheets[$name][$rn]=$values;
                    }
                }
                $a=xuMarketing($sheets,(int)$src['period'],$src['cutoff']??$src['period'].'-12');
                xuRequire(count($a['marketing'])>0,'MARKETING_SIN_REGISTROS');
                return $a;
            }finally{$z->close();}
        default:throw new RuntimeException('MODULO_NO_AUTORIZADO');
    }
}
function xuRunQa(array $config):array {
    umask(0077);
    $lock=fopen(HS_DIR.'/unificado.lock','c');
    if(!$lock||!flock($lock,LOCK_EX|LOCK_NB))return ['estado'=>'OCUPADO'];
    $started=microtime(true);$cut=(new DateTimeImmutable('now',new DateTimeZone('America/Monterrey')))->format('Y-m');
    $state=hsRead('unificado_estado.json',['fuentes'=>[],'catalogos'=>[]]);$state['build']=XU_BUILD;
    try{
        $token=hsToken();$all=[];
        foreach($config as $area=>$cfg){
            try{
                $items=xuDiscover($area,$cfg,$token,$cut);
                $state['catalogos'][$area]=['estado'=>'VALIDADO','fuentes'=>array_keys($items),'verificadoUTC'=>hsNow()];
                $all+=$items;
            }catch(Throwable $e){
                $state['catalogos'][$area]=['estado'=>'INCIDENCIA','codigo'=>'CATALOGO_O_PERMISO_NO_CERTIFICADO','ultimoIntentoUTC'=>hsNow()];
            }
        }
        // Turnos equitativos: intercalar departamentos; priorizar el periodo mas reciente
        // y despues el que lleva mas tiempo sin comprobacion. Limitar descargas por ciclo.
        $queue=[];
        foreach(array_keys($config) as $area){
            $q=array_filter($all,fn($s)=>$s['area']===$area);
            uasort($q,function($a,$b)use($state,$cut){
                $previous=(new DateTimeImmutable($cut.'-01'))->modify('-1 month')->format('Y-m');
                $priority=fn($s)=>in_array($s['period'],[$cut,$previous,substr($cut,0,4),substr($previous,0,4),'todo'],true)?0:1;
                $p=$priority($a)<=>$priority($b);if($p)return $p;
                $ta=$state['fuentes'][$a['key']]['ultimoIntentoUTC']??'';
                $tb=$state['fuentes'][$b['key']]['ultimoIntentoUTC']??'';
                return strcmp($ta,$tb)?:strcmp($b['period'],$a['period']);
            });
            $queue[$area]=array_values($q);
        }
        $state['pendientes']=[];$results=[];$processed=0;
        while(array_filter($queue)){
            foreach($queue as $area=>&$items){
                if(!$items)continue;$s=array_shift($items);$id=$s['key'];
                if($processed>=8||microtime(true)-$started>360){$state['pendientes'][]=$id;continue;}
                $r=xuProcessSource($s,$token);
                $r['ultimoIntentoUTC']=hsNow();$state['fuentes'][$id]=$r;$results[$id]=$r;
                $processed++;hsWrite('unificado_estado.json',$state);
            }unset($items);
        }
        $state['finUTC']=hsNow();hsWrite('unificado_estado.json',$state);
        return ['estado'=>'QA_EJECUTADO','build'=>XU_BUILD,'catalogos'=>$state['catalogos'],
            'resultados'=>$results,'pendientes'=>$state['pendientes'],'segundos'=>round(microtime(true)-$started,2)];
    }catch(Throwable $e){return ['estado'=>'INCIDENCIA_GLOBAL','codigo'=>'TOKEN_O_EJECUCION_NO_CERTIFICADO'];}
    finally{flock($lock,LOCK_UN);fclose($lock);}
}

function xuProcessSource(array $s,string $token):array {
        $read=fn($id)=>hsRead('xu_'.$id.'.json');
        $publish=static fn($id,$data)=>hsWrite('xu_'.$id.'.json',$data);
        $meta=static function($s)use($token){
            $m=hsRemoteJson($s['drive'],'/items/'.rawurlencode($s['id']),$token);
            xuRequire(isset($m['file'])&&(!isset($s['parent'])||$s['parent']===''||($m['parentReference']['id']??null)===$s['parent']),'IDENTIDAD_ORIGEN_INVALIDA');
            return $m;
        };
        $dl=static function($s,$m)use($token){
            $copy=hsSnapshotDownload($s['drive'],$m,$token);
            if(!empty($copy['nuevaVersionPendiente'])||($copy['metodo']??'')!=='contenido_actual_guardado'){
                @unlink($copy['temporal']);throw new RuntimeException('VERSION_ACTUAL_NO_DISPONIBLE');
            }
            return $copy['temporal'];
        };
    return xuSync($s,$meta,$dl,'xuExtractWorkbook',$read,$publish);
}

function xuQaSummary(array $s):array {
    $cache=hsRead('xu_'.$s['key'].'.json');
    if(($cache['id']??null)!==$s['id']||($cache['schema']??null)!==$s['schema']||!is_array($cache['data']??null))
        return ['cacheDisponible'=>false];
    $d=$cache['data'];$out=['cacheDisponible'=>true,'verificadoUTC'=>$cache['verificadoUTC']??null];
    switch($s['area']){
        case 'ingresos':
            $out['control']=['mes'=>$d['mes']??null,'validado'=>$d['validado']??false,
                'registros'=>$d['registros']??null,'total'=>$d['total']??null,
                'totalCaratula'=>$d['totalCaratula']??null,'diferenciaCentavos'=>$d['diferenciaCentavos']??null,
                'metasCaratula'=>count($d['filasMetaCaratula']??[])];break;
        case 'egresos':
            foreach($d['meses']??[] as $month=>$entry){
                $a=$entry['auditoria']??[];
                $out['meses'][$month]=['validado'=>$a['validado']??false,'registros'=>$a['registros']??null,'totales'=>$a['totales']??null];
            }break;
        case 'ventas':
            foreach($d['auditoria']['meses']??[] as $month=>$a){
                $out['meses'][$month]=array_intersect_key($a,array_flip(['registros','ventasCentavos','semanasCentavos','diferenciaCentavos','uiVentasCentavos','metaDireccionCentavos','metaUiDireccionCentavos','metaCentavos','ventas2025Centavos','uiVentas2025Centavos']));
            }break;
        case 'contratos':
            foreach($d['auditoria']['porMes']??[] as $month=>$a)
                $out['meses'][$month]=array_intersect_key($a,array_flip(['candidatos','contratosUnicosNoRepetidos','filasRepetidasIgnoradas']));
            break;
        case 'marketing':
            foreach($d['marketing']??[] as $row)$out['meses'][$row['mes']]=array_intersect_key($row,array_flip(['fuente','estado','leadsGenerados','leadsEfectivos','numeroVentas','ventaTotalDigital','inversionTotalDigital','metaMinima','metaMaxima','conversionLeads','costoPorLead','costoPorVenta','roi']));
            foreach($d['marketingRedes']??[] as $row)$out['redes'][$row['mes']][$row['red']]=array_intersect_key($row,array_flip(['alcanceTotal','interacciones','seguidoresGanados','visualizaciones','tasaEngagement']));
            $out['incidencias']=$d['incidencias']??[];break;
    }
    return $out;
}
