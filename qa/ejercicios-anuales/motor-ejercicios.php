<?php
declare(strict_types=1);
/* Preparación de ejercicios nuevos. No sustituye los motores ni caches actuales.
   Solo se incluye desde un proceso CLI autorizado o endpoint admin autenticado. */
if(PHP_SAPI!=='cli'&&realpath((string)($_SERVER['SCRIPT_FILENAME']??''))===__FILE__){http_response_code(404);exit;}
const JJP_ANUAL_BUILD='20261210-ejercicios-2027-1';
const JJP_ANUAL_MIN_YEAR=2027;
const JJP_ANUAL_MESES=['ENERO','FEBRERO','MARZO','ABRIL','MAYO','JUNIO','JULIO','AGOSTO','SEPTIEMBRE','OCTUBRE','NOVIEMBRE','DICIEMBRE'];
const JJP_ANUAL_ING_DRIVE='b!EAWNGReAT02APufy0uQPFnDnY1ILcuZGv2EfFdV9rplPAV4rL4C_QoZl8LbKac5c';
const JJP_ANUAL_EG_DRIVE='b!pHgaPmk0u0eem993tNXPdXDnY1ILcuZGv2EfFdV9rplPAV4rL4C_QoZl8LbKac5c';
const JJP_ANUAL_VE_DRIVE='b!tzGM-V4TiUKbUyHUBBu214AiW7yUyvxPnueBG9lB85Wh0Tv-5FAnQqSNjE7rlEJv';
const JJP_ANUAL_EG_ANCHOR='01RNEUMM5KTKQB3IT6ZRCKPSD3ZUN7ICFV';
const JJP_ANUAL_VE_ANCHOR='01ZBUZ3OT6NWPAZOQW5BDZ77XXJW7IQXPD';
const JJP_ANUAL_CONTRATOS='01E77UG3RSCUNOWXES7JGJHWKPBVXHOAE2';

function jaFecha():DateTimeImmutable{return new DateTimeImmutable('now',new DateTimeZone('America/Monterrey'));}
function jaYear(int $year):void{
    if($year<JJP_ANUAL_MIN_YEAR||$year>2099)throw new InvalidArgumentException('Ejercicio fuera de alcance.');
}
function jaPage(array $data):array{
    if(!isset($data['value'])||!is_array($data['value'])||!empty($data['@odata.nextLink']))
        throw new RuntimeException('CATALOGO_INCOMPLETO');
    return $data['value'];
}
/* Misma carpeta que el libro de 2026, sin conceder permisos ni buscar fuera. */
function jaLibros(string $drive,string $anchor,string $anchorName,string $prefix,callable $get):array{
    $a=$get($drive,'/items/'.rawurlencode($anchor).'?%24select=id,name,parentReference');
    $parent=$a['parentReference']['id']??null;
    if(($a['id']??null)!==$anchor||($a['name']??null)!==$anchorName||
       ($a['parentReference']['driveId']??null)!==$drive||!is_string($parent)||$parent==='')
        throw new RuntimeException('CARPETA_NO_VALIDADA');
    $list=jaPage($get($drive,'/items/'.rawurlencode($parent).'/children?%24top=200'));
    $out=[];
    foreach($list as $item){
        if(!isset($item['file'])||!is_array($item['file']))continue;
        if(!preg_match('/^'.preg_quote($prefix,'/').' (20\d{2})\.xlsx$/iD',(string)($item['name']??''),$m))continue;
        $year=(int)$m[1];if($year<2024)continue;
        $id=$item['id']??null;
        if(!is_string($id)||$id===''||isset($out[$year]))throw new RuntimeException('LIBRO_ANUAL_DUPLICADO_O_INVALIDO');
        $out[$year]=['drive'=>$drive,'parent'=>$parent,'id'=>$id,'name'=>$item['name']];
    }
    if(($out[2026]['id']??null)!==$anchor)throw new RuntimeException('ANCLA_2026_NO_LOCALIZADA');
    ksort($out,SORT_NUMERIC);return $out;
}
function jaIngresos(callable $get):array{
    $folders=jaPage($get(JJP_ANUAL_ING_DRIVE,'/root:/'.rawurlencode('2. Reportes').':/children?%24top=200'));
    $out=[];
    foreach($folders as $f){
        if(!isset($f['folder'])||!preg_match('/^20\d{2}$/D',(string)($f['name']??'')))continue;
        $year=(int)$f['name'];if($year<2024)continue;
        if(empty($f['id'])||isset($out[$year]))throw new RuntimeException('CARPETA_ANUAL_DUPLICADA_O_INVALIDA');
        $months=[];
        foreach(jaPage($get(JJP_ANUAL_ING_DRIVE,'/items/'.rawurlencode($f['id']).'/children?%24top=200')) as $file){
            if(!isset($file['file']))continue;
            foreach(JJP_ANUAL_MESES as $i=>$label){
                if(($file['name']??null)!==$label.' '.$year.'.xlsx')continue;
                $m=sprintf('%04d-%02d',$year,$i+1);
                if(empty($file['id'])||isset($months[$m]))throw new RuntimeException('MES_INGRESOS_DUPLICADO_O_INVALIDO');
                $months[$m]=$file['name'];
            }
        }
        $out[$year]=['carpeta'=>(string)$year,'meses'=>$months];
    }
    if(!isset($out[2026]))throw new RuntimeException('CARPETA_2026_NO_LOCALIZADA');
    ksort($out,SORT_NUMERIC);return $out;
}
function jaCatalogo(callable $get):array{
    $out=[];
    $checks=[
        'ingresos'=>fn()=>jaIngresos($get),
        'egresos'=>fn()=>jaLibros(JJP_ANUAL_EG_DRIVE,JJP_ANUAL_EG_ANCHOR,'RELACION DE PAGOS 2026.xlsx','RELACION DE PAGOS',$get),
        'ventas'=>fn()=>jaLibros(JJP_ANUAL_VE_DRIVE,JJP_ANUAL_VE_ANCHOR,'Ventas 2026.xlsx','Ventas',$get)
    ];
    foreach($checks as $k=>$fn){
        try{$out[$k]=['catalogoValidado'=>true,'anios'=>$fn()];}
        catch(Throwable $e){$out[$k]=['catalogoValidado'=>false,'anios'=>[],'error'=>'NO_SE_PUDO_CERTIFICAR_CATALOGO'];}
    }
    return $out;
}
/* Núcleo anual: exactamente las hojas originales del modelo 2026.
   A:G: asesor/semanas/total, H/I: servicios, J/P detalle, V subtotal, W total.
   No se presume la estructura de presupuestos, ni se copia ninguna meta de 2026.
   Sólo se admiten metas ancladas explícitamente al ejercicio nuevo. */
