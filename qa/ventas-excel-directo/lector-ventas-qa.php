<?php
declare(strict_types=1);
/**
 * QA exclusivamente de lectura de las hojas originales de ventas y contratos.
 * No altera BI_Ventas, el dashboard, permisos, cron, ni los libros.
 * Usa el lector XLSX y cliente Graph ya auditados de ingresos_engine.php.
 * Las salidas de auditoria son agregadas, sin nombres o numeros de contratos.
 */
const VE_QA_BUILD = '20261210-ventas-originales-qa-1';
const VE_MONTHS = ['ENERO','FEBRERO','MARZO','ABRIL','MAYO','JUNIO','JULIO','AGOSTO','SEPTIEMBRE','OCTUBRE','NOVIEMBRE','DICIEMBRE'];

function veText($value):string {
    return strtr(mb_strtoupper(trim(str_replace("\xc2\xa0",' ',(string)$value)),'UTF-8'),
        ['Á'=>'A','É'=>'E','Í'=>'I','Ó'=>'O','Ú'=>'U','Ü'=>'U']);
}
function veContractKey($value):string {
    $s=preg_replace('/\s*-\s*/u','-',veText($value));
    $s=preg_replace('/\s+/u',' ',$s);
    // Solo la variante comprobada del sufijo Agua Fria, sin eliminar
    // delimitadores internos ni ceros, ni aplicar coincidencias parciales.
    return preg_replace('/(\d)[ -]+AF$/D','$1AF',$s);
}
function veRef($value):string { return veText($value); }
function veMode($value):?string {
    return match(veText($value)) {
        'UI','USO INMEDIATO'=>'UI',
        'PREVISION'=>'Previsión',
        default=>null
    };
}
function veMonth($value):?string {
    $s=veText($value);
    if(preg_match('/^2026-(0[1-9]|1[0-2])$/D',$s)) return $s;
    if($s==='SETIEMBRE')$s='SEPTIEMBRE';
    $i=array_search($s,VE_MONTHS,true);
    return $i===false?null:sprintf('2026-%02d',$i+1);
}
function veInteger($value):?int {
    $s=trim((string)$value);
    if(!preg_match('/^[0-9]+(?:\.0+)?$/D',$s))return null;
    return (int)$s;
}
function veDate(array $v,int $start):?string {
    if(veInteger($v[$start+2]??null)!==2026)return null;
    $m=veMonth($v[$start+1]??null);$d=veInteger($v[$start]??null);
    if(!$m||$d===null||!checkdate((int)substr($m,5,2),$d,2026))return null;
    return $m.sprintf('-%02d',$d);
}
function veMoney($value):?int {
    if($value===null||trim((string)$value)==='')return null;
    // Límite de seguridad para que el conversor de centavos no desborde.
    if(!is_numeric($value)||!is_finite((float)$value)||abs((float)$value)>1e12)return null;
    try{return hsCents($value);}catch(Throwable $e){return null;}
}
function veBlankMoney($value):?int {
    return $value===null||trim((string)$value)===''?0:veMoney($value);
}
function veBucket(array &$b,string $month,string $source):void {
    if(!isset($b[$month][$source]))$b[$month][$source]=['registros'=>0,'centavos'=>0];
}
function veAdd(array &$b,string $month,string $source,int $cents):void {
    veBucket($b,$month,$source);$b[$month][$source]['registros']++;$b[$month][$source]['centavos']+=$cents;
}
function veIssue(array &$issues,string $month,string $source,string $code):void {
    $issues[$month][$source][$code]=($issues[$month][$source][$code]??0)+1;
}
function veAux(callable $read,string $source):array {
    $head=null;$totals=[];$keys=[];$sourceKeys=[];$issues=[];
    $need=['Mes','Tipo_Registro','Fuente','Clave_Registro','Monto_Venta','Hoja_Origen','Fila_Origen'];
    if($source==='CONTRATOS')$need=array_merge($need,['Numero_Contrato','Referencia','Total_Contrato']);
    foreach($read('DASHBOARD') as [$rn,$v,$f]){
        if($rn===1){
            $head=[];foreach($v as $i=>$label){$label=trim((string)$label);if($label==='')continue;
                if(isset($head[$label]))throw new RuntimeException('Encabezado duplicado en DASHBOARD.');
                $head[$label]=$i;}
            foreach($need as $label)if(!isset($head[$label]))throw new RuntimeException('Encabezado requerido ausente.');
            continue;
        }
        if(!$head)throw new RuntimeException('Encabezado DASHBOARD ausente.');
        $get=static fn(string $k)=>isset($head[$k])?($v[$head[$k]]??null):null;
        $kind=veText($get('Tipo_Registro'));
        if($kind==='')continue;
        $month=veMonth($get('Mes'));$sheet=veText($get('Hoja_Origen'));
        if(!$month){veIssue($issues,'SIN_MES',$source,'mes_invalido');continue;}
        $expected=$source==='CONTRATOS'?['TRANSACCION']:['MENSUAL','SEMANAL'];
        if(veText($get('Fuente'))!==$source||!in_array($kind,$expected,true)){
            veIssue($issues,$month,$source,'fuente_o_tipo_invalido');continue;
        }
        $amount=veMoney($get('Monto_Venta'));if($amount===null){veIssue($issues,$month,$source,'monto_invalido');continue;}
        $unique=trim((string)$get('Clave_Registro'));
        if($unique===''){veIssue($issues,$month,$source,'clave_ausente');continue;}
        if(isset($sourceKeys[$unique]))veIssue($issues,$month,$source,'clave_duplicada');
        $sourceKeys[$unique]=true;
        veAdd($totals,$month,$source==='CONTRATOS'?$sheet:$kind,$amount);
        if($source==='CONTRATOS'){
            $key=$sheet.'|'.veContractKey($get('Numero_Contrato')).'|'.veRef($get('Referencia'));
            $keys[$key][]=['mes'=>$month,'centavos'=>$amount,'fila'=>veInteger($get('Fila_Origen'))];
            $total=veMoney($get('Total_Contrato'));
            if($total===null||$total!==$amount)veIssue($issues,$month,$sheet,'total_contrato_distinto');
        }
    }
    if(!$head)throw new RuntimeException('Hoja DASHBOARD sin encabezados.');
    ksort($totals);
    return ['periodos'=>$totals,'claves'=>$keys,'incidencias'=>$issues];
}

