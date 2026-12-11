<?php
declare(strict_types=1);
/* Read-only compatibility layer for the existing Dashboard finance readers.
 * Not an Excel reader, cache writer, scheduler or fallback to BI lists.
 */
const UQ_DIR='/home/juanpab1/bi-ingresos-privado/excel-unificado-qa';
const UQ_BUILD='20261211-qa-3';
const UQ_MOTOR_HASH='__MOTOR_HASH__';
function uqMonthKey(string $m):bool{return (bool)preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/D',$m);}
function uqYearKey(string $y):bool{return (bool)preg_match('/^20\d{2}$/D',$y);}
function uqOnly(array $a,array $keys):array{return array_intersect_key($a,array_flip($keys));}
function uqRead(string $name):array{
    if(!preg_match('/^(unificado_estado|xu_ingresos-20\d{2}-(0[1-9]|1[0-2])|xu_egresos-20\d{2}|xu_marketing-20\d{2}|xu_ventas-20\d{2}|xu_contratos-todo)\.json$/D',$name))throw new RuntimeException('ARCHIVO_NO_AUTORIZADO');
    $p=UQ_DIR.'/'.$name;
    if(is_link($p)||!is_file($p)||filesize($p)>64000000)return [];
    $a=json_decode((string)file_get_contents($p),true);
    return is_array($a)?$a:[];
}
function uqSources(array $s,string $area):array{
    $list=$s['catalogos'][$area]['fuentes']??[];$out=[];
    foreach($list as $key){
        if(!is_string($key)||!str_starts_with($key,$area.'-'))continue;
        $period=substr($key,strlen($area)+1);
        if($area==='contratos'?$period!=='todo':($area==='ingresos'?!uqMonthKey($period):!uqYearKey($period)))continue;
        $out[$key]=$period;
    }ksort($out);return $out;
}
function uqCache(array $s,string $area,string $key):?array{
    if(!isset(uqSources($s,$area)[$key]))return null;
    $c=uqRead('xu_'.$key.'.json');
    if(empty($c['id'])||empty($c['etag'])||!is_string($c['sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$c['sha256'])||($c['schema']??null)!==UQ_BUILD.'-'.$area||!is_array($c['data']??null)||empty($c['verificadoUTC']))return null;
    return $c;
}
function uqStatus(array $s,string $key,array $c):array {
    $status=$s['fuentes'][$key]['estado']??'PENDIENTE';
    $t=strtotime((string)($c['verificadoUTC']??''));
    $old=!in_array($status,['VALIDADO','SIN_CAMBIOS'],true)||$t===false||time()-$t>1200;
    return ['cacheDisponible'=>true,'estado'=>$old?'ultima_validada_con_actualizacion_pendiente':'validado','antigua'=>$old,'verificadoUTC'=>$c['verificadoUTC'],'generadoUTC'=>$c['verificadoUTC'],'excel'=>['etag'=>$c['etag'],'sha256'=>$c['sha256']]];
}
function uqIncomePayload(array $c,string $m):?array {
    $d=$c['data']??[];$rows=$d['movimientos']??null;
    if(($d['validado']??false)!==true||($d['mes']??null)!==$m||($d['diferenciaCentavos']??null)!==0||!is_array($rows)||count($rows)!==($d['registros']??null))return null;
    $a=uqOnly($d,['validado','mes','registros','total','totalCentavos','totalCaratula','diferenciaCentavos','porBanco','porCategoriaCentavos','porBancoCategoriaCentavos','errores','celdaControl']);
    return ['mes'=>$m,'auditoria'=>$a,'movimientos'=>$rows,'excel'=>['etag'=>$c['etag'],'sha256'=>$c['sha256']],'generadoUTC'=>$c['verificadoUTC'],'verificadoUTC'=>$c['verificadoUTC']];
}
function uqExpensePayload(array $c,string $m):?array{
    $d=$c['data']['meses'][$m]??null;
    $a=$d['auditoria']??[];$rows=$d['movimientos']??null;
    if(($d['mes']??null)!==$m||($a['validado']??false)!==true||!in_array($a['control']??null,['TABLA_COMPLETA_SIN_FILTROS','AUTOFILTRO_COMPLETO_SUM_CONCILIADO'],true)||!is_array($rows)||count($rows)!==($a['registros']??null)||empty($d['hashContenido']))return null;
    return ['mes'=>$m,'auditoria'=>uqOnly($a,['validado','registros','totales','totalesMicros','control','advertencias','errores','camposAusentes']),'movimientos'=>$rows,'hashContenido'=>$d['hashContenido'],'verificadoUTC'=>$c['verificadoUTC']];
}
function hsMetaDesdeFilas(iterable $filas, string $mes):array {
    $areas=['Panteon','Servicios CH','Servicios AF','Total Service'];
    $enTabla=false;$reales=null;$metas=null;$filaMeta=null;$advertencias=[];
    $normal=static function($valor):string {
        $valor=hsText($valor);
        return trim((string)preg_replace('/\s+/u',' ',strtr($valor,['Á'=>'A','É'=>'E','Í'=>'I','Ó'=>'O','Ú'=>'U'])));
    };
    foreach($filas as [$fila,$valores,$formulas]){
        if($fila>100)break;
        $etiqueta=$normal($valores[1]??'');
        if($etiqueta==='BANCOS'){
            $titulos=[];
            for($col=2;$col<=6;$col++)$titulos[]=$normal($valores[$col]??'');
            if($titulos===['PANTEON','SERVICIOS CH','SERVICIOS AF','TOTAL SERVICE','TOTAL']){
                $enTabla=true;$reales=null;$metas=null;
            }
            continue;
        }
        if(!$enTabla||!in_array($etiqueta,['INGRESO TOTAL','META'],true))continue;
        $cantidades=[];
        for($col=2;$col<=6;$col++){
            $valor=$valores[$col]??null;
            if(!is_numeric($valor)||trim((string)$valor)===''){
                throw new RuntimeException('La caratula tiene un valor de cobranza o meta invalido.');
            }
            $centavos=hsCents($valor);
            if($centavos<0)throw new RuntimeException('La caratula tiene un importe negativo en sus metas.');
            $cantidades[]=$centavos;
        }
        $sumatoriaAreas=array_sum(array_slice($cantidades,0,4));
        if($sumatoriaAreas!==$cantidades[4]){
            if($etiqueta==='INGRESO TOTAL'){
                throw new RuntimeException('Los reales de la caratula difieren de la suma por area.');
            }
            // Algunas caratulas historicas publican una meta TOTAL diferente de
            // la suma de las cuatro metas por area. Respetar el TOTAL original,
            // sin modificar ninguno de los valores y registrando la discrepancia.
            $advertencias[]=[
                'codigo'=>'META_TOTAL_DIFIERE_AREAS',
                'diferenciaCentavos'=>$cantidades[4]-$sumatoriaAreas,
                'totalCaratula'=>$cantidades[4]/100,
                'sumaAreas'=>$sumatoriaAreas/100
            ];
        }
        if($etiqueta==='INGRESO TOTAL')$reales=$cantidades;
        else{$metas=$cantidades;$filaMeta=$fila;}
        if($reales!==null&&$metas!==null)break;
    }
    if(!$enTabla||$reales===null||$metas===null||$metas[4]<=0){
        throw new RuntimeException('Faltan las cuatro metas o el total en la caratula.');
    }
    $registros=[];
    foreach($areas as $i=>$area){
        $registros[]=[
            'mes'=>$mes,'area'=>$area,'metaMensual'=>$metas[$i]/100,
            'realCaratula'=>$reales[$i]/100,'activo'=>true,
            'metaTotalCaratula'=>$metas[4]/100,
            'realTotalCaratula'=>$reales[4]/100,
            'fuenteOrigen'=>'excel_original_caratula'
        ];
    }
    return ['mes'=>$mes,'metas'=>$registros,'metaTotal'=>$metas[4]/100,
        'realTotal'=>$reales[4]/100,'filaMeta'=>$filaMeta,
        'advertencias'=>$advertencias];
}

function uqMetaPayload(array $c,string $m):array{
    $no=['mes'=>$m,'validado'=>false,'fuente'=>'EXCEL_ORIGINAL_CARATULA','biMetasCobranza'=>false,'motivo'=>'CARATULA_NO_VALIDADA'];
    if(uqIncomePayload($c,$m)===null||!is_array($c['data']['filasMetaCaratula']??null))return $no;
    try{
        $out=hsMetaDesdeFilas($c['data']['filasMetaCaratula'],$m);
        return $out+['validado'=>true,'estado'=>'validado','fuente'=>'EXCEL_ORIGINAL_CARATULA','biMetasCobranza'=>false,'excelSha256'=>$c['sha256'],'excelEtag'=>$c['etag'],'verificadoUTC'=>$c['verificadoUTC'],'mismoSnapshotIngresos'=>true];
    }catch(Throwable $e){return $no;}
}
// Read the existing unified cache; no BI list, workbook download or writer.
function uqMarketingPayload(array $c,string $year):array {
    $d=$c['data']??[];
    $base=['leadsGenerados','leadsEfectivos','numeroVentas','conversionLeads','ventaTotalDigital','inversionTotalDigital','costoPorLead','costoPorVenta','roi'];
    $common=['id','claveRegistro','anio','mes','nombreMes','fuente'];
    $out=[];$months=[];
    $spec=[
        'marketing'=>[$common,array_merge($base,['metaMinima','metaMaxima']),['estado'],null,[]],
        'marketingMedios'=>[$common,$base,['atribucion'],'medio',['GOOGLE','FACEBOOK/INSTAGRAM','TIKTOK','YOUTUBE/VIDEO']],
        'marketingRedes'=>[$common,['alcanceTotal','interacciones','seguidoresGanados','visualizaciones','tasaEngagement'],[],'red',['FACEBOOK/INSTAGRAM','TIKTOK']]
    ];
    foreach($spec as $type=>[$strings,$numeric,$extra,$group,$allowed]){
        $rows=$d[$type]??null;
        if(!is_array($rows)||count($rows)>48||($type==='marketing'&&!count($rows)))throw new RuntimeException('MARKETING_ESTRUCTURA_INVALIDA');
        $keys=[];$out[$type]=[];
        foreach($rows as $row){
            if(!is_array($row)||!is_string($row['mes']??null)||!uqMonthKey($row['mes'])||substr($row['mes'],0,4)!==$year||(string)($row['anio']??'')!==$year)throw new RuntimeException('MARKETING_PERIODO_INVALIDO');
            $key=$row['mes'];$g='';
            if($group!==null){
                $g=$row[$group]??null;
                if(!in_array($g,$allowed,true)||!isset($months[$key]))throw new RuntimeException('MARKETING_GRUPO_INVALIDO');
            }else $months[$key]=true;
            $unique=$key.'|'.$g;
            if(isset($keys[$unique]))throw new RuntimeException('MARKETING_DUPLICADO');
            $keys[$unique]=true;
            foreach($numeric as $field){
                if(!array_key_exists($field,$row)||($row[$field]!==null&&(!is_int($row[$field])&&!is_float($row[$field])||!is_finite((float)$row[$field]))))throw new RuntimeException('MARKETING_METRICA_INVALIDA');
            }
            if(!is_string($row['id']??null)||!is_string($row['fuente']??null))throw new RuntimeException('MARKETING_IDENTIDAD_INVALIDA');
            $out[$type][]=uqOnly($row,array_merge($strings,$numeric,$extra,$group===null?[]:[$group]));
        }
    }
    $out['incidencias']=[];
    foreach($d['incidencias']??[] as $i){
        if(is_array($i)&&isset($months[$i['mes']??''])&&is_string($i['codigo']??null)&&preg_match('/^[A-Z_]+$/D',$i['codigo']))$out['incidencias'][]=uqOnly($i,['mes','codigo','campo']);
    }
    return $out;
}
function uqMarketing(array $s):array {
    $out=['ok'=>true,'fuente'=>'EXCEL_UNIFICADO_MARKETING','biMarketing'=>false,'marketing'=>[],'marketingMedios'=>[],'marketingRedes'=>[],'incidencias'=>[],'archivos'=>[]];
    foreach(uqSources($s,'marketing') as $key=>$year){
        $c=uqCache($s,'marketing',$key);
        if($c===null)continue;
        $data=uqMarketingPayload($c,$year);
        foreach(['marketing','marketingMedios','marketingRedes','incidencias'] as $k)$out[$k]=array_merge($out[$k],$data[$k]);
        $out['archivos'][$year]=uqStatus($s,$key,$c);
    }
    if(!$out['archivos'])throw new RuntimeException('MARKETING_CACHE_NO_DISPONIBLE');
    return $out;
}
/* Aggregate-only commercial reconciliation. This is not activation of the sales reader. */
function uqCommercialPayload(array $c,string $year,bool $details=false):array {
    $d=$c['data']??[];$audit=$d['auditoria']??[];
    if(!is_array($d['registros']??null)||!is_array($audit['meses']??null)||!empty($audit['incidencias']))throw new RuntimeException('VENTAS_NO_CONCILIADAS');
    $by=[];$seen=[];
    foreach($d['registros'] as $r){
        $m=$r['mes']??null;$id=$r['id']??null;
        if(!is_string($m)||!uqMonthKey($m)||substr($m,0,4)!==$year||!is_string($id)||isset($seen[$id])||!is_numeric($r['montoVenta']??null))throw new RuntimeException('VENTA_REGISTRO_INVALIDO');
        $seen[$id]=true;
        if(!isset($by[$m]))$by[$m]=['count'=>0,'cents'=>0];
        $by[$m]['count']++;$by[$m]['cents']+=(int)round((float)$r['montoVenta']*100);
    }
    $fields=['registros','ventasCentavos','semanasCentavos','diferenciaCentavos','metaCentavos','metaDireccionCentavos','metaUiDireccionCentavos','uiVentasCentavos','ventas2025Centavos','uiVentas2025Centavos','referencia2025MesCompleto','asesoresSinMeta','metaDisponible'];
    $out=[];
    foreach($audit['meses'] as $m=>$r){
        if(!is_string($m)||!uqMonthKey($m)||substr($m,0,4)!==$year||!is_array($r)||!isset($by[$m])||$by[$m]['count']!==($r['registros']??null)||$by[$m]['cents']!==($r['ventasCentavos']??null))throw new RuntimeException('VENTAS_RESUMEN_NO_COINCIDE');
        foreach($fields as $field){
            if(in_array($field,['referencia2025MesCompleto','metaDisponible'],true))continue;
            if(isset($r[$field])&&!is_int($r[$field]))throw new RuntimeException('VENTAS_IMPORTE_INVALIDO');
        }
        $out[$m]=uqOnly($r,$fields);
        $ui=$audit['uiDetalle']['meses'][$m]??null;
        $out[$m]['uiDetalle']=is_array($ui)?uqOnly($ui,['registros','ventasCentavos','capillas','parque']):null;
    }
    if(count($out)!==count($by))throw new RuntimeException('VENTAS_MES_FALTANTE');
    ksort($out);
    $result=['meses'=>$out,'detalleUiDisponible'=>($audit['uiDetalle']['disponible']??false)===true,'listoParaActivar'=>false];
    if($details){
        $result['registros']=[];
        foreach($d['registros'] as $r){
            if(!is_string($r['asesor']??null)||trim($r['asesor'])===''||($r['tipoRegistro']??null)!=='Mensual'||!is_numeric($r['montoVenta']??null)||(float)$r['montoVenta']<0)throw new RuntimeException('ASESOR_NO_CERTIFICADO');
            foreach(['serviciosAf','serviciosCh','propiedades','nichos','tsTsc','totalUnidades'] as $f)
                if(!is_numeric($r[$f]??null)||!is_finite((float)$r[$f])||(float)$r[$f]<0)throw new RuntimeException('UNIDADES_NO_CERTIFICADAS');
            if(isset($r['metaMensual'])&&(!is_numeric($r['metaMensual'])||(float)$r['metaMensual']<0))throw new RuntimeException('META_ASESOR_INVALIDA');
            $result['registros'][]=uqOnly($r,['id','mes','asesor','tipoRegistro','montoVenta','metaMensual','serviciosAf','serviciosCh','propiedades','nichos','tsTsc','totalUnidades','hojaOrigen','filaOrigen'])+['fuenteOrigen'=>'excel_unificado_comercial'];
        }
    }
    return $result;
}
function uqContractAuditPayload(array $c,bool $details=false):array{
    $a=$c['data']['auditoria']??[];
    if(!is_array($a['porMes']??null))throw new RuntimeException('CONTRATOS_AUDITORIA_AUSENTE');
    $out=[];
    foreach($a['porMes'] as $m=>$r){
        if(!is_string($m)||!uqMonthKey($m)||!is_array($r))continue;
        $fields=['candidatos','contratosUnicosNoRepetidos','filasRepetidasIgnoradas','marcasCancelacion','importesSinValor'];
        foreach($fields as $f)if(isset($r[$f])&&(!is_int($r[$f])||$r[$f]<0))throw new RuntimeException('CONTRATOS_CONTROL_INVALIDO');
        if(!isset($r['candidatos']))throw new RuntimeException('CONTRATOS_CONTROL_AUSENTE');
        $out[$m]=uqOnly($r,$fields)+['contratosUnicosNoRepetidos'=>0,'filasRepetidasIgnoradas'=>0];
    }
    $result=['meses'=>$out,'listoParaActivar'=>false];
    if($details){
        // Only the exercise being migrated, and only the fields used by the authenticated contract table.
        if(!is_array($c['data']['registros']??null))throw new RuntimeException('CONTRATOS_DETALLE_AUSENTE');
        $records=[];$seen=[];$counts=[];
        foreach($c['data']['registros'] as $r){
            $m=$r['mes']??null;
            if(!is_string($m)||!uqMonthKey($m)||substr($m,0,4)!=='2026')continue;
            $id=$r['id']??null;
            if(!is_string($id)||isset($seen[$id])||!isset($out[$m])||($r['repeticionesOrigen']??null)!==1||!in_array($r['hojaOrigen']??null,['LOTES','CHURUBUSCO','AGUA FRIA'],true)||!is_string($r['numeroContrato']??null)||!is_string($r['fechaContrato']??null)||substr($r['fechaContrato'],0,7)!==$m)throw new RuntimeException('CONTRATO_DETALLE_INVALIDO');
            if(isset($r['importeContrato'])&&(!is_numeric($r['importeContrato'])||!is_finite((float)$r['importeContrato'])))throw new RuntimeException('CONTRATO_IMPORTE_INVALIDO');
            $seen[$id]=true;$counts[$m]=($counts[$m]??0)+1;
            $records[]=uqOnly($r,['id','mes','fechaContrato','numeroContrato','cliente','tipoServicio','claveProducto','descripcionProducto','hojaOrigen','importeContrato','estadoFuente','integridad','ventaVigenteConfirmada']);
        }
        foreach($out as $m=>$row)if(substr($m,0,4)==='2026'&&($counts[$m]??0)!==$row['contratosUnicosNoRepetidos'])throw new RuntimeException('CONTRATOS_DETALLE_NO_COINCIDE');
        $result['registros2026']=$records;
    }
    return $result;
}
function uqCommercial(array $s,bool $details=false):array{
    $out=['ok'=>true,'fuente'=>'EXCEL_UNIFICADO_CONCILIACION_COMERCIAL','ventas'=>[],'contratos'=>null,'archivos'=>[]];
    foreach(uqSources($s,'ventas') as $key=>$year){
        $c=uqCache($s,'ventas',$key);
        if($c===null)continue;
        $out['ventas'][$year]=uqCommercialPayload($c,$year,$details&&$year==='2026');
        $out['archivos'][$key]=uqStatus($s,$key,$c);
    }
    $key='contratos-todo';$c=uqCache($s,'contratos',$key);
    if($c!==null){
        $out['contratos']=uqContractAuditPayload($c,$details);
        $out['archivos'][$key]=uqStatus($s,$key,$c);
    }
    if(!$out['ventas'])throw new RuntimeException('VENTAS_CACHE_NO_DISPONIBLE');
    return $out;
}
function uqManifest(array $s,string $area):array{
    $months=[];$archives=[];$last=null;
    foreach(uqSources($s,$area) as $key=>$period){
        $c=uqCache($s,$area,$key);
        if($c===null){
            if($area==='ingresos')$months[$period]=['mes'=>$period,'estado'=>'no_disponible','cacheDisponible'=>false];
            else $archives[$period]=['estado'=>'no_disponible'];
            continue;
        }
        $st=uqStatus($s,$key,$c);
        if($area==='ingresos'){
            $d=uqIncomePayload($c,$period);
            $months[$period]=$d===null?['mes'=>$period,'estado'=>'no_disponible','cacheDisponible'=>false]:$st+['mes'=>$period,'auditoria'=>$d['auditoria']];
            unset($d);
        }else{
            $archives[$period]=['estado'=>$st['estado'],'verificadoUTC'=>$st['verificadoUTC']];
            foreach($c['data']['meses']??[] as $m=>$unused){
                if(!is_string($m)||!uqMonthKey($m)||substr($m,0,4)!==$period)continue;
                $d=uqExpensePayload($c,$m);
                $months[$m]=$d===null?['mes'=>$m,'estado'=>'no_disponible','cacheDisponible'=>false]:$st+['mes'=>$m,'auditoria'=>$d['auditoria'],'hashContenido'=>$d['hashContenido']];
                unset($d);
            }unset($unused);
        }
        if($last===null||strcmp($c['verificadoUTC'],$last)>0)$last=$c['verificadoUTC'];
        unset($c);
    }ksort($months);
    return ['build'=>UQ_BUILD.'-finance-ui','fuente'=>$area==='ingresos'?'EXCEL_ORIGINAL':'EXCEL_ORIGINAL_EGRESOS','biIngresos'=>false,'biEgresos'=>false,'puedeActualizar'=>false,'servidorUTC'=>gmdate('c'),'verificadoUTC'=>$last,'meses'=>$months,'archivos'=>$archives,'qa'=>true];
}
if(PHP_SAPI==='cli'){
    if(($argv[1]??'')!=='--test'||empty($argv[2]))exit(1);
    require $argv[2];
    $base=['id'=>'synthetic','etag'=>'A','sha256'=>str_repeat('a',64),'verificadoUTC'=>'2026-12-11T18:00:00+00:00'];
    $d=$base+['data'=>['validado'=>true,'mes'=>'2026-09','diferenciaCentavos'=>0,'registros'=>1,'totalCentavos'=>100,'total'=>1,'movimientos'=>[['mes'=>'2026-09','centavos'=>100]],'filasMetaCaratula'=>[[5,[1=>'BANCOS',2=>'Panteon',3=>'Servicios CH',4=>'Servicios AF',5=>'Total Service',6=>'TOTAL'],[]],[6,[1=>'INGRESO TOTAL',2=>1,3=>2,4=>3,5=>4,6=>10],[]],[7,[1=>'META',2=>2,3=>3,4=>4,5=>5,6=>14],[]]]]];
    if(uqIncomePayload($d,'2026-09')===null||uqIncomePayload($d,'2026-08')!==null)throw new RuntimeException('Prueba ingreso');
    $m=uqMetaPayload($d,'2026-09');if(empty($m['validado'])||$m['metaTotal']!==14||count($m['metas'])!==4||$m['excelEtag']!=='A')throw new RuntimeException('Prueba metas');
    $e=$base+['data'=>['meses'=>['2022-12'=>['mes'=>'2022-12','auditoria'=>['validado'=>true,'control'=>'AUTOFILTRO_COMPLETO_SUM_CONCILIADO','registros'=>1,'totalesMicros'=>['importe'=>1000000,'pagado'=>1000000,'porPagar'=>0]],'movimientos'=>[['mesHoja'=>'2022-12']],'hashContenido'=>'synthetic']]]];
    if(uqExpensePayload($e,'2022-12')===null||uqExpensePayload($e,'2022-11')!==null)throw new RuntimeException('Prueba egreso historico');
    if(uqMonthKey('../config')||uqYearKey('2026.php'))throw new RuntimeException('Prueba acceso');
    $mrow=['id'=>'Marketing|2026-12','claveRegistro'=>'Marketing|2026-12','anio'=>2026,'mes'=>'2026-12','nombreMes'=>'Diciembre','fuente'=>'Seguimiento Semanal','estado'=>'PARCIAL','metaMinima'=>2250000,'metaMaxima'=>3150000,'leadsGenerados'=>96,'leadsEfectivos'=>null,'numeroVentas'=>3,'conversionLeads'=>null,'ventaTotalDigital'=>128675,'inversionTotalDigital'=>32340.18,'costoPorLead'=>336.876875,'costoPorVenta'=>10780.06,'roi'=>3.9788];
    $fixture=['data'=>['marketing'=>[$mrow],'marketingMedios'=>[array_replace($mrow,['id'=>'medio','medio'=>'GOOGLE','ventaTotalDigital'=>null,'numeroVentas'=>null,'roi'=>null])],'marketingRedes'=>[['id'=>'red','anio'=>2026,'mes'=>'2026-12','nombreMes'=>'Diciembre','fuente'=>'Redes Sociales','red'=>'TIKTOK','alcanceTotal'=>null,'interacciones'=>null,'seguidoresGanados'=>null,'visualizaciones'=>0,'tasaEngagement'=>null]],'incidencias'=>[['mes'=>'2026-12','codigo'=>'DESGLOSE_VENTA_NO_CONCILIADO']]]];
    $m=uqMarketingPayload($fixture,'2026');
    if($m['marketing'][0]['ventaTotalDigital']!==128675||$m['marketingMedios'][0]['ventaTotalDigital']!==null||$m['marketingRedes'][0]['visualizaciones']!==0)throw new RuntimeException('MARKETING_PRUEBA_NULOS');
    $fixture['data']['marketing'][]=$mrow;
    try{uqMarketingPayload($fixture,'2026');throw new RuntimeException('MARKETING_DUPLICADO_NO_DETECTADO');}catch(RuntimeException $e){if($e->getMessage()!=='MARKETING_DUPLICADO')throw $e;}
    $sale=['data'=>['registros'=>[['id'=>'fixture','mes'=>'2026-12','montoVenta'=>3165793]],'auditoria'=>['meses'=>['2026-12'=>['registros'=>1,'ventasCentavos'=>316579300,'uiVentasCentavos'=>30663600,'metaDireccionCentavos'=>504961500,'metaUiDireccionCentavos'=>54216000]],'incidencias'=>[],'uiDetalle'=>['disponible'=>false]]]];
    $r=uqCommercialPayload($sale,'2026');
    if($r['meses']['2026-12']['ventasCentavos']!==316579300||$r['detalleUiDisponible']!==false||$r['listoParaActivar']!==false)throw new RuntimeException('VENTAS_PRUEBA_CONTROL');
    $bad=$sale;$bad['data']['registros'][]=$bad['data']['registros'][0];
    try{uqCommercialPayload($bad,'2026');throw new RuntimeException('VENTAS_DUPLICADO_NO_DETECTADO');}catch(RuntimeException $e){if($e->getMessage()!=='VENTA_REGISTRO_INVALIDO')throw $e;}
    $contract=['data'=>['auditoria'=>['porMes'=>['2026-12'=>['candidatos'=>20,'contratosUnicosNoRepetidos'=>20]]],'registros'=>[['cliente'=>'DATO_PRIVADO']]]];
    $r=uqContractAuditPayload($contract);
    if($r['meses']['2026-12']['filasRepetidasIgnoradas']!==0||$r['listoParaActivar']!==false||str_contains(json_encode($r),'DATO_PRIVADO'))throw new RuntimeException('CONTRATOS_PRUEBA_PRIVACIDAD');
    $sale['data']['registros'][0]+= ['asesor'=>'Asesor prueba','tipoRegistro'=>'Mensual','metaMensual'=>null,'serviciosAf'=>0,'serviciosCh'=>0,'propiedades'=>0,'nichos'=>0,'tsTsc'=>0,'totalUnidades'=>0];
    $v=uqCommercialPayload($sale,'2026',true);
    if(count($v['registros'])!==1||$v['registros'][0]['metaMensual']!==null||$v['registros'][0]['fuenteOrigen']!=='excel_unificado_comercial')throw new RuntimeException('VENTAS_ADAPTADOR_PRUEBA');
    $ct=['data'=>['auditoria'=>['porMes'=>['2026-12'=>['candidatos'=>1,'contratosUnicosNoRepetidos'=>1]]],'registros'=>[['id'=>'fixture1','mes'=>'2026-12','fechaContrato'=>'2026-12-03','numeroContrato'=>'AF-TEST-1','cliente'=>'Cliente sintético','hojaOrigen'=>'AGUA FRIA','repeticionesOrigen'=>1,'importeContrato'=>100,'ventaVigenteConfirmada'=>false,'campoPrivadoNoNecesario'=>'NO_ENVIAR']]]];
    $v=uqContractAuditPayload($ct,true);
    if(count($v['registros2026'])!==1||$v['registros2026'][0]['ventaVigenteConfirmada']!==false||str_contains(json_encode($v),'NO_ENVIAR'))throw new RuntimeException('CONTRATOS_ADAPTADOR_PRUEBA');
    $ct['data']['auditoria']['porMes']['2026-12']['contratosUnicosNoRepetidos']=2;
    try{uqContractAuditPayload($ct,true);throw new RuntimeException('CONTEO_NO_DETECTADO');}catch(RuntimeException $e){if($e->getMessage()!=='CONTRATOS_DETALLE_NO_COINCIDE')throw $e;}
    echo "OK: Finanzas, Marketing, ventas de Excel y detalle contractual validado sin afirmar vigencia.\n";exit;
}
require_once dirname(__DIR__).'/includes/bootstrap.php';
require_once dirname(__DIR__).'/includes/portal-access.php';
portal_require_authentication();
if(strtolower(trim((string)(portal_user()['email']??'')))!=='gabriel.guerra@juanpablo.com.mx'||!portal_user_can_tool('dashboard')){http_response_code(403);exit('QA restringida.');}
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');header('X-Content-Type-Options: nosniff');header('X-Robots-Tag: noindex, nofollow');
if(($_SERVER['REQUEST_METHOD']??'')!=='GET'){http_response_code(405);exit('{"error":"SOLO_LECTURA"}');}
session_write_close();
try{
    $motor=UQ_DIR.'/motor-excel.php';
    if(realpath(UQ_DIR)!==UQ_DIR||is_link($motor)||!is_file($motor)||!hash_equals(UQ_MOTOR_HASH,(string)hash_file('sha256',$motor)))throw new RuntimeException('MOTOR_QA_NO_CERTIFICADO');
    require_once $motor;
    $area=$_GET['area']??'';$mode=$_GET['modo']??'manifest';
    if(!in_array($area,['ingresos','egresos','marketing','comercial'],true)||!is_string($mode))throw new RuntimeException('AREA_INVALIDA');
    $s=uqRead('unificado_estado.json');
    if($area==='comercial'){
        if(!in_array($mode,['conciliacion','integracion'],true))throw new RuntimeException('COMERCIAL_MODO_INVALIDO');
        $out=uqCommercial($s,$mode==='integracion');
    }elseif($area==='marketing'){
        if($mode!=='datos')throw new RuntimeException('MARKETING_MODO_INVALIDO');
        $out=uqMarketing($s);
    }elseif($mode==='manifest')$out=uqManifest($s,$area);
    elseif($mode==='detalle'){
        $m=$_GET['mes']??'';if(!is_string($m)||!uqMonthKey($m))throw new RuntimeException('MES_INVALIDO');
        $key=$area.'-'.($area==='ingresos'?$m:substr($m,0,4));$c=uqCache($s,$area,$key);
        $out=$c===null?null:($area==='ingresos'?uqIncomePayload($c,$m):uqExpensePayload($c,$m));
        if($out===null){http_response_code(409);$out=['mes'=>$m,'estado'=>'no_disponible','mensaje'=>'Información no disponible'];}
    }elseif($mode==='metas'&&$area==='ingresos'){
        $raw=$_GET['meses']??'';if(!is_string($raw))throw new RuntimeException('MESES_INVALIDOS');
        $list=array_values(array_unique(explode(',',$raw)));
        if(count($list)<1||count($list)>3)throw new RuntimeException('MESES_INVALIDOS');
        $months=[];foreach($list as $m){
            if(!uqMonthKey($m))throw new RuntimeException('MES_INVALIDO');
            $c=uqCache($s,'ingresos','ingresos-'.$m);
            $months[$m]=$c===null?['mes'=>$m,'validado'=>false,'motivo'=>'CACHE_NO_DISPONIBLE']:uqMetaPayload($c,$m);
            unset($c);
        }$out=['ok'=>true,'fuente'=>'EXCEL_ORIGINAL_CARATULA','biMetasCobranza'=>false,'meses'=>$months];
    }else{http_response_code(405);$out=['error'=>'SOLO_LECTURA'];}
    echo json_encode($out,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
}catch(Throwable $e){http_response_code(409);echo json_encode(['error'=>'DATOS_QA_NO_DISPONIBLES']);}
