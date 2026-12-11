<?php
declare(strict_types=1);

/*
 * Motor Excel comun - candidato QA; sin despliegue ni cambios al cron vigente.
 * Entradas: filas XLSX originales por hoja, indices de fila 1-based,
 * indices de columna 0-based. El transporte y la escritura se inyectan.
 * Ningun secreto, ruta de servidor o registro real debe estar en GitHub.
 */
function xuRequire(bool $condition, string $code): void {
    if (!$condition) throw new RuntimeException($code);
}
function xuLabel(mixed $value): string {
    return strtoupper(preg_replace('/\s+/', ' ', trim((string)$value)));
}
function xuNumber(mixed $value): ?float {
    if ($value === null || $value === '' || $value === '-') return null;
    xuRequire(is_numeric($value) && is_finite((float)$value), 'CELDA_NUMERICA_INVALIDA');
    return (float)$value;
}
function xuCents(mixed $value): ?int {
    $n = xuNumber($value);
    if ($n === null) return null;
    xuRequire(abs($n) < 1e12, 'IMPORTE_FUERA_DE_RANGO');
    return (int)round($n * 100, 0, PHP_ROUND_HALF_UP);
}
function xuCount(mixed $value): ?int {
    $n = xuNumber($value);
    if ($n === null) return null;
    xuRequire($n >= 0 && $n <= 1e9 && floor($n) === $n, 'CONTEO_INVALIDO');
    return (int)$n;
}
function xuRatio(int|float|null $a, int|float|null $b): ?float {
    return $a !== null && $b !== null && $b > 0 ? $a / $b : null;
}
function xuSumKnown(array $values): ?int {
    $known = array_values(array_filter($values, fn($v) => $v !== null));
    return $known ? array_sum($known) : null;
}
function xuKey(int $year, int $month): string {
    xuRequire($year >= 2000 && $year <= 2099 && $month >= 1 && $month <= 12, 'PERIODO_INVALIDO');
    return sprintf('%04d-%02d', $year, $month);
}
function xuMonths(): array {
    return ['Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre'];
}
/* Una matriz mensual y un libro semanal son esquemas declarativos reutilizables.
 * Se validan etiquetas y encabezados antes de interpretar celdas. */
function xuMatrix(array $rows, array $headerRows, array $fields, int $month): array {
    foreach ($headerRows as $r) {
        xuRequire(xuLabel($rows[$r][0] ?? '') === 'CONCEPTO', 'ENCABEZADO_CONCEPTO_INVALIDO');
        foreach (xuMonths() as $i => $name)
            xuRequire(xuLabel($rows[$r][$i + 1] ?? '') === xuLabel($name), 'ENCABEZADO_MES_INVALIDO');
    }
    $out = [];
    foreach ($fields as $key => [$row,$label,$kind]) {
        xuRequire(xuLabel($rows[$row][0] ?? '') === xuLabel($label), 'ETIQUETA_ORIGEN_INVALIDA');
        $out[$key] = $kind === 'money' ? xuCents($rows[$row][$month] ?? null) : xuCount($rows[$row][$month] ?? null);
    }
    return $out;
}
function xuLedger(array $rows, array $columns, array $headers, int $month): ?array {
    foreach ($headers as $col => $label)
        xuRequire(xuLabel($rows[4][$col] ?? '') === xuLabel($label), 'ENCABEZADO_SEMANAL_INVALIDO');
    $name = xuLabel(xuMonths()[$month - 1]);
    $seen = []; $totals = []; $control = null; $complete = 0;
    foreach ($rows as $row => $cells) {
        $label = xuLabel($cells[0] ?? '');
        if ($label === 'TOTAL '.$name) {
            xuRequire($control === null, 'TOTAL_DUPLICADO');
            $control = $cells;
            continue;
        }
        if ($label !== $name) continue;
        $week = xuLabel($cells[1] ?? '');
        xuRequire((bool)preg_match('/^S[1-6]$/D', $week) && !isset($seen[$week]), 'SEMANA_DUPLICADA_O_INVALIDA');
        $seen[$week] = true;
        $entry = [];
        foreach ($columns as $key => [$col,$kind])
            $entry[$key] = $kind === 'money' ? xuCents($cells[$col] ?? null) : xuCount($cells[$col] ?? null);
        if (count(array_filter($entry, fn($v) => $v !== null)) === 0) continue;
        $complete++;
        foreach ($entry as $key => $v) $totals[$key][] = $v;
    }
    if (!$seen || $complete === 0) return null;
    xuRequire($control !== null, 'TOTAL_SEMANAL_AUSENTE');
    $out = [];
    foreach ($columns as $key => [$col,$kind]) {
        $sum = xuSumKnown($totals[$key] ?? []);
        $check = $kind === 'money' ? xuCents($control[$col] ?? null) : xuCount($control[$col] ?? null);
        // SUM of entirely empty inputs yields zero, but cannot certify a captured zero.
        if ($sum === null) {
            xuRequire($check === null || $check === 0, 'TOTAL_SIN_FILAS_ORIGEN');
        } else {
            xuRequire($sum === $check, 'TOTAL_SEMANAL_NO_CONCILIADO');
        }
        $out[$key] = $sum;
    }
    return ['data'=>$out,'weeks'=>$complete,'expectedWeeks'=>count($seen)];
}
function xuKpis(array $data): array {
    $leads = $data['leadsGenerados']; $effective = $data['leadsEfectivos'];
    $sales = $data['numeroVentas']; $value = $data['venta']; $cost = $data['inversion'];
    return ['leadsGenerados'=>$leads,'leadsEfectivos'=>$effective,'numeroVentas'=>$sales,
        'conversionLeads'=>xuRatio($effective,$leads),
        'ventaTotalDigital'=>$value === null ? null : $value/100,
        'inversionTotalDigital'=>$cost === null ? null : $cost/100,
        'costoPorLead'=>($r=xuRatio($cost,$leads))===null?null:$r/100,
        'costoPorVenta'=>($r=xuRatio($cost,$sales))===null?null:$r/100,
        'roi'=>xuRatio($value,$cost)];
}
/* Schema QA for the original Marketing workbook. No BI sheets or Office Script.
 * For historic nonzero discrepancies retain the monthly source and flag the
 * competing weekly value. A missing/zero monthly record can be recovered from
 * reconciled weekly capture; no source workbook is edited. */