function jaMetas(ZipArchive $zip,array $ss,int $year,array $sheets):array{
    if(!in_array('METAS',$sheets,true))return [];
    $out=[];$current=null;$duplicates=[];
    foreach(hsRows($zip,'METAS',$ss) as [$rn,$v,$f]){
        $a=veNorm($v[0]??'');$d=hsDate($v[0]??null);
        if($d!==null&&substr($d,8,2)==='01'){
            $current=substr($d,0,4)===(string)$year?substr($d,0,7):null;continue;
        }
        if(preg_match('/^('.implode('|',JJP_ANUAL_MESES).')\s+(20\d{2})$/D',$a,$m)){
            $current=(int)$m[2]===$year?sprintf('%04d-%02d',$year,array_search($m[1],JJP_ANUAL_MESES,true)+1):null;continue;
        }
        if(in_array($a,JJP_ANUAL_MESES,true)){$current=null;continue;}
        if(!$current||$a===''||in_array($a,['MASTER','ELITE','SENIOR','JUNIOR','PRINCIPIANTE','ASESOR','TOTAL'],true))continue;
        $key=veClaveAsesor($a);$value=veImporteContrato($v[2]??null);
        if($key===''||$value===null||$value<0)continue;
        if(isset($out[$current][$key])||isset($duplicates[$current][$key])){
            unset($out[$current][$key]);$duplicates[$current][$key]=true;continue;
        }
        $out[$current][$key]=$value;
    }
    return $out;
}
function jaAuditVentas(string $file,int $year,string $asOf):array{
    jaYear($year);
    if(!preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/D',$asOf))throw new InvalidArgumentException('Corte inválido.');
    $z=new ZipArchive();if($z->open($file,ZipArchive::CHECKCONS)!==true)throw new RuntimeException('XLSX_NO_INTEGRO');
    try{
        $sheets=veSheetNames($z);$ss=readStrings($z);$goals=jaMetas($z,$ss,$year,$sheets);
        $months=[];$sales=[];
        foreach(JJP_ANUAL_MESES as $i=>$name){
            $key=sprintf('%04d-%02d',$year,$i+1);
            $matching=array_values(array_filter($sheets,fn($s)=>in_array(veNorm($s),[$name,$name.' '.$year],true)));
            $status=['cacheDisponible'=>false,'estado'=>'PENDIENTE_ARCHIVO_O_CAPTURA'];
            if($key>$asOf){$months[$key]=$status+['motivo'=>'MES_FUTURO'];continue;}
            if(count($matching)!==1){$months[$key]=$status+['motivo'=>count($matching)>1?'HOJAS_DUPLICADAS':'HOJA_AUSENTE'];continue;}
            $rows=[];$keys=[];$sum=0;$weeks=0;$summary=false;$header=false;$categories=false;$diff=0;
            try{
                foreach(hsRows($z,$matching[0],$ss) as [$rn,$v,$form]){
                    if($rn===2){
                        if(veNorm($v[0]??'')!=='ASESOR'||veNorm($v[6]??'')!=='MONTO TOTAL'||
                           veNorm($v[7]??'')!=='SERVICIOS'||veNorm($v[20]??'')!=='SERVICIOS'||
                           !in_array(veNorm($v[21]??''),['TS Y TSC','PROPIEDADES'],true)||
                           veNorm($v[22]??'')!=='TOTAL X ASESOR')
                            throw new RuntimeException('ESTRUCTURA_MENSUAL_NO_VALIDADA');
                        $header=true;continue;
                    }
                    if($rn===3){
                        if(veNorm($v[7]??'')!=='AF'||veNorm($v[8]??'')!=='CH'||
                           !in_array(veNorm($v[9]??''),['JARDIN','JARDÍN','UI','PROPIEDAD'],true)||
                           veNorm($v[15]??'')!=='NICHO')
                            throw new RuntimeException('CATEGORIAS_MENSUALES_NO_VALIDADAS');
                        $categories=true;continue;
                    }
                    if($rn<4)continue;
                    $label=trim((string)($v[0]??''));$upper=veNorm($label);$g=veImporteContrato($v[6]??null);
                    if($upper==='TOTAL'||($upper===''&&$g!==null&&$rows&&$g===$sum)){
                        if(!$header||!$categories||$g===null||$g!==$sum)throw new RuntimeException('TOTAL_MENSUAL_NO_CONCILIADO');
                        $summary=true;break;
                    }
                    if(in_array($upper,['YA CON DEPOSITO','SOLICITUDES FIRMADAS'],true))break;
                    if($upper==='')continue;
                    $advisor=veClaveAsesor($label);
                    if($g===null||$g<0||$advisor===''||isset($keys[$advisor]))throw new RuntimeException('ASESOR_O_IMPORTE_INVALIDO');
                    $keys[$advisor]=true;$week=0;
                    for($c=1;$c<=5;$c++){
                        if(trim((string)($v[$c]??''))==='')continue;
                        $part=veImporteContrato($v[$c]);if($part===null)throw new RuntimeException('SEMANA_INVALIDA');$week+=$part;
                    }
                    $meta=$goals[$key][$advisor]??null;
                    $rows[]=['id'=>'VENTAS_XLSX|'.hash('sha256',$key.'|'.$advisor),'mes'=>$key,'fecha'=>$key.'-01',
                       'fechaExactaDisponible'=>false,'asesor'=>$label,'fuente'=>'Ventas '.$year,'fuenteOrigen'=>'excel_original_ventas',
                       'tipoRegistro'=>'Mensual','montoVenta'=>$g/100,'metaMensual'=>$meta===null?null:$meta/100,
                       'serviciosAf'=>veNumeroUnidades($v[7]??null),'serviciosCh'=>veNumeroUnidades($v[8]??null),
                       'propiedades'=>veNumeroUnidades($v[9]??null),'nichos'=>veNumeroUnidades($v[15]??null),
                       'tsTsc'=>veNumeroUnidades($v[21]??null),'totalUnidades'=>veNumeroUnidades($v[22]??null),
                       'hojaOrigen'=>$matching[0],'filaOrigen'=>$rn];
                    $sum+=$g;$weeks+=$week;if($g!==$week)$diff++;
                }
                if(!$summary||!$rows)throw new RuntimeException('MES_SIN_CONTROL_VALIDADO');
                // Una plantilla recién creada con ceros no acredita ausencia real de ventas.
                if($sum===0){$months[$key]=$status+['motivo'=>'CERO_SIN_CAPTURA_CONFIRMADA'];continue;}
                $months[$key]=['cacheDisponible'=>true,'estado'=>'VALIDADO','auditoria'=>[
                    'validado'=>true,'registros'=>count($rows),'ventasCentavos'=>$sum,'semanasCentavos'=>$weeks,
                    'diferenciaCentavos'=>$sum-$weeks,'semanasConciliadas'=>$sum===$weeks,
                    'asesoresConDiferenciaSemanal'=>$diff],
                    'metaDisponible'=>isset($goals[$key]),'metaCentavos'=>isset($goals[$key])?array_sum($goals[$key]):null,
                    'metaDireccionCentavos'=>null,'metaUiDireccionCentavos'=>null,'uiVentasCentavos'=>null,
                    'presupuestoDireccionEstado'=>'PENDIENTE_VALIDAR_ESTRUCTURA_2027'];
                array_push($sales,...$rows);
            }catch(Throwable $e){$months[$key]=['cacheDisponible'=>false,'estado'=>'INCIDENCIA','motivo'=>'MES_NO_SUPERO_AUDITORIA'];}
        }
        return ['meses'=>$months,'ventas'=>$sales];
    }finally{$z->close();}
}
function jaMeta(array $src,string $token):array{
    $m=hsRemoteJson($src['drive'],'/items/'.rawurlencode($src['id']),$token);
    if(($m['id']??null)!==$src['id']||($m['name']??null)!==$src['name']||
       empty($m['eTag'])||isset($src['parent'])&&($m['parentReference']['id']??null)!==$src['parent'])
        throw new RuntimeException('IDENTIDAD_ORIGEN_NO_VALIDADA');
    return $m;
}
function jaSnapshotName(int $year):string{jaYear($year);return 'ventas_anual_qa_'.$year.'.json';}
function jaStateName(int $year):string{jaYear($year);return 'ventas_anual_qa_estado_'.$year.'.json';}
/* Procesa un año por vez. Reusa las funciones privadas de Graph y contratos.
   El estado separado impide que un intento fallido destruya 2026 o el último snapshot.
   Sólo publica un snapshot nuevo después de acreditar ambas versiones. */
function jaProcess(int $year,array $src,string $token,string $asOf):array{
    jaYear($year);$stateName=jaStateName($year);$file=jaSnapshotName($year);
    $old=hsRead($file);$prev=hsRead($stateName);
    $contracts=['drive'=>JJP_ANUAL_ING_DRIVE,'id'=>JJP_ANUAL_CONTRATOS,'name'=>'CONTRATOS.xlsx'];
    $sources=['comercial'=>$src,'contratos'=>$contracts];$meta=[];$downloads=[];
    try{
        foreach($sources as $k=>$s)$meta[$k]=jaMeta($s,$token);
        $same=($old['build']??null)===JJP_ANUAL_BUILD&&($old['anio']??null)===$year&&($old['corte']??null)===$asOf&&
            !empty($old['version'])&&($prev['version']??null)===$old['version'];
        foreach($sources as $k=>$s)$same=$same&&($old['fuentes'][$k]['etag']??null)===$meta[$k]['eTag']&&
            ($old['fuentes'][$k]['id']??null)===$s['id'];
        if($same){
            $status=['estado'=>'SIN_CAMBIOS','anio'=>$year,'version'=>$old['version'],'verificadoUTC'=>hsNow()];
            hsWrite($stateName,$status);return $status;
        }
        foreach($sources as $k=>$s){
            $downloads[$k]=hsSnapshotDownload($s['drive'],$meta[$k],$token);
            if(!empty($downloads[$k]['nuevaVersionPendiente'])||
               ($downloads[$k]['metodo']??'')!=='contenido_actual_guardado')throw new RuntimeException('VERSION_NO_ACTUAL');
        }
        $audit=jaAuditVentas($downloads['comercial']['temporal'],$year,$asOf);
        $c=veProcesarContratosOriginales($downloads['contratos']['temporal'],(string)$year,true);
        $contractsRows=[];
        foreach($c['registros'] as $r){
            $m=(string)($r['mes']??'');
            if(!str_starts_with($m,$year.'-')||empty($audit['meses'][$m]['cacheDisponible']))continue;
            $r['fuenteOrigen']='excel_original_contratos';$r['tipoRegistro']='Transaccion';
            $contractsRows[]=$r;
        }
        $sourcesInfo=[];
        foreach($sources as $k=>$s){
            $after=jaMeta($s,$token);
            if($after['eTag']!==$meta[$k]['eTag'])throw new RuntimeException('ETAG_CAMBIADO');
            $sourcesInfo[$k]=['id'=>$s['id'],'etag'=>$meta[$k]['eTag'],'sha256'=>$downloads[$k]['sha256']];
        }
        foreach($audit['meses'] as $m=>&$stats){
            if(!$stats['cacheDisponible'])continue;
            $n=count(array_filter($contractsRows,fn($r)=>$r['mes']===$m));
            $expected=$c['auditoria']['porMes'][$m]['contratosUnicosNoRepetidos']??0;
            if($n!==$expected)throw new RuntimeException('CONTRATOS_NO_CONCILIADOS');
            $stats['contratosUnicosNoRepetidos']=$n;
        }unset($stats);
        $version=hash('sha256',json_encode([JJP_ANUAL_BUILD,$year,$asOf,$sourcesInfo],JSON_THROW_ON_ERROR));
        // Si un mes previamente válido desaparece, no reemplazar la última versión.
        foreach($old['meses']??[] as $m=>$stats){
            if(!empty($stats['cacheDisponible'])&&empty($audit['meses'][$m]['cacheDisponible']))
                throw new RuntimeException('MES_ANTERIORMENTE_VALIDADO_PERDIDO');
        }
        $snapshot=['build'=>JJP_ANUAL_BUILD,'anio'=>$year,'corte'=>$asOf,'version'=>$version,'fuentes'=>$sourcesInfo,
            'generadoUTC'=>hsNow(),'meses'=>$audit['meses'],'ventas'=>$audit['ventas'],'contratos'=>$contractsRows,
            'fuenteProductivaSinCambios'=>true];
        hsWrite($file,$snapshot);
        $status=['estado'=>'AUDITADO','anio'=>$year,'version'=>$version,'verificadoUTC'=>hsNow()];
        hsWrite($stateName,$status);return $status;
    }catch(Throwable $e){
        $status=['estado'=>'INCIDENCIA','anio'=>$year,'version'=>$old['version']??null,
            'ultimoIntentoUTC'=>hsNow(),'verificadoUTC'=>$prev['verificadoUTC']??null,'error'=>'LECTURA_ANUAL_NO_CERTIFICADA'];
        hsWrite($stateName,$status);return $status;
    }finally{foreach($downloads as $d)if(isset($d['temporal']))@unlink($d['temporal']);}
}
function jaRun():array{
    @set_time_limit(180);
    $lock=fopen(HS_DIR.'/ventas_anual_qa.lock','c');
    if(!$lock||!flock($lock,LOCK_EX|LOCK_NB))return ['estado'=>'OCUPADO'];
    try{
        $now=jaFecha();$year=(int)$now->format('Y');$asOf=$now->format('Y-m');$token=hsToken();
        $get=fn($d,$p)=>hsRemoteJson($d,$p,$token);
        $books=jaLibros(JJP_ANUAL_VE_DRIVE,JJP_ANUAL_VE_ANCHOR,'Ventas 2026.xlsx','Ventas',$get);
        $ready=array_filter(array_keys($books),fn($y)=>$y>=JJP_ANUAL_MIN_YEAR&&$y<=$year);
        // No lee plantillas futuras antes de enero; prioriza año actual,
        // alternando años anteriores por última comprobación.
        usort($ready,function($a,$b)use($year){
            $ta=hsRead(jaStateName($a))['verificadoUTC']??'';
            $tb=hsRead(jaStateName($b))['verificadoUTC']??'';
            return strcmp($ta,$tb)?:($b<=>$a);
        });
        if(!$ready)return ['estado'=>'PENDIENTE_NUEVO_EJERCICIO','ejercicioActual'=>$year,'archivosDetectados'=>array_keys($books)];
        $y=$ready[0];return jaProcess($y,$books[$y],$token,min($asOf,sprintf('%04d-12',$y)));
    }catch(Throwable $e){return ['estado'=>'INCIDENCIA_CATALOGO','error'=>'NO_SE_PUDO_CERTIFICAR_CATALOGO_VENTAS'];}
    finally{flock($lock,LOCK_UN);fclose($lock);}
}

/** Read-only QA API. Historical years keep separate freshness and status. */
function jaReadValidated(int $year):array{
    jaYear($year);
    $s=hsRead(jaStateName($year));$data=hsRead(jaSnapshotName($year));
    $stamp=strtotime((string)($s['verificadoUTC']??''));
    $now=jaFecha();$active=(int)$now->format('Y')===$year||
        (int)$now->modify('-1 month')->format('Y')===$year;
    $ttl=$active?1800:86400;
    if(!in_array($s['estado']??null,['AUDITADO','SIN_CAMBIOS'],true)||$stamp===false||
       $stamp>time()||time()-$stamp>$ttl||
       ($data['build']??null)!==JJP_ANUAL_BUILD||($data['anio']??null)!==$year||
       !is_string($data['version']??null)||!preg_match('/^[a-f0-9]{64}$/D',$data['version'])||
       ($s['version']??null)!==$data['version']||!is_array($data['meses']??null))
        throw new RuntimeException('EJERCICIO_SIN_SNAPSHOT_VALIDADO_O_VENCIDO');
    return [$s,$data];
}
function jaManifest(int $year):array{
    jaYear($year);
    try{[$s,$data]=jaReadValidated($year);}
    catch(RuntimeException $e){
        return ['validado'=>false,'anio'=>$year,'build'=>JJP_ANUAL_BUILD,
            'fuente'=>'EXCEL_ORIGINAL_VENTAS','biVentas'=>false,'soloLectura'=>true,
            'estado'=>'PENDIENTE_O_INCIDENCIA','meses'=>[]];
    }
    return ['validado'=>true,'anio'=>$year,'build'=>JJP_ANUAL_BUILD,'version'=>$data['version'],
        'verificadoUTC'=>$s['verificadoUTC'],'fuente'=>'EXCEL_ORIGINAL_VENTAS',
        'biVentas'=>false,'soloLectura'=>true,'meses'=>$data['meses']];
}
function jaDetail(string $month):array{
    if(!preg_match('/^(20\d{2})-(0[1-9]|1[0-2])$/D',$month,$m))throw new InvalidArgumentException('MES_INVALIDO');
    [$s,$d]=jaReadValidated((int)$m[1]);$stats=$d['meses'][$month]??[];
    if(empty($stats['cacheDisponible'])||empty($stats['auditoria']['validado']))throw new RuntimeException('MES_NO_VALIDADO');
    $sales=array_values(array_filter($d['ventas']??[],fn($r)=>($r['mes']??null)===$month));
    $contracts=array_values(array_filter($d['contratos']??[],fn($r)=>($r['mes']??null)===$month));
    $seen=[];$amount=0;
    foreach($sales as $r){
        $id=$r['id']??'';$v=$r['montoVenta']??null;
        if(!$id||isset($seen[$id])||!is_numeric($v)||$v<0||($r['fuente']??null)!=='Ventas '.$m[1])
            throw new RuntimeException('REGISTRO_NO_VALIDADO');
        $seen[$id]=true;$amount+=(int)round($v*100);
    }
    foreach($contracts as $r){
        $id=$r['id']??'';
        if(!$id||isset($seen[$id])||($r['aportaTotalComercial']??null)!==false||
           !array_key_exists('montoVenta',$r)||$r['montoVenta']!==null||
           !array_key_exists('total',$r)||$r['total']!==null)
            throw new RuntimeException('CONTRATO_NO_VALIDADO');
        $seen[$id]=true;
    }
    if(count($sales)!==($stats['auditoria']['registros']??null)||
       $amount!==($stats['auditoria']['ventasCentavos']??null)||
       count($contracts)!==($stats['contratosUnicosNoRepetidos']??null))
        throw new RuntimeException('DETALLE_NO_CONCILIADO');
    // Same allowlist as the current authenticated sales view, no raw XLSX.
    $keys=array_flip(['id','mes','fecha','fechaContrato','fuente','fuenteOrigen','tipoRegistro',
        'hojaOrigen','numeroContrato','referencia','cliente','tipoServicio','estadoFuente',
        'importeContrato','montoVenta','total','aportaTotalComercial','ventaVigenteConfirmada','integridad']);
    $contracts=array_map(fn($r)=>array_intersect_key($r,$keys),$contracts);
    return ['validado'=>true,'mes'=>$month,'version'=>$d['version'],'fuente'=>'EXCEL_ORIGINAL_VENTAS',
        'auditoria'=>$stats['auditoria'],'contratosUnicosNoRepetidos'=>count($contracts),
        'noSumarContratos'=>true,'ventas'=>$sales,'contratos'=>$contracts];
}