function veAuditContracts(callable $read):array {
    $aux=veAux($read,'CONTRATOS');$raw=[];$issues=$aux['incidencias'];$rawKeys=[];$match=[];$explicit=0;
    $layouts=['LOTES'=>[26],'CHURUBUSCO'=>[28],'AGUA FRIA'=>[26,28]];
    foreach($layouts as $sheet=>$starts){
        foreach($read($sheet) as [$rn,$v,$f]){
            $code=veContractKey($v[1]??null);
            $valid=[];$candidates=[];
            foreach($starts as $c){
                if(veInteger($v[$c+2]??null)!==2026)continue;
                $m=veMonth($v[$c+1]??null);
                if(!$m)continue;
                $candidates[]=$m;
                if($d=veDate($v,$c))$valid[]=$d;
            }
            if(!$candidates)continue;
            $month=$candidates[0];
            if(count($valid)!==1||count(array_unique($candidates))!==1){
                if($code!=='')veIssue($issues,$month,$sheet,'fecha_ausente_invalida_o_ambigua');
                continue;
            }
            $month=substr($valid[0],0,7);
            if($code===''){veIssue($issues,$month,$sheet,'contrato_ausente');continue;}
            $ref=veRef($v[2]??null);
            if($ref==='')veIssue($issues,$month,$sheet,'referencia_ausente');
            $amount=veMoney($v[25]??null);
            if($amount===null){veIssue($issues,$month,$sheet,'monto_invalido');continue;}
            if($amount<=0)veIssue($issues,$month,$sheet,'monto_no_positivo');
            $key=$sheet.'|'.$code.'|'.$ref;
            if(isset($rawKeys[$key]))veIssue($issues,$month,$sheet,'clave_original_duplicada');
            $row=['mes'=>$month,'centavos'=>$amount,'fila'=>$rn];
            $rawKeys[$key][]=$row;veAdd($raw,$month,$sheet,$amount);
            // Conteo informativo: no inferir modalidad por cobro, sustituto o fallecido.
            // No se publica ninguna clasificacion basada en celdas sin encabezado.
            foreach($v as $value)if(veMode($value)!==null){$explicit++;break;}
        }
    }
    foreach($rawKeys as $key=>$rows){
        foreach($rows as $row){
            [$sheet]=explode('|',$key,2);$m=$row['mes'];
            if(!isset($aux['claves'][$key])){
                veIssue($issues,$m,$sheet,'original_ausente_en_auxiliar');continue;
            }
            $candidates=array_values(array_filter($aux['claves'][$key],static fn($x)=>$x['mes']===$m&&$x['centavos']===$row['centavos']));
            if(!$candidates){veIssue($issues,$m,$sheet,'mes_o_importe_diferente');continue;}
            veAdd($match,$m,$sheet,$row['centavos']);
            if(!array_filter($candidates,static fn($x)=>$x['fila']===$row['fila']))
                veIssue($issues,$m,$sheet,'fila_origen_desactualizada');
        }
    }
    foreach($aux['claves'] as $key=>$rows)if(!isset($rawKeys[$key]))
        foreach($rows as $row){[$sheet]=explode('|',$key,2);veIssue($issues,$row['mes'],$sheet,'auxiliar_ausente_en_original');}
    ksort($raw);ksort($issues);ksort($match);
    return ['originales'=>$raw,'auxiliar'=>$aux['periodos'],'coincidencias_mes_importe'=>$match,
        'filas_con_etiqueta_modalidad_sin_validar_columna'=>$explicit,'incidencias'=>$issues,
        'listo_para_corte'=>false];
}
function veAuditMonthly(iterable $rows):array {
    $all=[];$header=null;$controls=[];
    foreach($rows as [$rn,$v,$f]){
        if($rn>100)break;
        $all[$rn]=$v;
        if(veText($v[0]??null)==='ASESOR'&&veText($v[6]??null)==='MONTO TOTAL')$header=$rn;
        $formula=trim((string)($f[6]??''));
        if(preg_match('/^=?SUM\(\$?G\$?(\d+):\$?G\$?(\d+)\)$/iD',$formula,$m)){
            $controls[]=[$rn,(int)$m[1],(int)$m[2]];
        }
    }
    if($header===null)throw new RuntimeException('Encabezado mensual no reconocido.');
    $valid=array_values(array_filter($controls,static fn($c)=>$c[1]===$header+2&&$c[2]===$c[0]-1));
    if(count($valid)!==1)throw new RuntimeException('Control SUM de importe mensual no inequívoco.');
    [$rn,$first,$last]=$valid[0];
    $control=veMoney($all[$rn][6]??null);
    if($control===null)throw new RuntimeException('Control mensual sin valor guardado.');
    if(veText($all[$header+1][7]??null)!=='AF'||veText($all[$header+1][8]??null)!=='CH')
        throw new RuntimeException('Columnas AF/CH no reconocidas.');
    $sum=0;$weekly=0;$positive=0;$missing=0;$bad=0;$columns=array_fill_keys(range(7,19),0);
    for($i=$first;$i<=$last;$i++){
        $v=$all[$i]??[];$total=veBlankMoney($v[6]??null);
        if($total===null){$bad++;continue;}
        $sum+=$total;if($total>0)$positive++;
        $hasUnits=false;
        foreach(range(1,5) as $c){$n=veBlankMoney($v[$c]??null);if($n===null)$bad++;else $weekly+=$n;}
        foreach(range(7,19) as $c){
            $value=$v[$c]??null;
            if($value===null||trim(str_replace("\xc2\xa0",' ',(string)$value))==='')continue;
            $n=veInteger($value);
            if($n===null){$bad++;continue;}
            $columns[$c]+=$n;if($n>0)$hasUnits=true;
        }
        if($total>0&&!$hasUnits)$missing++;
    }
    $units=[];foreach($columns as $c=>$n)$units[indexToLetter($c)]=['etiqueta'=>veText($all[$header+1][$c]??null),'unidades'=>$n];
    return ['control_centavos'=>$control,'suma_filas_centavos'=>$sum,'semanas_centavos'=>$weekly,
        'diferencia_control_centavos'=>$sum-$control,'diferencia_semanas_centavos'=>$weekly-$sum,
        'filas_con_venta'=>$positive,'filas_con_venta_sin_unidades'=>$missing,'celdas_invalidas'=>$bad,
        'unidades_por_columna_original'=>$units];
}
function veAuditSales(callable $read):array {
    $aux=veAux($read,'VENTAS 2026');$months=[];$issues=$aux['incidencias'];
    foreach(VE_MONTHS as $i=>$name){
        $month=sprintf('2026-%02d',$i+1);
        try{
            $r=veAuditMonthly($read($name));
            $monthly=$aux['periodos'][$month]['MENSUAL']['centavos']??null;
            $weekly=$aux['periodos'][$month]['SEMANAL']['centavos']??null;
            $r['auxiliar_mensual_centavos']=$monthly;
            $r['auxiliar_semanal_centavos']=$weekly;
            $r['diferencia_auxiliar_mensual_centavos']=$monthly===null?null:$monthly-$r['control_centavos'];
            $r['diferencia_auxiliar_semanal_centavos']=$weekly===null?null:$weekly-$r['semanas_centavos'];
            $months[$month]=$r;
            foreach(['diferencia_control_centavos','diferencia_semanas_centavos','diferencia_auxiliar_mensual_centavos','diferencia_auxiliar_semanal_centavos','celdas_invalidas','filas_con_venta_sin_unidades'] as $key)
                if($r[$key]!==0)veIssue($issues,$month,$name,$key);
        }catch(Throwable $e){veIssue($issues,$month,$name,'lectura_o_control_no_validado');}
    }
    $ui=[];
    foreach($read('UI') as [$rn,$v,$f]){
        $month=veMonth($v[2]??null);if(!$month)continue;
        $amount=veMoney($v[6]??null);$units=veInteger($v[5]??null);$goal=veMoney($v[7]??null);
        if($amount===null||$units===null||$goal===null||isset($ui[$month])){
            veIssue($issues,$month,'UI','control_ui_invalido_o_duplicado');continue;
        }
        $ui[$month]=['centavos'=>$amount,'servicios'=>$units,'proyeccion_centavos'=>$goal];
    }
    // Metas de proyección NO son las metas operativas vigentes del dashboard.
    // Se conservan como controles separados, sin activar ningún cambio.
    $budget=[];
    foreach($read('PPTO PREVISIÓN 2026') as [$rn,$v,$f]){
        if(veText($v[0]??null)!=='VENTA PROYECTADA')continue;
        foreach(VE_MONTHS as $i=>$name)$budget[sprintf('2026-%02d',$i+1)]=veMoney($v[$i+1]??null);
    }
    return ['hojas_mensuales'=>$months,'auxiliar'=>$aux['periodos'],'ui_control_comercial'=>$ui,
        'proyeccion_prevision_centavos'=>$budget,'incidencias'=>$issues,'listo_para_corte'=>false];
}
function veAuditWorkbook(string $file,string $source):array {
    $zip=new ZipArchive();
    if($zip->open($file,ZipArchive::CHECKCONS)!==true)throw new RuntimeException('XLSX no íntegro.');
    try{
        $ss=readStrings($zip);
        $read=static fn(string $sheet)=>hsRows($zip,$sheet,$ss);
        return match($source){'VENTAS 2026'=>veAuditSales($read),'CONTRATOS'=>veAuditContracts($read),
            default=>throw new RuntimeException('Fuente no autorizada.')};
    }finally{$zip->close();}
}
function veAuditRemote(array $spec,string $token):array {
    $path='/items/'.rawurlencode($spec['id']);
    $meta=hsRemoteJson($spec['drive'],$path,$token);
    if(($meta['id']??'')!==$spec['id']||($meta['name']??'')!==$spec['name']||
       empty($meta['eTag'])||!is_numeric($meta['size']??null)||empty($meta['file']))
        throw new RuntimeException('Identidad de origen no confirmada.');
    $snapshot=hsSnapshotDownload($spec['drive'],$meta,$token);$temp=$snapshot['temporal'];
    try{
        if(!empty($snapshot['nuevaVersionPendiente'])||($snapshot['metodo']??'')!=='contenido_actual_guardado')
            throw new RuntimeException('Version actual no confirmada; no auditar copia alternativa.');
        $audit=veAuditWorkbook($temp,$spec['source']);
        $after=hsRemoteJson($spec['drive'],$path.'?%24select=id,name,size,eTag,lastModifiedDateTime',$token);
        if(($after['id']??null)!==$meta['id']||($after['eTag']??null)!==$meta['eTag']||
           (int)($after['size']??0)!==(int)$meta['size'])
            throw new RuntimeException('Excel cambiado durante lectura; descartar auditoria.');
        return ['nombre'=>$spec['name'],'modificacionUTC'=>$meta['lastModifiedDateTime']??null,
            'eTag'=>$meta['eTag'],'sha256'=>$snapshot['sha256'],'auditoria'=>$audit];
    }finally{if(is_file($temp))@unlink($temp);}
}