function xuMarketing(array $sheets, int $year, string $cutoff): array {
    $base = $sheets['Datos Base '.$year] ?? null;
    $weekly = $sheets['Seguimiento Semanal'] ?? null;
    $social = $sheets['Redes Sociales'] ?? null;
    xuRequire(is_array($base) && is_array($weekly) && is_array($social), 'HOJAS_MARKETING_AUSENTES');
    xuRequire((bool)preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/D',$cutoff),'CORTE_INVALIDO');
    $baseFields = [
        'leadsGenerados'=>[6,'Leads generados (total, todos los medios)','count'],
        'leadsEfectivos'=>[7,'Leads efectivos (total)','count'],
        'numeroVentas'=>[9,'No. de servicios/ventas concretadas','count'],
        'venta'=>[10,'Valor de venta digital ($, Valor de venta MKT/RRSS)','money'],
        'inversion'=>[19,'TOTAL INVERSIÓN DIGITAL','money'],
        'invGoogle'=>[14,'Google Ads','money'],'invFacebook'=>[15,'Facebook','money'],
        'invInstagram'=>[16,'Instagram','money'],'invTikTok'=>[17,'TikTok','money'],
        'ventaGoogle'=>[23,'Venta Google','money'],'ventaFacebook'=>[24,'Venta Facebook/Formulario','money'],
        'ventaInstagram'=>[25,'Venta Instagram','money'],'ventaTikTok'=>[26,'Venta TikTok','money'],
        'ventaYouTube'=>[27,'Venta YouTube/Video','money'],
        'metaMin'=>[33,'Meta digital mínima (25% de venta total)','money'],
        'metaMax'=>[34,'Meta digital máxima (35% de venta total)','money']
    ];
    $cols = ['leadsGenerados'=>[4,'count'],'leadsEfectivos'=>[5,'count'],'numeroVentas'=>[7,'count'],
        'ventaGoogle'=>[8,'money'],'ventaFacebook'=>[9,'money'],'ventaInstagram'=>[10,'money'],
        'ventaTikTok'=>[11,'money'],'venta'=>[12,'money'],'invGoogle'=>[13,'money'],
        'invFacebook'=>[14,'money'],'invInstagram'=>[15,'money'],'invTikTok'=>[16,'money'],'inversion'=>[17,'money']];
    $headers = [0=>'Mes',1=>'Semana',4=>'Leads generados',5=>'Leads efectivos',7=>'No. ventas concretadas',
        8=>'Venta Google ($)',9=>'Venta Facebook/ Formulario ($)',10=>'Venta Instagram ($)',
        11=>'Venta TikTok ($)',12=>'Valor venta digital total ($)',13=>'Inversión Google Ads ($)',
        14=>'Inversión Facebook ($)',15=>'Inversión Instagram ($)',16=>'Inversión TikTok ($)',17=>'Total Inversión ($)'];
    $socialFields = ['alcanceTotal'=>[6,'Alcance (cuentas combinadas FB+IG)','count'],
        'interacciones'=>[30,'Interacciones totales FB+IG','count'],
        'seguidoresGanados'=>[16,'Total crecimiento neto FB+IG','count'],
        'visualizaciones'=>[10,'Visualizaciones totales FB+IG','count'],
        'tiktokViews'=>[35,'Visualizaciones TikTok (cuenta)','count']];
    $out = ['marketing'=>[],'marketingMedios'=>[],'marketingRedes'=>[],'incidencias'=>[]];
    foreach (xuMonths() as $i => $name) {
        $month = $i + 1; $key = xuKey($year,$month);
        if ($key > $cutoff) continue;
        $monthly = xuMatrix($base,[5,13,22,31],$baseFields,$month);
        $w = xuLedger($weekly,$cols,$headers,$month);
        $data = $monthly; $source = 'Datos Base '.$year;
        $core = ['leadsGenerados','leadsEfectivos','numeroVentas','venta'];
        $baseHas = count(array_filter($core,fn($k)=>($monthly[$k]??0)>0)) > 0;
        if ($w !== null) {
            if (!$baseHas) {
                // Weekly inputs are the capture sheet. Prefer them to a disconnected summary.
                $data = array_replace($monthly,$w['data']);
                $source = 'Seguimiento Semanal';
            } else {
                foreach (array_keys($cols) as $field) {
                    if (($w['data'][$field]??null) !== null && $w['data'][$field] !== ($monthly[$field]??null))
                        $out['incidencias'][] = ['mes'=>$key,'campo'=>$field,'codigo'=>'ORIGEN_MENSUAL_SEMANAL_DIFIERE'];
                }
            }
        }
        if (!$baseHas && $w === null) foreach ($core as $field) $data[$field] = null;
        $id = 'Marketing|'.$key;
        $row = ['id'=>$id,'claveRegistro'=>$id,'anio'=>$year,'mes'=>$key,'nombreMes'=>$name,
            'fuente'=>$source,'estado'=>$key===$cutoff?'PARCIAL':(!$baseHas && $w===null?'SIN_CAPTURA':'CAPTURA_DISPONIBLE'),
            'metaMinima'=>$data['metaMin']===null?null:$data['metaMin']/100,
            'metaMaxima'=>$data['metaMax']===null?null:$data['metaMax']/100] + xuKpis($data);
        $out['marketing'][] = $row;
        $media = [
            'GOOGLE'=>[$data['invGoogle'],$data['ventaGoogle']],
            'FACEBOOK/INSTAGRAM'=>[xuSumKnown([$data['invFacebook'],$data['invInstagram']]),
                xuSumKnown([$data['ventaFacebook'],$data['ventaInstagram']])],
            'TIKTOK'=>[$data['invTikTok'],$data['ventaTikTok']],
            'YOUTUBE/VIDEO'=>[xuCents($base[18][$month]??null),$data['ventaYouTube']]
        ];
        $allSalesKnown = count(array_filter($media,fn($m)=>$m[1]!==null))===count($media);
        $sumSales = xuSumKnown(array_column($media,1));
        // Never attribute the digital total to a medium merely because it is missing.
        // A missing platform sale remains unknown; estimated lead counts are labelled.
        foreach ($media as $medium => [$cost,$value]) {
            if ($source==='Seguimiento Semanal' && !$allSalesKnown && $value===0) $value=null;
            $weight=xuRatio($cost,$data['inversion']);
            $salesWeight=$allSalesKnown && $sumSales===$data['venta'] ? xuRatio($value,$data['venta']) : null;
            $estimated = ['leadsGenerados'=>$weight===null||$data['leadsGenerados']===null?null:$data['leadsGenerados']*$weight,
                'leadsEfectivos'=>$weight===null||$data['leadsEfectivos']===null?null:$data['leadsEfectivos']*$weight,
                'numeroVentas'=>$salesWeight===null||$data['numeroVentas']===null?null:$data['numeroVentas']*$salesWeight,
                'venta'=>$value,'inversion'=>$cost];
            $mid='MarketingMedio|'.$key.'|'.$medium;
            $out['marketingMedios'][]=['id'=>$mid,'claveRegistro'=>$mid,'anio'=>$year,'mes'=>$key,'nombreMes'=>$name,
                'medio'=>$medium,'fuente'=>$source,'atribucion'=>'ESTIMADA_POR_INVERSION_Y_VENTA']+xuKpis($estimated);
        }
        $r=xuMatrix($social,[5,13,27,34],$socialFields,$month);
        $views=$r['tiktokViews'];unset($r['tiktokViews']);
        if (!array_filter($r,fn($v)=>$v!==null&&$v!==0)) $r=array_fill_keys(array_keys($r),null);
        $red='MarketingRed|'.$key.'|FACEBOOK-INSTAGRAM';
        $out['marketingRedes'][]=['id'=>$red,'claveRegistro'=>$red,'anio'=>$year,'mes'=>$key,'nombreMes'=>$name,
            'red'=>'FACEBOOK/INSTAGRAM','fuente'=>'Redes Sociales','tasaEngagement'=>xuRatio($r['interacciones'],$r['alcanceTotal'])]+$r;
        $red='MarketingRed|'.$key.'|TIKTOK';
        $out['marketingRedes'][]=['id'=>$red,'claveRegistro'=>$red,'anio'=>$year,'mes'=>$key,'nombreMes'=>$name,
            'red'=>'TIKTOK','fuente'=>'Redes Sociales (parcial)','alcanceTotal'=>null,'interacciones'=>null,
            'seguidoresGanados'=>null,'visualizaciones'=>$views===0?null:$views,'tasaEngagement'=>null];
    }
    return $out;
}

/* Common synchronization transaction. All sources use the same identity,
 * eTag verification, temp-file lifecycle and atomic publication protocol.
 * Source-specific rules are callback/config entries, never extra cron jobs.
 * Production adapters and permissions must be validated before enabling.
 */
function xuSync(array $source, callable $metadata, callable $download, callable $extract,
    callable $readCache, callable $publish): array {
    $id=(string)($source['key']??'');
    xuRequire((bool)preg_match('/^[a-z][a-z0-9_-]{0,63}$/D',$id),'FUENTE_INVALIDA');
    $old=$readCache($id);$temp=null;
    try {
        $before=$metadata($source);
        xuRequire(!empty($before['id']) && !empty($before['eTag']) && ($before['name']??null)===($source['name']??null),'ORIGEN_NO_VALIDADO');
        if (($old['id']??null)===$before['id'] && ($old['etag']??null)===$before['eTag']
            && ($old['schema']??null)===($source['schema']??null) && ($old['cutoff']??null)===($source['cutoff']??null)
            && isset($old['data'])) return ['estado'=>'SIN_CAMBIOS','fuente'=>$id];
        $temp=$download($source,$before);
        xuRequire(is_string($temp)&&is_file($temp)&&filesize($temp)>0,'DESCARGA_INCOMPLETA');
        $data=$extract($temp,$source);
        xuRequire(is_array($data)&&count($data)>0,'EXTRACCION_NO_VALIDADA');
        $after=$metadata($source);
        xuRequire(($after['id']??null)===$before['id'] && ($after['eTag']??null)===$before['eTag']
            && ($after['name']??null)===$before['name'],'ETAG_CAMBIADO');
        $publish($id,['id'=>$before['id'],'etag'=>$before['eTag'],'schema'=>$source['schema']??null,
            'cutoff'=>$source['cutoff']??null,'sha256'=>hash_file('sha256',$temp),'verificadoUTC'=>gmdate('c'),'data'=>$data]);
        return ['estado'=>'VALIDADO','fuente'=>$id];
    } catch (Throwable $e) {
        // Do not log raw exceptions, source content or credentials to a public runner.
        return ['estado'=>'INCIDENCIA','fuente'=>$id,'cacheAnterior'=>isset($old['data'])];
    } finally {
        if (is_string($temp)&&is_file($temp)) @unlink($temp);
    }
}
