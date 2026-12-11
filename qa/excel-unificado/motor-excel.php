<?php
declare(strict_types=1);

/*
 * Motor Excel comun - candidato QA; sin despliegue ni cambios al cron vigente.
 * Las funciones de lectura de los motores anteriores se incorporan al final.
 * No se incluye ni ejecuta ningun cron ni publicador legado.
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
function xuCount(mixed $value, bool $signed=false): ?int {
    $n = xuNumber($value);
    if ($n === null) return null;
    xuRequire(($signed || $n >= 0) && abs($n) <= 1e9 && floor($n) === $n, 'CONTEO_INVALIDO');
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
        $out[$key] = $kind === 'money' ? xuCents($rows[$row][$month] ?? null) : xuCount($rows[$row][$month] ?? null, $kind === 'signed');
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
        'metaMax'=>[34,'Meta digital máxima (35% de venta total)','money'],
        'invYouTube'=>[18,'YouTube / Video (sin inversión registrada Ene-Jun 2026)','money']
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
        'seguidoresGanados'=>[16,'Total crecimiento neto FB+IG','signed'],
        'visualizaciones'=>[10,'Visualizaciones totales FB+IG','count'],
        'tiktokViews'=>[35,'Visualizaciones TikTok (cuenta)','count']];
    $out = ['marketing'=>[],'marketingMedios'=>[],'marketingRedes'=>[],'incidencias'=>[]];
    foreach (xuMonths() as $i => $name) {
        $month = $i + 1; $key = xuKey($year,$month);
        if ($key > $cutoff) continue;
        $monthly = xuMatrix($base,[5,13,22,31],$baseFields,$month);
        $w = xuLedger($weekly,$cols,$headers,$month);
        $data = $monthly; $source = 'Datos Base '.$year; $mediaSource=$source;
        $core = ['leadsGenerados','leadsEfectivos','numeroVentas','venta'];
        $baseHas = count(array_filter($core,fn($k)=>($monthly[$k]??0)>0)) > 0;
        if ($w !== null) {
            if (!$baseHas) {
                // Weekly inputs are the capture sheet. Prefer them to a disconnected summary.
                $data = array_replace($monthly,$w['data']);
                $source = 'Seguimiento Semanal'; $mediaSource=$source;
                if ($data['venta']!==null && $data['venta']!==0 && xuSumKnown([$data['ventaGoogle'],$data['ventaFacebook'],$data['ventaInstagram'],$data['ventaTikTok']])!==$data['venta']) {
                    // Venta global capturada pero sin desglose conciliado: no mostrar falsos ceros por medio.
                    foreach (['ventaGoogle','ventaFacebook','ventaInstagram','ventaTikTok','ventaYouTube'] as $field) $data[$field]=null;
                    $out['incidencias'][]=['mes'=>$key,'codigo'=>'VENTA_POR_MEDIO_NO_CONCILIADA'];
                }
            } else {
                foreach (array_keys($cols) as $field) {
                    if (($w['data'][$field]??null) !== null && $w['data'][$field] !== ($monthly[$field]??null))
                        $out['incidencias'][] = ['mes'=>$key,'campo'=>$field,'codigo'=>'ORIGEN_MENSUAL_SEMANAL_DIFIERE'];
                }
            }
        }
        if ($baseHas && $w!==null) {
            $parts=['ventaGoogle','ventaFacebook','ventaInstagram','ventaTikTok'];
            $weeklySplit=xuSumKnown(array_map(fn($k)=>$w['data'][$k],$parts));
            $baseSplit=xuSumKnown(array_map(fn($k)=>$monthly[$k],array_merge($parts,['ventaYouTube'])));
            // El desglose semanal solo sustituye al mensual cuando concilia exactamente
            // el total comercial ya capturado. El agregado historico nunca se cambia aqui.
            if ($baseSplit!==$monthly['venta'] && $weeklySplit===$monthly['venta'] && $w['data']['venta']===$monthly['venta']) {
                foreach($parts as $k)$data[$k]=$w['data'][$k];
                $mediaSource='Seguimiento Semanal (desglose conciliado)';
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
            'YOUTUBE/VIDEO'=>[$data['invYouTube'],$data['ventaYouTube']]
        ];
        $sumSales = xuSumKnown(array_column($media,1));
        // A zero control from a SUM over empty cells is not captured sales.
        // November has blanks in unused channels but its captured split reconciles.
        $allSalesKnown = $data['venta']!==null && $sumSales===$data['venta'];
        if (!$allSalesKnown && $data['venta']!==null && $data['venta']>0) {
            $out['incidencias'][]=['mes'=>$key,'codigo'=>'DESGLOSE_VENTA_NO_CONCILIADO'];
        }
        // Never attribute the digital total to a medium merely because it is missing.
        // A missing platform sale remains unknown; estimated lead counts are labelled.
        $estSheet=$sheets['Leads-Ventas por Medio (Est)']??null;
        $manual=[];
        if ($source!=='Seguimiento Semanal' && is_array($estSheet)) {
            $estNames=['GOOGLE','FACEBOOK/INSTAGRAM','TIKTOK','YOUTUBE/VIDEO'];
            $estGroups=['leadsGenerados'=>[7,8,$data['leadsGenerados']],
                'leadsEfectivos'=>[15,16,$data['leadsEfectivos']],
                'numeroVentas'=>[23,24,$data['numeroVentas']]];
            foreach($estGroups as $field=>[$header,$first,$target]){
                if(xuLabel($estSheet[$header][$month]??'')!==xuLabel($name)||$target===null)continue;
                $vals=[];foreach($estNames as $j=>$medium)$vals[$medium]=xuNumber($estSheet[$first+$j][$month]??null);
                if(count(array_filter($vals,fn($v)=>$v!==null&&$v>=0))===4 && abs(array_sum($vals)-$target)<0.00001)
                    foreach($vals as $medium=>$val)$manual[$medium][$field]=$val;
            }
        }
        foreach ($media as $medium => [$cost,$value]) {
            if (!$allSalesKnown && $data['venta']!==null && $data['venta']>0 && $value===0) $value=null;
            if ($allSalesKnown && $value===null) $value=0;
            $weight=xuRatio($cost,$data['inversion']);
            $salesWeight=$allSalesKnown && $sumSales===$data['venta'] ? xuRatio($value,$data['venta']) : null;
            $estimated = ['leadsGenerados'=>$weight===null||$data['leadsGenerados']===null?null:$data['leadsGenerados']*$weight,
                'leadsEfectivos'=>$weight===null||$data['leadsEfectivos']===null?null:$data['leadsEfectivos']*$weight,
                'numeroVentas'=>$salesWeight===null||$data['numeroVentas']===null?null:$data['numeroVentas']*$salesWeight,
                'venta'=>$value,'inversion'=>$cost];
            if(isset($manual[$medium])){
                // Preserve original real/manual overrides and historic estimation method.
                // Do not use these cached estimates when the underlying monthly row is disconnected.
                $estimated=array_replace($estimated,$manual[$medium]);
            }
            $mid='MarketingMedio|'.$key.'|'.$medium;
            $out['marketingMedios'][]=['id'=>$mid,'claveRegistro'=>$mid,'anio'=>$year,'mes'=>$key,'nombreMes'=>$name,
                'medio'=>$medium,'fuente'=>$mediaSource,'atribucion'=>isset($manual[$medium])?'ESTIMACION_O_CAPTURA_DEL_EXCEL':'ESTIMADA_POR_INVERSION_Y_VENTA']+xuKpis($estimated);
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
        xuRequire(!empty($before['id']) && ($before['id']??null)===($source['id']??null) && !empty($before['eTag']) && ($before['name']??null)===($source['name']??null),'ORIGEN_NO_VALIDADO');
        if (($old['id']??null)===$before['id'] && ($old['etag']??null)===$before['eTag']
            && ($old['schema']??null)===($source['schema']??null) && ($old['cutoff']??null)===($source['cutoff']??null)
            && isset($old['data'])) { $old['verificadoUTC']=gmdate('c'); $publish($id,$old); return ['estado'=>'SIN_CAMBIOS','fuente'=>$id]; }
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
        return ['estado'=>'INCIDENCIA','fuente'=>$id,'cacheAnterior'=>isset($old['data']),'codigo'=>preg_match('/^[A-Z0-9_]{3,80}$/D',$e->getMessage())?$e->getMessage():'LECTURA_NO_CERTIFICADA'];
    } finally {
        if (is_string($temp)&&is_file($temp)) @unlink($temp);
    }
}


/* Bibliotecas de lectura incorporadas desde los snapshots versionados. No se incluyen hsRun, egRun ni veRun. */
const JJP_PRIVATE_DIR = __DIR__;
const JJP_COBRANZA_DRIVE_ID = 'b!EAWNGReAT02APufy0uQPFnDnY1ILcuZGv2EfFdV9rplPAV4rL4C_QoZl8LbKac5c';
const JJP_PORTAL_CLIENT_ID = '9cfc9e30-6dd2-45b4-96fe-5d5b69de0015';
const JJP_MAX_XLSX_BYTES = 60000000;
umask(0077);

function readXml(ZipArchive $zip, string $path): DOMDocument
{
    $xml = $zip->getFromName($path);
    if ($xml === false) throw new RuntimeException('Falta parte XLSX: ' . $path);
    $doc = new DOMDocument();
    if (!$doc->loadXML($xml, LIBXML_NONET)) throw new RuntimeException('XML invalido: ' . $path);
    return $doc;
}

function getWorksheetPath(ZipArchive $zip, string $sheetName): string
{
    $workbook = readXml($zip, 'xl/workbook.xml');
    $xp = new DOMXPath($workbook);
    $xp->registerNamespace('x', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
    $matches = $xp->query('//x:sheet[@name="' . $sheetName . '"]');
    if (!$matches || $matches->length !== 1) throw new RuntimeException('Hoja faltante: ' . $sheetName);
    $rid = $matches->item(0)->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'id');
    if ($rid === '') throw new RuntimeException('No existe la relacion de hoja.');
    $rels = readXml($zip, 'xl/_rels/workbook.xml.rels');
    $rx = new DOMXPath($rels);
    $rx->registerNamespace('r', 'http://schemas.openxmlformats.org/package/2006/relationships');
    $nodes = $rx->query('//r:Relationship[@Id="' . $rid . '"]');
    if (!$nodes || $nodes->length !== 1) throw new RuntimeException('No se encontro el archivo de hoja.');
    $target = $nodes->item(0)->getAttribute('Target');
    $path = str_starts_with($target, '/') ? ltrim($target, '/') : 'xl/' . $target;
    // Reject traversal and references to external files.
    if (str_contains($path, '..') || !str_starts_with($path, 'xl/worksheets/')) {
        throw new RuntimeException('Ruta de hoja invalida.');
    }
    return $path;
}

function coverSheetName(ZipArchive $zip): ?string
{
    $workbook = readXml($zip, 'xl/workbook.xml');
    $xp = new DOMXPath($workbook);
    $xp->registerNamespace('x', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
    $sheets = $xp->query('//x:sheets/x:sheet');
    if (!$sheets) return null;
    foreach ($sheets as $sheet) {
        $name = (string) $sheet->getAttribute('name');
        if (str_starts_with(strtoupper($name), 'CARATULA')) return $name;
    }
    return null;
}

/** @return string[] */
function readStrings(ZipArchive $zip): array
{
    $contents = $zip->getFromName('xl/sharedStrings.xml');
    if ($contents === false) return [];
    $reader = new XMLReader();
    if (!$reader->XML($contents, null, LIBXML_NONET)) throw new RuntimeException('SharedStrings XML invalido.');
    $strings = [];
    while ($reader->read()) {
        if ($reader->nodeType !== XMLReader::ELEMENT || $reader->localName !== 'si') continue;
        $element = $reader->expand();
        if (!$element instanceof DOMElement) throw new RuntimeException('Cadena XLSX invalida.');
        $text = '';
        foreach ($element->getElementsByTagNameNS('*', 't') as $t) $text .= $t->textContent;
        $strings[] = $text;
    }
    $reader->close();
    return $strings;
}

function columnIndex(string $col): int
{
    $value = 0;
    foreach (str_split($col) as $letter) $value = $value * 26 + ord($letter) - 64;
    return $value - 1;
}

/** @return array<int,mixed> Values indexed by zero-based Excel column. */
function parseRow(string $rowXml, array $strings): array
{
    $row = new DOMDocument();
    if (!$row->loadXML($rowXml, LIBXML_NONET)) throw new RuntimeException('Fila Excel invalida.');
    $out = [];
    for ($cell = $row->documentElement->firstChild; $cell !== null; $cell = $cell->nextSibling) {
        if (!$cell instanceof DOMElement || $cell->localName !== 'c') continue;
        $ref = $cell->getAttribute('r');
        if (!preg_match('/^([A-Z]+)[0-9]+$/', $ref, $m)) continue;
        $column = columnIndex($m[1]);
        // Source financial columns are within A:DX. Ignore formatting outside this bound.
        if ($column > 127) continue;
        $type = $cell->getAttribute('t');
        $vals = $cell->getElementsByTagNameNS('*', 'v');
        $raw = $vals->length ? $vals->item(0)->textContent : null;
        if ($type === 'e') throw new RuntimeException('Celda de Excel contiene error.');
        if ($type === 's') {
            if ($raw === null || !array_key_exists((int) $raw, $strings)) throw new RuntimeException('Indice SharedString invalido.');
            $raw = $strings[(int) $raw];
        } elseif ($type === 'inlineStr') {
            $raw = '';
            foreach ($cell->getElementsByTagNameNS('*', 't') as $t) $raw .= $t->textContent;
        }
        $out[$column] = $raw;
    }
    return $out;
}

/** @return Generator<int,array<int,mixed>> */
function streamSheetRows(ZipArchive $zip, string $sheetXml, array $strings): Generator
{
    // Large sheets can contain hundreds of thousands of formatted empty rows.
    // Stream XML to a private temporary file rather than retaining it in PHP memory.
    $input = $zip->getStream($sheetXml);
    if ($input === false) throw new RuntimeException('No se puede leer la hoja Excel.');
    $tmp = tempnam(JJP_PRIVATE_DIR, '.hoja_xml_');
    if (!is_string($tmp)) { fclose($input); throw new RuntimeException('No se pudo crear temporal XML.'); }
    chmod($tmp, 0600);
    $reader = new XMLReader();
    try {
        $output = fopen($tmp, 'wb');
        if ($output === false) throw new RuntimeException('No se pudo abrir temporal XML.');
        try {
            $bytes = stream_copy_to_stream($input, $output, 268435457);
            if ($bytes === false || $bytes > 268435456) throw new RuntimeException('Hoja Excel excede el limite de lectura.');
        } finally { fclose($output); }
        if (!$reader->open($tmp, null, LIBXML_NONET)) throw new RuntimeException('XML de hoja invalido.');
        while ($reader->read()) {
            if ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === 'row') break;
        }
        if ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === 'row') {
            do {
                $rowNumber = (int) $reader->getAttribute('r');
                $xmlRow = $reader->readOuterXML();
                if ($rowNumber === 1 || str_contains($xmlRow, '<v>') || str_contains($xmlRow, '<is>')) {
                    yield $rowNumber => parseRow($xmlRow, $strings);
                }
            } while ($reader->next('row'));
        }
    } finally {
        $reader->close();
        fclose($input);
        if (is_file($tmp)) unlink($tmp);
    }
}

function indexToLetter(int $column): string
{
    $column++;
    $name = '';
    while ($column > 0) {
        $column--;
        $name = chr(65 + ($column % 26)) . $name;
        $column = intdiv($column, 26);
    }
    return $name;
}

function amountCents($value): int
{
    if (!is_scalar($value) || !is_numeric($value) || !is_finite((float) $value)) {
        throw new RuntimeException('Importe no numerico.');
    }
    if (abs((float) $value) > 1.0e11) throw new RuntimeException('Importe fuera de rango.');
    return (int) round(((float) $value) * 100, 0, PHP_ROUND_HALF_UP);
}

function dateFromExcel($value): string
{
    if ($value === null || $value === '') throw new RuntimeException('Fecha vacia.');
    if (is_numeric($value)) {
        $days = (int) floor((float) $value);
        if ($days < 30000 || $days > 100000) throw new RuntimeException('Fecha serial fuera de rango.');
        return (new DateTimeImmutable('1899-12-30', new DateTimeZone('UTC')))
            ->modify('+' . $days . ' days')->format('Y-m-d');
    }
    if (is_string($value) && preg_match('/^(\d{4})-(\d{2})-\d{2}/', $value, $matches)) {
        return substr($value, 0, 10);
    }
    throw new RuntimeException('Formato de fecha no admitido.');
}

function httpJson(string $url, array $headers = [], ?string $body = null): array
{
    $curl = curl_init($url);
    $options = [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 35, CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_HTTPHEADER => $headers,
    ];
    if ($body !== null) {
        $options[CURLOPT_POST] = true;
        $options[CURLOPT_POSTFIELDS] = $body;
    }
    curl_setopt_array($curl, $options);
    $response = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);
    if ($response === false || $status < 200 || $status >= 300) {
        throw new RuntimeException('HTTP ' . $status . ' al consultar Microsoft 365.');
    }
    $data = json_decode($response, true);
    if (!is_array($data)) throw new RuntimeException('Respuesta JSON invalida de Microsoft 365.');
    return $data;
}


/** Only Portal Interno JJP app credentials. Never fallback to Solicitud Venta. */
const HS_DIR=__DIR__;
const HS_BUILD='20261110-historico-2';
const HS_RULES=2;

umask(0077);ini_set('serialize_precision','-1');
function hsRead(string $name,array $fallback=[]):array {
    $v=json_decode((string)@file_get_contents(HS_DIR.'/'.$name),true);return is_array($v)?$v:$fallback;
}
function hsWrite(string $name,array $data):void {
    $p=HS_DIR.'/'.$name;$tmp=tempnam(HS_DIR,'hs_');
    if($tmp===false)throw new RuntimeException('No se pudo crear temporal privado.');
    try{chmod($tmp,0600);$s=json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
        if(file_put_contents($tmp,$s,LOCK_EX)!==strlen($s)||!rename($tmp,$p))throw new RuntimeException('No se pudo publicar caché.');chmod($p,0600);
    }finally{if(is_file($tmp))unlink($tmp);}
}
function hsNow():string{return gmdate('c');}
function hsCents($v):int {
    $s=trim((string)$v);
    if(!preg_match('/^([+-]?)(\d+)(?:\.(\d*))?(?:[eE]([+-]?\d+))?$/D',$s,$m))throw new RuntimeException('Importe no numérico en Excel.');
    $frac=$m[3]??'';$digits=ltrim($m[2].$frac,'0')?:'0';$scale=2+(int)($m[4]??0)-strlen($frac);
    if(abs($scale)>50||strlen($digits)>100)throw new RuntimeException('Importe fuera de rango.');
    if($scale>=0)$c=(int)($digits.str_repeat('0',$scale));
    else{$cut=-$scale;$digits=str_pad($digits,$cut+1,'0',STR_PAD_LEFT);$c=(int)substr($digits,0,-$cut);if((int)$digits[strlen($digits)-$cut]>=5)$c++;}
    return ($m[1]??'')==='-'?-$c:$c;
}
function hsText($v):string{return mb_strtoupper(trim((string)$v),'UTF-8');}
function hsDate($v):?string {
    if(is_numeric($v)&&(float)$v>=30000&&(float)$v<100000)return (new DateTimeImmutable('1899-12-30',new DateTimeZone('UTC')))->modify('+'.(int)$v.' days')->format('Y-m-d');
    foreach(['!d/m/Y','!d/m/y','!Y-m-d'] as $format){$d=DateTimeImmutable::createFromFormat($format,trim((string)$v));$e=DateTimeImmutable::getLastErrors();if($d&&(!$e||!$e['warning_count']&&!$e['error_count']))return $d->format('Y-m-d');}return null;
}
function hsRows(ZipArchive $zip,string $sheet,array $strings):Generator {
    $path=getWorksheetPath($zip,$sheet);$stat=$zip->statName($path);
    if(!$stat||$stat['size']>1200000000)throw new RuntimeException('Hoja demasiado grande.');
    $in=$zip->getStream($path);$tmp=tempnam(HS_DIR,'xml_hs_');$out=fopen($tmp,'wb');chmod($tmp,0600);
    try{if(!$in||!$out||stream_copy_to_stream($in,$out)!==$stat['size'])throw new RuntimeException('XML incompleto.');fclose($out);$out=null;fclose($in);$in=null;
        $x=new XMLReader();if(!$x->open($tmp,null,LIBXML_NONET|LIBXML_COMPACT))throw new RuntimeException('XML inválido.');
        try{while($x->read()&&$x->localName!=='row'){}while($x->nodeType===XMLReader::ELEMENT&&$x->localName==='row'){
            $ri=(int)$x->getAttribute('r');$doc=new DOMDocument();if(!$doc->loadXML($x->readOuterXML(),LIBXML_NONET|LIBXML_COMPACT))throw new RuntimeException('Fila inválida.');$values=[];$formulas=[];
            for($c=$doc->documentElement->firstChild;$c;$c=$c->nextSibling){if(!$c instanceof DOMElement||$c->localName!=='c')continue;
                preg_match('/^([A-Z]+)/',$c->getAttribute('r'),$m);$ci=columnIndex($m[1]??'A');if($ci>127)break;$raw=null;$f=null;$inline='';
                for($n=$c->firstChild;$n;$n=$n->nextSibling){if($n->localName==='v')$raw=$n->textContent;elseif($n->localName==='f')$f=$n->textContent;elseif($n->localName==='is')$inline=$n->textContent;}
                $type=$c->getAttribute('t');if($type==='s')$raw=$strings[(int)$raw]??'';elseif($type==='inlineStr')$raw=$inline;elseif($type==='e')$raw='#ERROR:'.$raw;
                $values[$ci]=$raw;if($f!==null)$formulas[$ci]=$f;
            }yield [$ri,$values,$formulas];unset($doc);if(!$x->next('row'))break;
        }}finally{$x->close();}
    }finally{if(is_resource($out))fclose($out);if(is_resource($in))fclose($in);@unlink($tmp);}
}
function hsAudit(string $file,string $month):array {
    $zip=new ZipArchive();if($zip->open($file)!==true)throw new RuntimeException('Excel no es un ZIP válido.');
    try{$ss=readStrings($zip);$work=readXml($zip,'xl/workbook.xml');$sheetNames=[];foreach($work->getElementsByTagName('sheet') as $s)$sheetNames[]=$s->getAttribute('name');
        $rows=[];$banks=[];$cats=[];$bc=[];$bad=[];$errors=[];$summaries=[];$total=0;
        foreach(['BANAMEX','BANREGIO','CAJA','JDJP','CUENTA 18'] as $bank){
            $sheet=$bank;if(!in_array($sheet,$sheetNames,true)){
                if($bank==='CUENTA 18'&&in_array('TRANSF FLORES',$sheetNames,true))$sheet='TRANSF FLORES';
                elseif($bank==='CUENTA 18'){$banks[$bank]=['registros'=>0,'centavos'=>0];continue;}
                else{$errors[]='Falta hoja '.$bank;continue;}
            }
            $headers=[];$cols=[];$bt=0;$bn=0;$commentCol=null;
            foreach(hsRows($zip,$sheet,$ss) as [$rn,$v,$f]){
                if(!$cols&&$rn<=5){$start=null;$end=null;foreach($v as $ci=>$label){if(hsText($label)==='ENG TS')$start=$ci;if(hsText($label)==='DESTAPES')$end=$ci;}
                    if($start!==null&&$end!==null&&$end>=$start){$headers=$v;$cols=range($start,$end);foreach($v as $ci=>$label)if(hsText($label)==='COMENTARIO')$commentCol=$ci;}continue;}
                if(!$cols)continue;
                $hasSum=false;$allForm=true;$hasForm=false;foreach($cols as $ci){if(preg_match('/SUM\(\$?[A-Z]+\$?\d+:\$?[A-Z]+\$?\d+\)/i',$f[$ci]??''))$hasSum=true;
                    if(isset($v[$ci])&&$v[$ci]!==''&&$v[$ci]!=='0'){if(!array_key_exists($ci,$f))$allForm=false;else $hasForm=true;}}
                if(empty($v[0])&&empty($v[5])&&($hasSum||$allForm&&$hasForm)){$summaries[]=$sheet.'!'.$rn;continue;}
                foreach($cols as $ci){$raw=$v[$ci]??null;if($raw===null||trim((string)$raw)==='')continue;
                    try{$amt=hsCents($raw);}catch(Throwable $e){$errors[]=$sheet.'!'.indexToLetter($ci).$rn.': importe inválido';continue;}if($amt===0)continue;
                    $date=hsDate($v[0]??null);if(!$date||substr($date,0,7)!==$month)$bad[]=['hoja'=>$sheet,'fila'=>$rn,'fecha'=>$v[0]??null,'formulaFecha'=>$f[0]??null,'centavos'=>$amt];
                    $cat=trim((string)($headers[$ci]??''));if($cat==='')$errors[]='Categoría ausente '.$sheet.'!'.$rn;
                    $ref=trim((string)($v[5]??''));$key=hash('sha256',$month.'|'.$sheet.'|'.$rn.'|'.$ci.'|'.$ref.'|'.$cat);
                    $rows[]=['fecha'=>$date,'mes'=>$month,'banco'=>$bank,'categoria'=>$cat,'subcategoria'=>$commentCol===null?'':trim((string)($v[$commentCol]??'')),'referenciaContrato'=>$ref,'importe'=>$amt/100,'centavos'=>$amt,'fuente'=>'EXCEL_ORIGINAL','fuenteOrigen'=>'excel_original','hojaOrigen'=>$sheet,'filaOrigen'=>$rn,'columnaOrigen'=>indexToLetter($ci),'claveRegistro'=>$key];
                    $bt+=$amt;$bn++;$cats[$cat]=($cats[$cat]??0)+$amt;$bc[$bank][$cat]=($bc[$bank][$cat]??0)+$amt;
                }
            }if(!$cols)$errors[]='Encabezados no reconocidos: '.$sheet;$banks[$bank]=['registros'=>$bn,'centavos'=>$bt];$total+=$bt;
        }
        $cover=coverSheetName($zip);$control=null;$controlCell=null;$coverBanks=[];$formulaControl=null;$controlEngProp=null;
        // Captura exclusivamente encabezado BANCOS y las filas reales/metas
        // de B:G. Sin datos personales ni una segunda consulta de Excel.
        // Ambas lecturas comparten la misma copia fisica que se acaba de
        // auditar para obtener los movimientos de Ingresos.
        $filasMetaCaratula=[];
        if(!$cover)$errors[]='Carátula ausente';else foreach(hsRows($zip,$cover,$ss) as [$rn,$v,$f]){
            if($rn>100)break;
            $etiquetaMeta=hsText($v[1]??'');
            if(in_array($etiquetaMeta,['BANCOS','INGRESO TOTAL','META'],true)){
                $columnas=[1=>$etiquetaMeta];
                for($ci=2;$ci<=6;$ci++)$columnas[$ci]=$v[$ci]??null;
                $filasMetaCaratula[]=[$rn,$columnas,[]];
            }
            if($rn>45)continue;
            if(hsText($v[1]??'')==='INGRESO TOTAL'&&empty($v[2])&&isset($v[3])&&is_numeric($v[3])&&$control===null){$control=hsCents($v[3]);$controlCell=$cover.'!D'.$rn;$formulaControl=$f[3]??null;}
            if($rn===8)$controlEngProp=['valor'=>$v[9]??null,'formula'=>$f[9]??null];
            if($rn>=2&&$rn<=6){$label=hsText($v[1]??'');if($label==='FLORES')$label='CUENTA 18';if(in_array($label,['BANAMEX','BANREGIO','CAJA','JDJP','CUENTA 18'],true))$coverBanks[$label]=hsCents($v[16]??'0');}
        }
        if($control===null)$errors[]='No se encontró control INGRESO TOTAL de carátula';
        $diff=$control===null?null:$total-$control;if($diff!==0)$errors[]='Diferencia contra carátula: '.($diff===null?'sin control':number_format($diff/100,2,'.',''));
        if(count($bad))$errors[]=count($bad).' movimientos con fecha inválida o fuera del mes';
        foreach($coverBanks as $bank=>$coverAmount){if(isset($banks[$bank])&&$coverAmount!==$banks[$bank]['centavos'])$errors[]='Diferencia por banco en carátula: '.$bank;}
        return ['validado'=>!$errors,'mes'=>$month,'registros'=>count($rows),'totalCentavos'=>$total,'total'=>$total/100,'totalCaratula'=>$control===null?null:$control/100,'diferenciaCentavos'=>$diff,'celdaControl'=>$controlCell,'formulaControl'=>$formulaControl,'controlEnganchesPropiedades'=>$controlEngProp,'porBanco'=>$banks,'porCategoriaCentavos'=>$cats,'porBancoCategoriaCentavos'=>$bc,'errores'=>array_values(array_unique($errors)),'fechasInvalidas'=>$bad,'filasResumenExcluidas'=>$summaries,'filasMetaCaratula'=>$filasMetaCaratula,'hojas'=>$sheetNames,'movimientos'=>$rows];
    }finally{$zip->close();}
}
function hsToken():string {
    $cfg=require '/home/juanpab1/portal-config/config.php';
    if(!is_array($cfg)||strtolower((string)($cfg['client_id']??''))!==JJP_PORTAL_CLIENT_ID)throw new RuntimeException('Configuración de Portal no válida.');
    $t=httpJson('https://login.microsoftonline.com/'.rawurlencode($cfg['tenant_id']).'/oauth2/v2.0/token',['Content-Type: application/x-www-form-urlencoded'],http_build_query(['client_id'=>$cfg['client_id'],'client_secret'=>$cfg['client_secret'],'grant_type'=>'client_credentials','scope'=>'https://graph.microsoft.com/.default']));
    if(empty($t['access_token']))throw new RuntimeException('Microsoft 365 no devolvió token.');return $t['access_token'];
}
function hsGraph(string $path,string $token):array {
    return hsRemoteJson(JJP_COBRANZA_DRIVE_ID,$path,$token);
}
/* Copias de versiones guardadas; nunca adquiere ni libera bloqueos de Office. */
function hsRequest(string $url,array $headers=[],?string $destination=null):array {
    if(!str_starts_with($url,'https://'))throw new RuntimeException('Se requiere HTTPS.');
    for($attempt=0;$attempt<3;$attempt++){
        $received=[];$fh=$destination===null?null:fopen($destination,'wb');$curl=curl_init($url);
        $options=[CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>10,CURLOPT_TIMEOUT=>$destination===null?30:90,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_HTTPHEADER=>$headers,
          CURLOPT_HEADERFUNCTION=>static function($c,string $line)use(&$received):int{$parts=explode(':',$line,2);if(count($parts)===2)$received[strtolower(trim($parts[0]))]=trim($parts[1]);return strlen($line);}];
        if($fh)$options[CURLOPT_FILE]=$fh;else $options[CURLOPT_RETURNTRANSFER]=true;
        curl_setopt_array($curl,$options);$body=curl_exec($curl);$status=(int)curl_getinfo($curl,CURLINFO_HTTP_CODE);$error=curl_errno($curl);curl_close($curl);if($fh){fflush($fh);fclose($fh);}
        if(!$error&&($status>=200&&$status<300||$status===302))return ['status'=>$status,'headers'=>$received,'body'=>$destination===null?$body:null,'intentos'=>$attempt+1];
        if($attempt<2&&($error||in_array($status,[423,429,500,502,503,504],true))){$delay=isset($received['retry-after'])&&ctype_digit($received['retry-after'])?(int)$received['retry-after']:2**($attempt+1);if($delay>8)throw new RuntimeException('HTTP '.$status.': Microsoft solicita esperar; se conserva la última versión validada.');usleep(max(1,$delay)*1000000);continue;}
        throw new RuntimeException('HTTP '.$status.' al leer una versión guardada en Microsoft 365.');
    }throw new RuntimeException('Microsoft 365 no respondió.');
}
function hsRemoteJson(string $drive,string $path,string $token):array {
    $r=hsRequest('https://graph.microsoft.com/v1.0/drives/'.rawurlencode($drive).$path,['Authorization: Bearer '.$token,'Accept: application/json']);
    if($r['status']!==200)throw new RuntimeException('Respuesta inesperada de Microsoft Graph.');$d=json_decode((string)$r['body'],true,512,JSON_THROW_ON_ERROR);if(!is_array($d))throw new RuntimeException('Metadata inválida.');return $d;
}
function hsSnapshotDownload(string $drive,array $meta,string $token):array {
    $tmp=tempnam(HS_DIR,'original_guardado_');if($tmp===false)throw new RuntimeException('No se pudo crear copia temporal privada.');chmod($tmp,0600);
    try{
        $url=(string)($meta['@microsoft.graph.downloadUrl']??'');$version=null;$versionError=null;$date=$meta['lastModifiedDateTime']??null;$method='contenido_actual_guardado';$changed=false;
        try{if(!str_starts_with($url,'https://'))throw new RuntimeException('URL guardada no disponible.');$r=hsRequest($url,[],$tmp);if($r['status']!==200)throw new RuntimeException('Descarga actual incompleta.');}
        catch(Throwable $error){
            $versionError=$error->getMessage();$versions=hsRemoteJson($drive,'/items/'.rawurlencode((string)$meta['id']).'/versions',$token);$version=$versions['value'][0]??null;
            if(!is_array($version)||!preg_match('/^[0-9]+(?:\.[0-9]+)?$/D',(string)($version['id']??'')))throw $error;
            $r=hsRequest('https://graph.microsoft.com/v1.0/drives/'.rawurlencode($drive).'/items/'.rawurlencode((string)$meta['id']).'/versions/'.rawurlencode((string)$version['id']).'/content',['Authorization: Bearer '.$token],$tmp);
            if($r['status']===302){$location=(string)($r['headers']['location']??'');if(!str_starts_with($location,'https://'))throw new RuntimeException('Descarga de versión sin HTTPS.');$r=hsRequest($location,[],$tmp);}
            if($r['status']!==200)throw new RuntimeException('Descarga de versión incompleta.');$date=$version['lastModifiedDateTime']??$date;$method='version_guardada_tras_reintentos';$changed=true;
        }
        clearstatcache(true,$tmp);$bytes=filesize($tmp);$length=$r['headers']['content-length']??null;
        if(!$bytes||$bytes>JJP_MAX_XLSX_BYTES||($length!==null&&ctype_digit($length)&&(int)$length!==$bytes))throw new RuntimeException('Copia incompleta o fuera de límite.');
        if($version!==null&&isset($version['size'])&&(int)$version['size']!==$bytes)throw new RuntimeException('Tamaño de versión incompleto.');
        $changed=$changed||$bytes!==(int)($meta['size']??0);$test=new ZipArchive();if($test->open($tmp,ZipArchive::CHECKCONS)!==true)throw new RuntimeException('La copia recibida no es un Excel íntegro.');$test->close();
        return ['temporal'=>$tmp,'metodo'=>$method,'version'=>$version['id']??null,'fechaDatosUTC'=>$date,'tamanoBytes'=>$bytes,'sha256'=>hash_file('sha256',$tmp),'reintentos'=>$r['intentos']-1,'avisoVersion'=>$versionError,'nuevaVersionPendiente'=>$changed];
    }catch(Throwable $e){@unlink($tmp);throw $e;}
}

const EG_DRIVE='b!pHgaPmk0u0eem993tNXPdXDnY1ILcuZGv2EfFdV9rplPAV4rL4C_QoZl8LbKac5c';
const EG_ITEM='01RNEUMM5KTKQB3IT6ZRCKPSD3ZUN7ICFV';
const EG_BUILD='20261106-egresos-historico-2';
const EG_MIN_YEAR=2024;
function egUnits($value):int {
    if($value===null||trim((string)$value)==='')return 0;$s=trim((string)$value);
    if(!preg_match('/^([+-]?)(\d+)(?:\.(\d*))?(?:[eE]([+-]?\d+))?$/D',$s,$m))throw new RuntimeException('Importe no numérico.');
    $fraction=$m[3]??'';$digits=ltrim($m[2].$fraction,'0')?:'0';$scale=6+(int)($m[4]??0)-strlen($fraction);
    if(abs($scale)>50||strlen($digits)>100)throw new RuntimeException('Importe fuera de rango.');
    if($scale>=0)$n=(int)($digits.str_repeat('0',$scale));else{$cut=-$scale;$digits=str_pad($digits,$cut+1,'0',STR_PAD_LEFT);$n=(int)substr($digits,0,-$cut);if((int)$digits[strlen($digits)-$cut]>=5)$n++;}
    if(abs($n)>8000000000000000)throw new RuntimeException('Importe excede el límite exacto.');return ($m[1]??'')==='-'?-$n:$n;
}
function egPath(string $base,string $target):string {
    $path=str_starts_with($target,'/')?ltrim($target,'/'):dirname($base).'/'.$target;$out=[];
    foreach(explode('/',$path) as $part){if($part===''||$part==='.')continue;if($part==='..'){if(!$out)throw new RuntimeException('Referencia XLSX inválida.');array_pop($out);}else $out[]=$part;}
    $p=implode('/',$out);if(!str_starts_with($p,'xl/'))throw new RuntimeException('Referencia fuera del libro.');return $p;
}
function egTable(ZipArchive $zip,string $sheet):array {
    $path=getWorksheetPath($zip,$sheet);$rel=dirname($path).'/_rels/'.basename($path).'.rels';$xml=readXml($zip,$rel);$tables=[];
    foreach($xml->getElementsByTagName('Relationship') as $r){if(!str_ends_with($r->getAttribute('Type'),'/table'))continue;$p=egPath($path,$r->getAttribute('Target'));$t=readXml($zip,$p)->documentElement;$ref=$t->getAttribute('ref');
        if(!preg_match('/^A(\d+):([A-Z]+)(\d+)$/D',$ref,$m))throw new RuntimeException('Rango de tabla no reconocido en '.$sheet);
        $tables[]=['nombre'=>$t->getAttribute('name'),'rango'=>$ref,'encabezado'=>(int)$m[1],'fin'=>(int)$m[3]-(int)$t->getAttribute('totalsRowCount')];}
    if(count($tables)!==1)throw new RuntimeException('Se requiere una tabla principal por hoja mensual: '.$sheet);return $tables[0];
}
/* Legacy workbook formats inspected in the originals 2022 and 2023.
 * Exclude carryover sheets, ancillary worksheets and totals.
 */
function egLegacyMonth(string $sheet,string $year):?int {
    $s=strtoupper(trim($sheet));
    if($year==='2022'){
        if($s==='ENERO 22')return 1;
        if($s==='DICIEMBRE22')return 12;
        if($s==='ENERO'||$s==='DICIEMBRE')return null;
    }elseif($year!=='2023')return null;
    $i=array_search($s,['ENERO','FEBRERO','MARZO','ABRIL','MAYO','JUNIO','JULIO','AGOSTO','SEPTIEMBRE','OCTUBRE','NOVIEMBRE','DICIEMBRE'],true);
    return $i===false?null:$i+1;
}
function egLegacyFilterRange(string $ref):array {
    if(!preg_match('/^A4:([A-Z]{1,3})(\d+)$/D',$ref,$m)||(int)$m[2]<6||(int)$m[2]>100000)
        throw new RuntimeException('RANGO_HISTORICO_INVALIDO');
    return ['nombre'=>'AUTOFILTRO_HISTORICO','rango'=>$ref,'encabezado'=>4,'fin'=>(int)$m[2]-1,'controlFila'=>(int)$m[2]];
}
/* Expand only a shared SUM on the same control row, for the verified
 * historical autofilter range. No generic formula evaluation or inference.
 * A follower is accepted only with an actual shared formula ID and range,
 * and an exact relative SUM in the master cell of that same row.
 */
function egLegacySharedSums(array $cells,int $row,int $first,int $last):array {
    $out=[];$masters=[];$duplicates=[];
    foreach($cells as $col=>$cell){
        $formula=(string)($cell['formula']??'');
        if($formula!=='')$out[$col]=$formula;
        if(($cell['type']??'')!=='shared'||$formula==='')continue;
        $si=(string)($cell['si']??'');$ref=(string)($cell['ref']??'');
        if(!ctype_digit($si)||!preg_match('/^([A-Z]{1,3})(\d+):([A-Z]{1,3})(\d+)$/D',$ref,$m))continue;
        $from=columnIndex($m[1]);$to=columnIndex($m[3]);
        if((int)$m[2]!==$row||(int)$m[4]!==$row||$from!==$col||$to<$from||$to>127)continue;
        $letter=indexToLetter($col);
        if(strtoupper(str_replace(' ','',$formula))!=='SUM('.$letter.$first.':'.$letter.$last.')')continue;
        if(isset($masters[$si]))$duplicates[$si]=true;
        $masters[$si]=[$from,$to];
    }
    foreach($cells as $col=>$cell){
        if(isset($out[$col])||($cell['type']??'')!=='shared'||!empty($cell['ref']))continue;
        $si=(string)($cell['si']??'');
        if(!ctype_digit($si)||isset($duplicates[$si])||!isset($masters[$si]))continue;
        [$from,$to]=$masters[$si];
        if($col<=$from||$col>$to)continue;
        $letter=indexToLetter($col);
        $out[$col]='SUM('.$letter.$first.':'.$letter.$last.')';
    }
    return $out;
}
function egLegacyControlFormulas(DOMDocument $x,array $table):array {
    $row=$table['controlFila'];$cells=[];
    foreach($x->getElementsByTagName('row') as $r){
        if((int)$r->getAttribute('r')!==$row)continue;
        foreach($r->childNodes as $c){
            if(!$c instanceof DOMElement||$c->localName!=='c')continue;
            if(!preg_match('/^([A-Z]{1,3})(\d+)$/D',$c->getAttribute('r'),$m)||(int)$m[2]!==$row)continue;
            $col=columnIndex($m[1]);if($col>127)continue;
            foreach($c->childNodes as $f){
                if(!$f instanceof DOMElement||$f->localName!=='f')continue;
                $cells[$col]=['formula'=>$f->textContent,'type'=>$f->getAttribute('t'),'si'=>$f->getAttribute('si'),'ref'=>$f->getAttribute('ref')];break;
            }
        }break;
    }
    return egLegacySharedSums($cells,$row,$table['encabezado']+1,$table['fin']);
}
function egLegacyTable(ZipArchive $zip,string $sheet):array {
    $x=readXml($zip,getWorksheetPath($zip,$sheet));
    if($x->getElementsByTagName('tablePart')->length>0){
        $r=egTable($zip,$sheet);
        if($r['encabezado']!==4)throw new RuntimeException('ENCABEZADO_HISTORICO_INVALIDO');
        return $r;
    }
    $filters=$x->getElementsByTagName('autoFilter');
    if($filters->length!==1)throw new RuntimeException('AUTOFILTRO_HISTORICO_AUSENTE');
    $r=egLegacyFilterRange($filters->item(0)->getAttribute('ref'));$r['formulasControl']=egLegacyControlFormulas($x,$r);return $r;
}
function egLegacyControl(array $f,array $v,array $fields,array $table,array $sum):bool {
    foreach(['importe','pagado','porPagar'] as $k){
        $col=$fields[$k]??null;if($col===null)return false;
        $letter=indexToLetter($col);
        $expected='SUM('.$letter.($table['encabezado']+1).':'.$letter.$table['fin'].')';
        $rawFormula=(string)($f[$col]??'');if($rawFormula==='')$rawFormula=(string)($table['formulasControl'][$col]??'');
        $formula=strtoupper(str_replace(['
        $value=$v[$col]??null;
        if($formula!==$expected||!is_numeric($value))return false;
        if(abs(egUnits($value)-$sum[$k])>5000)return false;
    }
    return true;
}
function egAudit(string $file,string $year):array {
    $zip=new ZipArchive();if($zip->open($file)!==true)throw new RuntimeException('Excel no válido.');
    try{$strings=readStrings($zip);$book=readXml($zip,'xl/workbook.xml');$names=[];foreach($book->getElementsByTagName('sheet') as $sheet)$names[]=$sheet->getAttribute('name');
        $months=[];$monthNames=['ENERO','FEBRERO','MARZO','ABRIL','MAYO','JUNIO','JULIO','AGOSTO','SEPTIEMBRE','OCTUBRE','NOVIEMBRE','DICIEMBRE'];$extra=[];$legacy=in_array($year,['2022','2023'],true);
        foreach($names as $sheet){$number=null;if($legacy)$number=egLegacyMonth($sheet,$year);else foreach($monthNames as $i=>$label)if(strtoupper(trim($sheet))===$label.' '.$year)$number=$i+1;if($number===null){$extra[]=$sheet;continue;}
            $month=$year.'-'.str_pad((string)$number,2,'0',STR_PAD_LEFT);if(isset($months[$month]))throw new RuntimeException('MES_EGRESOS_DUPLICADO');$table=$legacy?egLegacyTable($zip,$sheet):egTable($zip,$sheet);$headers=[];$rows=[];$sum=['importe'=>0,'pagado'=>0,'porPagar'=>0];$warnings=[];$errors=[];$fields=[];$filteredSubtotal=null;$controlOk=false;
            foreach(hsRows($zip,$sheet,$strings) as [$ri,$v,$f]){
                if($ri===$table['encabezado']){foreach($v as $col=>$label)$headers[strtoupper(trim((string)preg_replace('/\s+/u',' ',hsText($label))))]=$col;
                    foreach(['fecha'=>'FECHA','banco'=>'BANCO','tipoPago'=>'TIPO DE PAGO','empresa'=>'EMPRESA','rubro'=>'RUBRO','tipoGasto'=>'TIPO DE GASTO','beneficiario'=>'BENEFICIARIO','concepto'=>'CONCEPTO','importe'=>'IMPORTE','porPagar'=>'POR PAGAR','pagado'=>'PAGADO','tipoMov'=>'TIPO MOV','fechaPago'=>'FECHA PAGO'] as $key=>$label){if(!array_key_exists($label,$headers)){if($key==='banco'||($legacy&&($year==='2022'||$number===1)&&in_array($key,['tipoPago','empresa'],true))){$fields[$key]=null;continue;}throw new RuntimeException('Falta columna '.$label.' en '.$sheet);}$fields[$key]=$headers[$label];}if($legacy&&($year==='2022'||$number===1)&&!isset($headers['NEGOCIO']))throw new RuntimeException('NEGOCIO_HISTORICO_AUSENTE');if($legacy)$fields['negocio']=$headers['NEGOCIO']??null;continue;}
                if($ri<=$table['encabezado'])continue;
                if($ri>$table['fin']){if($ri===$table['fin']+1)$filteredSubtotal=['fila'=>$ri,'importe'=>$v[$fields['importe']]??null,'porPagar'=>$v[$fields['porPagar']]??null,'pagado'=>$v[$fields['pagado']]??null];if(isset($table['controlFila'])&&$ri===$table['controlFila'])$controlOk=egLegacyControl($f,$v,$fields,$table,$sum);break;}
                $benef=trim((string)($v[$fields['beneficiario']]??''));$concept=trim((string)($v[$fields['concepto']]??''));
                if($benef===''&&$concept===''){foreach(['importe','pagado','porPagar'] as $key)if(isset($v[$fields[$key]])&&trim((string)$v[$fields[$key]])!==''&&egUnits($v[$fields[$key]])!==0)$errors[]=['fila'=>$ri,'motivo'=>'Importe sin beneficiario o concepto'];continue;}
                $rowKey=($legacy?$year.'|':'').$sheet.'|'.$ri;$row=['id'=>'EXCEL-EGRESOS|'.$rowKey,'mes'=>$month,'mesHoja'=>$month,'hojaOrigen'=>$sheet,'filaOrigen'=>$ri,'claveRegistro'=>'EGRESOS|'.$rowKey,'fuenteOrigen'=>'excel_original_egresos','fuente'=>'RELACION DE PAGOS '.$year.'.xlsx'];
                foreach(['banco','tipoPago','empresa','rubro','tipoGasto','tipoMov'] as $key)$row[$key]=trim((string)($fields[$key]===null?'':($v[$fields[$key]]??'')));if($legacy)$row['negocio']=isset($fields['negocio'])?trim((string)($v[$fields['negocio']]??'')):null;$row['beneficiario']=$benef;$row['concepto']=$concept;$row['contexto']=$concept;
                foreach(['fecha','fechaPago'] as $key){$raw=$v[$fields[$key]]??null;$row[$key.'Original']=$raw;$row[$key]=hsDate($raw);if(!$row[$key]&&($key==='fecha'||trim((string)$raw)!==''))$warnings[]=['fila'=>$ri,'tipo'=>'fecha','campo'=>$key];}
                try{foreach(['importe','pagado','porPagar'] as $key){$raw=$v[$fields[$key]]??null;$units=egUnits($raw);$row[$key.'Micros']=$units;$row[$key]=$units/1000000;$row[$key.'Original']=$raw;$sum[$key]+=$units;}}
                catch(Throwable $e){$errors[]=['fila'=>$ri,'motivo'=>'Importe no numérico'];continue;}
                $difference=$row['importeMicros']-$row['pagadoMicros']-$row['porPagarMicros'];if(abs($difference)>11000)$warnings[]=['fila'=>$ri,'tipo'=>'descuadre_origen','diferenciaMicros'=>$difference];
                $row['estatus']=$row['porPagarMicros']>0?($row['pagadoMicros']>0?'Parcial':'Por pagar'):($row['pagadoMicros']>0?'Pagado':'Sin pago registrado');$rows[]=$row;
            }
            $check=['importe'=>0,'pagado'=>0,'porPagar'=>0];$ids=[];foreach($rows as $row){if(isset($ids[$row['claveRegistro']]))$errors[]=['motivo'=>'Clave duplicada'];$ids[$row['claveRegistro']]=true;foreach(array_keys($check) as $key)$check[$key]+=$row[$key.'Micros'];}if($check!==$sum)$errors[]=['motivo'=>'No coinciden totales del detalle'];
            if(isset($table['controlFila'])&&!$controlOk)$errors[]=['motivo'=>'SUM_HISTORICO_NO_CONCILIADO'];$absent=[];foreach(['banco'=>'BANCO','tipoPago'=>'TIPO DE PAGO','empresa'=>'EMPRESA'] as $k=>$label)if(($fields[$k]??null)===null)$absent[]=$label;$audit=['validado'=>!$errors,'registros'=>count($rows),'totalesMicros'=>$sum,'totales'=>array_map(fn($v)=>$v/1000000,$sum),'tablaOrigen'=>$table,'control'=>isset($table['controlFila'])?'AUTOFILTRO_COMPLETO_SUM_CONCILIADO':'TABLA_COMPLETA_SIN_FILTROS','subtotalVisibleExcel'=>$filteredSubtotal,'camposAusentes'=>$absent,'advertencias'=>$warnings,'errores'=>$errors];
            $months[$month]=['mes'=>$month,'auditoria'=>$audit,'movimientos'=>$rows,'hashContenido'=>hash('sha256',json_encode($rows,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR))];
        }if(!$months)throw new RuntimeException('No hay hojas mensuales de '.$year);if($legacy&&count($months)!==12)throw new RuntimeException('EJERCICIO_HISTORICO_INCOMPLETO');ksort($months);return ['meses'=>$months,'hojasAuxiliaresNoSumadas'=>$extra];
    }finally{$zip->close();}
}
const VE_BUILD = '20261119-ui-servicios-desde-excel-qa-1';
const VE_DRIVE_COMERCIAL = 'b!tzGM-V4TiUKbUyHUBBu214AiW7yUyvxPnueBG9lB85Wh0Tv-5FAnQqSNjE7rlEJv';
const VE_ITEM_COMERCIAL = '01ZBUZ3OT6NWPAZOQW5BDZ77XXJW7IQXPD';
const VE_DRIVE_COBRANZA = 'b!EAWNGReAT02APufy0uQPFnDnY1ILcuZGv2EfFdV9rplPAV4rL4C_QoZl8LbKac5c';
const VE_ITEM_CONTRATOS = '01E77UG3RSCUNOWXES7JGJHWKPBVXHOAE2';
const VE_YEAR = 2026;
const VE_MESES = [
    'ENERO'=>1,'FEBRERO'=>2,'MARZO'=>3,'ABRIL'=>4,
    'MAYO'=>5,'JUNIO'=>6,'JULIO'=>7,'AGOSTO'=>8,
    'SEPTIEMBRE'=>9,'OCTUBRE'=>10,'NOVIEMBRE'=>11,'DICIEMBRE'=>12
];
function veFuentes():array {
    return [
        'comercial'=>['drive'=>VE_DRIVE_COMERCIAL,'id'=>VE_ITEM_COMERCIAL,'name'=>'Ventas 2026.xlsx'],
        'contratos'=>['drive'=>VE_DRIVE_COBRANZA,'id'=>VE_ITEM_CONTRATOS,'name'=>'CONTRATOS.xlsx']
    ];
}
function veMes($v,int $year=VE_YEAR):?string {
    $s=hsText($v);
    if(preg_match('/^(20\d\d)-(0[1-9]|1[0-2])$/D',$s))return $s;
    if(preg_match('/^(\d\d?)$/D',$s)&& (int)$s>=1&&(int)$s<=12)
        return $year.'-'.str_pad($s,2,'0',STR_PAD_LEFT);
    foreach(VE_MESES as $key=>$month){
        if($s===$key)return $year.'-'.str_pad((string)$month,2,'0',STR_PAD_LEFT);
        if(preg_match('/^'.preg_quote($key,'/').'\s+(20\d\d)$/D',$s,$match))
            return $match[1].'-'.str_pad((string)$month,2,'0',STR_PAD_LEFT);
    }
    return null;
}
function veSheetNames(ZipArchive $zip):array {
    $xml=readXml($zip,'xl/workbook.xml');
    $out=[];
    foreach($xml->getElementsByTagName('sheet') as $element) {
        $name=(string)$element->getAttribute('name');
        if($name!=='')$out[]=$name;
    }
    if(!$out||count($out)>128)throw new RuntimeException('Catálogo de hojas inexistente o excesivo.');
    return $out;
}
function veNorm($s):string {
    return trim(preg_replace('/\s+/u',' ',hsText($s))??'');
}
/** Normaliza diferencias de acentos/puntuación, sin inventar alias de vendedores. */
function veClaveAsesor($name):string {
    $s=veNorm($name);
    $s=strtr($s,['Á'=>'A','É'=>'E','Í'=>'I','Ó'=>'O','Ú'=>'U','Ü'=>'U','Ñ'=>'N']);
    return trim((string)preg_replace('/[^\p{L}\p{N}]+/u',' ',$s));
}
/** Solo retira anotaciones parentéticas inequívocas de alta reciente para metas.
 * No modifica el nombre original ni crea equivalencias libres entre personas.
 */
function veClaveMetaAsesor($name):string {
    $s=veNorm($name);
    $s=preg_replace('/\s*\(\s*NUEV[AO]\s*\)\s*$/u','',$s)??$s;
    $key=veClaveAsesor($s);
    // Variación comprobada en el libro: hoja de ventas GRISCELDA, metas GRISELDA.
    return $key==='GRISCELDA'?'GRISELDA':$key;
}
function veHeaders(array $row):array {
    $cols=[];$dupes=[];
    foreach($row as $column=>$raw) {
        $name=trim((string)$raw);
        if($name==='')continue;
        if(isset($cols[$name]))$dupes[]=$name;
        $cols[$name]=(int)$column;
    }
    if($dupes)throw new RuntimeException('Encabezados duplicados: '.implode(', ',array_unique($dupes)));
    return $cols;
}
function vePick(array $row,array $header,string $name) {
    return isset($header[$name])?$row[$header[$name]]??null:null;
}
/**
 * METAS es la única fuente oficial por asesor (columna C); jamás consultar
 * METAS_BI o DASHBOARD. Las filas antiguas no deben sobrescribir las nuevas.
 *
 * El libro actual contiene dos series manuales: ENERO-MAYO (sin año) y
 * FEBRERO-DICIEMBRE (también sin año tras editarse el 13/nov/2026).
 * Sin fechas explícitas, solo se toma la única serie cronológica larga
 * FEBRERO-DICIEMBRE, anclada al libro 2026. ENERO queda sin atribución
 * histórica: no se inventa su año ni se mezclan metas de series distintas.
 *
 * Si vuelven a existir marcas de fecha explícitas (01/mm/2026), tienen
 * preferencia sobre la inferencia estructural y se respeta el año mostrado.
 */
function veMetasOriginales(ZipArchive $zip,array $ss):array {
    $blocks=[];$current=null;
    $groups=['MASTER','ELITE','SENIOR','JUNIOR','PRINCIPIANTE','ASESOR','TOTAL'];
    foreach(hsRows($zip,'METAS',$ss) as [$rn,$row,$formula]){
        $a=veNorm($row[0]??'');
        $date=hsDate($row[0]??null);
        $explicit=$date!==null&&substr($date,8,2)==='01';
        if($explicit||isset(VE_MESES[$a])){
            $monthNumber=$explicit?(int)substr($date,5,2):VE_MESES[$a];
            $blocks[]=['month'=>$monthNumber,'year'=>$explicit?(int)substr($date,0,4):null,
                'fila'=>$rn,'rows'=>[]];
            $current=count($blocks)-1;
            continue;
        }
        if($current===null||$a===''||in_array($a,$groups,true))continue;
        $value=$row[2]??null;
        if($value===null||trim((string)$value)==='')continue;
        $blocks[$current]['rows'][]=['asesor'=>$a,'valor'=>$value,'fila'=>$rn];
    }

    $chosen=[];$issues=[];$hasExplicit=false;$activeYear=null;
    foreach($blocks as $i=>$block){
        if($block['year']!==null){$hasExplicit=true;$activeYear=$block['year'];}
        if($activeYear===VE_YEAR)$chosen[]=$i;
    }
    if(!$hasExplicit){
        // Separa las series cuando el mes retrocede o se repite. Nunca
        // concatena metas de secuencias antiguas aunque tengan los mismos
        // encabezados. Solo la única serie larga que termina en diciembre
        // puede identificarse como la serie del libro 2026.
        $runs=[];$run=[];$previous=0;
        foreach($blocks as $i=>$block){
            if($run&&$block['month']<=$previous){$runs[]=$run;$run=[];}
            $run[]=$i;$previous=$block['month'];
        }
        if($run)$runs[]=$run;
        $candidates=array_values(array_filter($runs,static function(array $run)use($blocks):bool{
            $first=$blocks[$run[0]]['month'];
            $last=$blocks[$run[count($run)-1]]['month'];
            return count($run)>=8&&$first<=4&&$last===12;
        }));
        if(count($candidates)===1)$chosen=$candidates[0];
        else $issues[]=['codigo'=>'SERIE_METAS_2026_SIN_ANCLA_UNICA',
            'seriesCandidatas'=>count($candidates)];
    }
    $totals=[];$advisorGoals=[];$counts=[];
    if($chosen){
        $minMonth=min(array_map(static fn($i)=>$blocks[$i]['month'],$chosen));
        if($minMonth>1)$issues[]=['codigo'=>'ENERO_2026_SIN_ANCLA_CONFIRMADA'];
    }
    foreach($chosen as $i){
        $block=$blocks[$i];
        $month=sprintf('%04d-%02d',VE_YEAR,$block['month']);
        foreach($block['rows'] as $entry){
            try{$cents=hsCents($entry['valor']);}
            catch(Throwable $e){
                $issues[]=['codigo'=>'META_INVALIDA','mes'=>$month,'fila'=>$entry['fila']];
                continue;
            }
            $advisor=veClaveMetaAsesor($entry['asesor']);
            if($cents<0||$advisor===''){
                $issues[]=['codigo'=>'META_INVALIDA','mes'=>$month,'fila'=>$entry['fila']];
                continue;
            }
            if(isset($advisorGoals[$month][$advisor])){
                $issues[]=['codigo'=>'ASESOR_META_DUPLICADA','mes'=>$month,'fila'=>$entry['fila']];
                continue;
            }
            $advisorGoals[$month][$advisor]=$cents;
            $totals[$month]=($totals[$month]??0)+$cents;
            $counts[$month]=($counts[$month]??0)+1;
        }
    }
    ksort($totals);
    return ['fuente'=>'METAS','totalesCentavos'=>$totals,
        'registrosPorMes'=>$counts,'incidencias'=>$issues,'_asesores'=>$advisorGoals];
}
function veNumeroUnidades($raw):float {
    if($raw===null)return 0.0;
    // Excel guarda un NBSP U+00A0 en AGOSTO!H22: trim() no lo elimina.
    $s=preg_replace('/[\x{00A0}\x{202F}\x{2007}\x{FEFF}]/u',' ',(string)$raw);
    if($s===null)throw new RuntimeException('Unidad con UTF-8 inválido.');
    $s=trim($s);
    if($s==='')return 0.0;
    if(!is_numeric($s)||(float)$s<0)throw new RuntimeException('Unidades no numéricas.');
    return (float)$s;
}
/**
 * Origen de ventas: ENERO ... DICIEMBRE, columna G por asesor.
 * Semanas B:F son controles de conciliación, nunca movimientos adicionales.
 */
/**
 * Fuentes manuales de control de Dirección dentro del Excel ORIGINAL:
 *   PPTO PREVISIÓN 2026: fila VENTA PROYECTADA y referencia VENTAS 2025.
 *   PPTO UI 2026: meta aprobada = 90% de PROYECCIÓN VENTA 2026
 *                  (regla conciliada con los 12 meses del presupuesto 2026).
 *   UI: venta comercial de Uso Inmediato 2026 y referencia de 2025.
 *
 * Son valores de MES COMPLETO / acumulado mensual: no acreditan una fecha diaria.
 * Nunca se consultan DASHBOARD ni METAS_BI de Power Automate.
 * Los importes se expresan siempre en centavos enteros.
 */
function vePresupuestoDireccionOriginal(ZipArchive $zip,array $ss,array $sheets):array {
    $required=['PPTO PREVISIÓN 2026','PPTO UI 2026','UI'];
    $present=array_values(array_intersect($required,$sheets));
    // Los fixtures antiguos de Ventas solo traen meses y METAS personales.
    if(!$present)return [];
    if(count($present)!==count($required))
        throw new RuntimeException('Presupuesto de Dirección incompleto en el Excel original.');

    $prevision=[];$historico=[];$proyeccionUi=[];$ui=[];
    foreach(hsRows($zip,'PPTO PREVISIÓN 2026',$ss) as [$rn,$row,$formula]){
        $label=veNorm($row[0]??null);
        if($label!=='VENTA PROYECTADA'&&$label!=='VENTAS 2025')continue;
        foreach(VE_MESES as $nombre=>$indice){
            $value=veImporteContrato($row[$indice]??null);
            if($value===null||$value<0)
                throw new RuntimeException('Presupuesto incompleto: '.$label.' '.$nombre);
            $mes=sprintf('%04d-%02d',VE_YEAR,$indice);
            if($label==='VENTA PROYECTADA'){
                // Los presupuestos oficiales se presentan en pesos enteros.
                $prevision[$mes]=intdiv($value+50,100)*100;
            }else{$historico[$mes]=$value;}
        }
    }
    foreach(hsRows($zip,'PPTO UI 2026',$ss) as [$rn,$row,$formula]){
        $nombre=veNorm($row[1]??null);
        if(!isset(VE_MESES[$nombre]))continue;
        $mes=sprintf('%04d-%02d',VE_YEAR,VE_MESES[$nombre]);
        $value=veImporteContrato($row[6]??null);
        if($value===null||$value<0)
            throw new RuntimeException('Proyección UI inválida: '.$mes);
        // 90% de la proyección, redondeado al peso comercial; no suma de asesores.
        $proyeccionUi[$mes]=intdiv($value*9+500,1000)*100;
    }
    foreach(hsRows($zip,'UI',$ss) as [$rn,$row,$formula]){
        $nombre=veNorm($row[2]??null);
        if(!isset(VE_MESES[$nombre]))continue;
        $mes=sprintf('%04d-%02d',VE_YEAR,VE_MESES[$nombre]);
        $v2025=veImporteContrato($row[3]??null);
        $v2026=veImporteContrato($row[6]??null);
        if($v2025===null||$v2025<0||($v2026!==null&&$v2026<0))
            throw new RuntimeException('Venta UI de origen inválida: '.$mes);
        $ui[$mes]=['2025'=>$v2025,'2026'=>$v2026];
    }
    if(count($prevision)!==12||count($historico)!==12||
       count($proyeccionUi)!==12||count($ui)!==12)
        throw new RuntimeException('Faltan meses en los presupuestos originales.');
    $result=[];
    foreach(VE_MESES as $nombre=>$indice){
        $mes=sprintf('%04d-%02d',VE_YEAR,$indice);
        $result[$mes]=[
            'metaDireccionCentavos'=>$prevision[$mes],
            'metaUiDireccionCentavos'=>$proyeccionUi[$mes],
            'uiVentasCentavos'=>$ui[$mes]['2026'],
            'ventas2025Centavos'=>$historico[$mes],
            'uiVentas2025Centavos'=>$ui[$mes]['2025'],
            'referencia2025MesCompleto'=>true
        ];
    }
    return $result;
}


/**
 * UI_DETALLE, hoja OPCIONAL capturada en Ventas 2026.xlsx.
 * Mismos campos de la fuente operativa usada en producción:
 * fecha del servicio, origen, clasificación, asesor, Precio_Venta y
 * Precio_Total_Servicio. No consulta BI_Servicios ni CONTRATOS.
 *
 * La hoja UI de totales mensuales se conserva como REFERENCIA, no como
 * sustituto de las operaciones individuales. Sin esta hoja no es posible
 * reproducir la fórmula operativa a partir de los dos libros originales.
 */
function veFechaServicioUi($raw):string {
    if(is_numeric($raw)&&!is_bool($raw)&&!is_string($raw)){
        $days=(float)$raw;
        if($days<36526||$days>73050||floor($days)!==$days)
            throw new RuntimeException('Fecha Excel UI fuera de rango.');
        return (new DateTimeImmutable('1899-12-30',new DateTimeZone('UTC')))
            ->modify('+'.(int)$days.' days')->format('Y-m-d');
    }
    $value=trim((string)$raw);
    if(!preg_match('/^(20\d\d)-(0[1-9]|1[0-2])-([0-3]\d)$/D',$value,$m)||
       !checkdate((int)$m[2],(int)$m[3],(int)$m[1]))
       throw new RuntimeException('FECHA_SERVICIO debe ser ISO 2026-MM-DD o fecha Excel.');
    return $value;
}
function veUiDetalleOriginal(ZipArchive $zip,array $ss,array $sheets):array {
    $empty=['disponible'=>false,'registros'=>[],'meses'=>[],
        'fuente'=>'UI_DETALLE','sinDatos'=>true];
    if(!in_array('UI_DETALLE',$sheets,true))return $empty;
    $required=['FECHA_SERVICIO','NUMERO_SERVICIO','REFERENCIA_CONTRATO','ORIGEN',
        'PREVISION_USO_INMEDIATO','ASESOR','PRECIO_VENTA','PRECIO_TOTAL_SERVICIO'];
    $cols=null;$rows=[];$stats=[];$keys=[];
    foreach(hsRows($zip,'UI_DETALLE',$ss) as [$rn,$row,$formulas]){
        if($cols===null){
            $head=[];
            foreach($row as $idx=>$val){
                $label=veNorm($val);
                if($label!=='')$head[$label]=(int)$idx;
            }
            if(isset($head['FECHA_SERVICIO'],$head['NUMERO_SERVICIO'],
               $head['REFERENCIA_CONTRATO'],$head['ORIGEN'])){
                foreach($required as $field)
                    if(!array_key_exists($field,$head))
                        throw new RuntimeException('Falta columna UI_DETALLE '.$field);
                $cols=$head;
                continue;
            }
            if($rn>10)throw new RuntimeException('Cabecera UI_DETALLE ausente.');
            continue;
        }
        $get=static fn(string $key)=>$row[$cols[$key]]??null;
        $rawFields=array_map($get,$required);
        if(count(array_filter($rawFields,static fn($v)=>
            $v!==null&&trim((string)$v)!==''))===0)continue;
        $fecha=veFechaServicioUi($get('FECHA_SERVICIO'));
        if(substr($fecha,0,4)!==(string)VE_YEAR)
            throw new RuntimeException('UI_DETALLE contiene periodo fuera de 2026.');
        $month=substr($fecha,0,7);
        $origin=veClaveAsesor($get('ORIGEN'));
        if(!in_array($origin,['CAPILLAS','PARQUE'],true))
            throw new RuntimeException('ORIGEN UI distinto a Capillas/Parque.');
        $class=veClaveAsesor($get('PREVISION_USO_INMEDIATO'));
        if(!in_array($class,['USO INMEDIATO','PREVISION'],true))
            throw new RuntimeException('Clasificacion UI de origen no reconocida.');
        $id=trim((string)$get('NUMERO_SERVICIO'));
        $reference=trim((string)$get('REFERENCIA_CONTRATO'));
        if($id===''||$reference==='')
            throw new RuntimeException('UI_DETALLE requiere servicio y referencia.');
        $uniq=$month.'|'.$origin.'|'.veNorm($id);
        if(isset($keys[$uniq]))throw new RuntimeException('UI_DETALLE contiene servicio duplicado.');
        $keys[$uniq]=true;
        if($class==='PREVISION')continue;
        $amountField=$origin==='CAPILLAS'?'PRECIO_VENTA':'PRECIO_TOTAL_SERVICIO';
        $amount=veImporteContrato($get($amountField));
        if($amount===null||$amount<0)
            throw new RuntimeException('Precio UI invalido para '.$origin);
        $advisor=trim((string)$get('ASESOR'))?:'Sin asesor';
        $rec=[
            'id'=>'UI_DETALLE_XLSX|'.hash('sha256',$uniq),
            'mes'=>$month,'fechaServicio'=>$fecha,
            'origen'=>$origin==='CAPILLAS'?'Capillas':'Parque',
            'numeroServicio'=>$id,'referenciaContrato'=>$reference,
            'asesor'=>$advisor,'previsionUsoInmediato'=>'Uso Inmediato',
            'precioVenta'=>$origin==='CAPILLAS'?$amount/100:null,
            'precioTotalServicio'=>$origin==='PARQUE'?$amount/100:null,
            'montoUiCentavos'=>$amount,
            'fuenteOrigen'=>'excel_ui_detalle','filaOrigen'=>$rn
        ];
        $rows[]=$rec;
        if(!isset($stats[$month]))
            $stats[$month]=['registros'=>0,'ventasCentavos'=>0,
                'capillas'=>0,'parque'=>0];
        $stats[$month]['registros']++;
        $stats[$month]['ventasCentavos']+=$amount;
        $stats[$month][strtolower($origin)]++;
    }
    if($cols===null)throw new RuntimeException('UI_DETALLE sin cabeceras.');
    foreach($stats as $m=>$st)
        if($st['ventasCentavos']<0||!is_int($st['ventasCentavos']))
            throw new RuntimeException('UI_DETALLE con total invalido.');
    return ['disponible'=>true,'registros'=>$rows,'meses'=>$stats,
        'fuente'=>'UI_DETALLE','sinDatos'=>!$rows];
}

function veParseComercialOriginal(string $filename):array {
    $zip=new ZipArchive();
    if($zip->open($filename,ZipArchive::CHECKCONS)!==true)
        throw new RuntimeException('Ventas 2026.xlsx incompleto.');
    try{
        $sheets=veSheetNames($zip);$ss=readStrings($zip);
        if(!in_array('METAS',$sheets,true))throw new RuntimeException('Hoja METAS ausente.');
        $metas=veMetasOriginales($zip,$ss);
        $presupuesto=vePresupuestoDireccionOriginal($zip,$ss,$sheets);
        $uiDetalle=veUiDetalleOriginal($zip,$ss,$sheets);
        $rows=[];$stats=[];$issues=[];
        foreach(VE_MESES as $sheet=>$number){
            if(!in_array($sheet,$sheets,true))continue;
            $month=sprintf('%04d-%02d',VE_YEAR,$number);
            $header=false;$summary=false;$total=0;$weekly=0;$count=0;$duplicates=[];
            $diffAdvisors=0;$missingGoals=0;
            foreach(hsRows($zip,$sheet,$ss) as [$rn,$v,$formula]){
                if($rn===2){
                    if(veNorm($v[0]??'')!=='ASESOR'||
                       !str_contains(veNorm($v[6]??''),'MONTO TOTAL'))
                        throw new RuntimeException('Cabecera mensual inesperada: '.$sheet);
                    $header=true;
                    continue;
                }
                if($rn<4)continue;
                $label=trim((string)($v[0]??''));$upper=veNorm($label);
                $g=veImporteContrato($v[6]??null);
                if($upper==='TOTAL'||($upper===''&&$g!==null&&$count>0&&abs($g-$total)<=1)){
                    $summary=true;
                    if($g===null||abs($g-$total)>1)$issues[]=['codigo'=>'TOTAL_INCONSISTENTE','mes'=>$month,'fila'=>$rn];
                    break;
                }
                if($upper===''){continue;}
                if(in_array($upper,['YA CON DEPOSITO','SOLICITUDES FIRMADAS'],true))break;
                if($g===null){
                    $issues[]=['codigo'=>'IMPORTE_MENSUAL_INVALIDO','mes'=>$month,'fila'=>$rn];
                    continue;
                }
                $advisor=veClaveAsesor($label);
                if(isset($duplicates[$advisor])){
                    $issues[]=['codigo'=>'ASESOR_REPETIDO','mes'=>$month,'fila'=>$rn];continue;
                }
                $duplicates[$advisor]=true;$week=0;
                foreach([1,2,3,4,5] as $col){
                    if(!isset($v[$col])||trim((string)$v[$col])==='')continue;
                    $part=veImporteContrato($v[$col]);
                    if($part===null)throw new RuntimeException('Importe semanal inválido en '.$sheet.'!'.$rn);
                    $week+=$part;
                }
                if($g!==$week)$diffAdvisors++;
                $weekly+=$week;$total+=$g;$count++;
                $meta=$metas['_asesores'][$month][veClaveMetaAsesor($label)]??null;
                if($meta===null)$missingGoals++;
                $rows[]=[
                    'id'=>'VENTAS_XLSX|'.hash('sha256',$month.'|'.$advisor),
                    'mes'=>$month,'fecha'=>$month.'-01','fechaExactaDisponible'=>false,
                    'asesor'=>$label,'tipoRegistro'=>'Mensual','fuente'=>'Ventas 2026',
                    'montoVenta'=>$g/100,'metaMensual'=>$meta===null?null:$meta/100,
                    'serviciosAf'=>veNumeroUnidades($v[7]??null),
                    'serviciosCh'=>veNumeroUnidades($v[8]??null),
                    'propiedades'=>veNumeroUnidades($v[9]??null),
                    'nichos'=>veNumeroUnidades($v[15]??null),
                    'tsTsc'=>veNumeroUnidades($v[21]??null),
                    'totalUnidades'=>veNumeroUnidades($v[22]??null),
                    'hojaOrigen'=>$sheet,'filaOrigen'=>$rn
                ];
            }
            if(!$header||!$summary)$issues[]=['codigo'=>'MES_SIN_TOTAL_VALIDO','mes'=>$month];
            $stats[$month]=[
                'registros'=>$count,'ventasCentavos'=>$total,'semanasCentavos'=>$weekly,
                'diferenciaCentavos'=>$total-$weekly,
                'asesoresConDiferenciaSemanal'=>$diffAdvisors,
                'metaDisponible'=>isset($metas['totalesCentavos'][$month]),
                'metaCentavos'=>$metas['totalesCentavos'][$month]??null,
                'asesoresSinMeta'=>$missingGoals,
                'metaDireccionCentavos'=>$presupuesto[$month]['metaDireccionCentavos']??null,
                'metaUiDireccionCentavos'=>$presupuesto[$month]['metaUiDireccionCentavos']??null,
                'uiVentasCentavos'=>$presupuesto[$month]['uiVentasCentavos']??null,
                'ventas2025Centavos'=>$presupuesto[$month]['ventas2025Centavos']??null,
                'uiVentas2025Centavos'=>$presupuesto[$month]['uiVentas2025Centavos']??null,
                'referencia2025MesCompleto'=>$presupuesto[$month]['referencia2025MesCompleto']??false
            ];
        }
        if(!$rows)throw new RuntimeException('Sin registros originales de ventas.');
        $publicGoals=$metas;unset($publicGoals['_asesores']);
        return ['registros'=>$rows,'uiDetalle'=>$uiDetalle['registros'],'auditoria'=>[
            'fuentes'=>['meses_originales','METAS'],'registros'=>count($rows),
            'meses'=>$stats,'metas'=>$publicGoals,
            'uiDetalle'=>['disponible'=>$uiDetalle['disponible'],
                'sinDatos'=>$uiDetalle['sinDatos'],'meses'=>$uiDetalle['meses']],
            'presupuestoDireccion'=>['fuentes'=>['PPTO PREVISIÓN 2026','PPTO UI 2026','UI'],
                'reglaMetaUi'=>'90_POR_CIENTO_DE_PROYECCION_REDONDEADA_AL_PESO',
                'disponible'=>(bool)$presupuesto],
            'incidencias'=>$issues,
            'listoParaActivar'=>false // Falta conciliación contractual y metas incompletas.
        ]];
    }finally{$zip->close();}
}
function veAuditVentas(string $filename):array {
    return veParseComercialOriginal($filename)['auditoria'];
}
function veLeerRegistrosComercial(string $filename):array {
    return veParseComercialOriginal($filename)['registros'];
}
/**
 * Fecha original: no hay una columna fija en las tres sucursales. La hoja
 * CHURUBUSCO usa principalmente AC:AE, LOTES y AGUA FRIA usan AA:AC;
 * algunas filas intercambian esos grupos. Nunca usar año de una cabecera
 * de mes ni inferir fecha del índice de fila.
 */
function veFechaContratoOriginal(array $v):array {
    $dates=[];
    foreach([26,28] as $dayColumn){
        $d=$v[$dayColumn]??null;
        $monthName=veNorm($v[$dayColumn+1]??'');
        $year=$v[$dayColumn+2]??null;
        if(!is_numeric($d)||!is_numeric($year)||!isset(VE_MESES[$monthName]))continue;
        $day=(int)$d;$y=(int)$year;$m=VE_MESES[$monthName];
        if((float)$d!==(float)$day||(float)$year!==(float)$y||$y<2000||$y>2100||!checkdate($m,$day,$y))continue;
        $dt=sprintf('%04d-%02d-%02d',$y,$m,$day);
        $dates[$dt]=indexToLetter($dayColumn);
    }
    if(count($dates)===1)return ['fecha'=>array_key_first($dates),'columna'=>reset($dates),'ambigua'=>false];
    return ['fecha'=>null,'columna'=>null,'ambigua'=>count($dates)>1];
}
function veImporteContrato($value):?int {
    if($value===null||is_bool($value))return null;
    $text=trim((string)$value);
    $text=str_replace(["\xc2\xa0","\u{00A0}",'$',' ',",","\t","\r","\n"],'',$text);
    if($text===''||$text==='-'||$text==='–'||$text==='—')return null;
    if(preg_match('/^\((.*)\)$/D',$text,$m))$text='-'.$m[1];
    try{return hsCents($text);}
    catch(Throwable $e){return null;}
}
/** Código estable. Conserva la clave, pero aparta anotaciones como CANCELADO. */
function veNumeroContratoCanonico($number):string {
    $s=veNorm($number);
    $s=preg_replace('/^PENDIENTE[\s-]+/u','',$s)??$s;
    $s=preg_replace('/\s*\/{2}.*$/u','',$s)??$s;
    if(preg_match('/^([A-Z]{1,4}-[A-Z0-9\/-]*\d[A-Z0-9\/-]*)/u',$s,$m))
        return rtrim($m[1],'-/');
    return $s;
}
function veClaveContrato(string $sheet,$num,$ref):string {
    return hash('sha256',veNorm($sheet).'|'.veNumeroContratoCanonico($num).'|'.veNorm($ref));
}
/**
 * Clasificación conservadora: SIN MARCA NO SIGNIFICA VIGENTE.
 * Los comentarios de B pueden señalar cancelación o corrección de un contrato.
 */
function veEstadoTextoContrato($number):string {
    $s=veNorm($number);
    if(preg_match('/CANCELAD|SE\s+CANCELA|ANULAD|RESCISI|DEVOLUC/u',$s))
        return 'CANCELACION_EXPLICITA';
    if(preg_match('/PENDIENTE|POR\s+ASIGNAR|POR\s+DEFINIR/u',$s))
        return 'PENDIENTE_DE_VALIDACION';
    if(preg_match('/ANTES|AHORA|CORREGID|CAMBIO|REASIGNAD/u',$s))
        return 'NOTA_DE_MODIFICACION';
    return 'SIN_ESTADO_DE_VIGENCIA';
}
/**
 * Una lectura sobre las tres hojas ORIGINALES. No consulta hojas generadas.
 * - audit=true, details=false: estadísticas sin información personal.
 * - details=true, $month: contratos del mes con anotaciones de incertidumbre.
 * Filas idénticas se colapsan por clave, pero divergencias de fecha, precio o
 * servicio no se resuelven arbitrariamente.
 */
function veProcesarContratosOriginales(string $filename,?string $month=null,bool $details=false):array {
    if($month!==null&&!preg_match('/^20\d\d(?:-(0[1-9]|1[0-2]))?$/D',$month))
        throw new InvalidArgumentException('Mes de contratos inválido.');
    $zip=new ZipArchive();
    if($zip->open($filename,ZipArchive::CHECKCONS)!==true)
        throw new RuntimeException('Libro de contratos no íntegro.');
    try{
        $sheets=veSheetNames($zip);$ss=readStrings($zip);
        $names=['LOTES','CHURUBUSCO','AGUA FRIA'];
        $missing=array_values(array_diff($names,$sheets));
        if($missing)throw new RuntimeException('Hojas originales ausentes: '.implode(', ',$missing));
        $groups=[];$counts=[];$perMonth=[];$candidates=0;
        $noDate=0;$noReference=0;$noPrice=0;$rawCancelled=0;
        foreach($names as $sheet){
            $metrics=['candidatos'=>0,'sinFecha'=>0,'sinReferencia'=>0,
                'importeNoNumerico'=>0,'cancelacionesExplicitadas'=>0,
                'años'=>[]];
            foreach(hsRows($zip,$sheet,$ss) as [$rn,$row,$formulas]){
                $raw=trim((string)($row[1]??''));
                if(!preg_match('/[A-Z]{1,4}-[A-Z0-9\/-]*\d/i',$raw)||
                    str_contains($raw,'****'))continue;
                $reference=veNorm($row[2]??'');
                $status=veEstadoTextoContrato($raw);
                $date=veFechaContratoOriginal($row);
                $amount=veImporteContrato($row[25]??null);
                $service=veNorm($row[19]??'');
                $product=veNorm($row[20]??'');
                $candidates++;$metrics['candidatos']++;
                if($reference===''){$noReference++;$metrics['sinReferencia']++;}
                if($date['fecha']===null){$noDate++;$metrics['sinFecha']++;}
                if($amount===null){$noPrice++;$metrics['importeNoNumerico']++;}
                if($status==='CANCELACION_EXPLICITA'){
                    $rawCancelled++;$metrics['cancelacionesExplicitadas']++;
                }
                $part=$date['fecha']===null?null:substr($date['fecha'],0,7);
                if($part!==null){
                    $year=substr($part,0,4);
                    $metrics['años'][$year]=($metrics['años'][$year]??0)+1;
                    if(!isset($perMonth[$part]))$perMonth[$part]=[
                        'candidatos'=>0,'porHoja'=>[],'importeNominalCandidatosCentavos'=>0,
                        'importesSinValor'=>0,'marcasCancelacion'=>0
                    ];
                    $m=&$perMonth[$part];
                    $m['candidatos']++;
                    $m['porHoja'][$sheet]=($m['porHoja'][$sheet]??0)+1;
                    if($amount===null)$m['importesSinValor']++;
                    else $m['importeNominalCandidatosCentavos']+=$amount;
                    if($status==='CANCELACION_EXPLICITA')$m['marcasCancelacion']++;
                    unset($m);
                }
                $key=veClaveContrato($sheet,$raw,$reference);
                $fingerprint=hash('sha256',($date['fecha']??'SIN_FECHA').'|'.
                    ($amount===null?'SIN_IMPORTE':(string)$amount).'|'.$service.'|'.$product);
                $want=$details&&($month===null||$part===$month||
                    (strlen($month)===4&&str_starts_with((string)$part,$month.'-')));
                $record=null;
                if($want){
                    $customer=trim(implode(' ',array_filter(array_map(
                        static fn($v)=>trim((string)($v??'')),
                        [$row[3]??null,$row[4]??null,$row[5]??null]
                    ),static fn($v)=>$v!=='')));
                    $record=[
                        'id'=>'CONTRATO_XLSX|'.$key,
                        'fuente'=>'CONTRATOS','hojaOrigen'=>$sheet,
                        'origen'=>'CONTRATOS_ORIGINALES',
                        'numeroContrato'=>$raw,'referencia'=>$reference,
                        'fecha'=>$date['fecha'],'fechaContrato'=>$date['fecha'],'mes'=>$part,
                        'cliente'=>$customer,'tipoServicio'=>trim((string)($row[19]??'')),
                        'claveProducto'=>trim((string)($row[20]??'')),
                        'descripcionProducto'=>trim((string)($row[21]??'')),
                        'importeContrato'=>$amount===null?null:$amount/100,
                        // Evitar por construcción que se sume a los KPI de Comercial.
                        'montoVenta'=>null,'total'=>null,
                        'aportaTotalComercial'=>false,
                        'filaOrigen'=>$rn,
                        'estadoFuente'=>$status
                    ];
                }
                if(!isset($groups[$key])){
                    $groups[$key]=['huella'=>$fingerprint,'cantidad'=>1,
                        'conflicto'=>false,'cancelacion'=>$status==='CANCELACION_EXPLICITA',
                        'pendiente'=>$status==='PENDIENTE_DE_VALIDACION',
                        'nota'=>$status==='NOTA_DE_MODIFICACION',
                        'sinFecha'=>$date['fecha']===null,'sinReferencia'=>$reference==='',
                        'sinImporte'=>$amount===null,'ambiguaFecha'=>$date['ambigua'],
                        'registros'=>$record,'mesOriginal'=>$part,
                        'importeOriginal'=>$amount];
                }else{
                    $g=&$groups[$key];
                    $g['cantidad']++;
                    if($g['huella']!==$fingerprint)$g['conflicto']=true;
                    $g['cancelacion']=$g['cancelacion']||$status==='CANCELACION_EXPLICITA';
                    $g['pendiente']=$g['pendiente']||$status==='PENDIENTE_DE_VALIDACION';
                    $g['nota']=$g['nota']||$status==='NOTA_DE_MODIFICACION';
                    $g['sinFecha']=$g['sinFecha']||$date['fecha']===null;
                    $g['sinReferencia']=$g['sinReferencia']||$reference==='';
                    $g['sinImporte']=$g['sinImporte']||$amount===null;
                    $g['ambiguaFecha']=$g['ambiguaFecha']||$date['ambigua'];
                    if($g['registros']===null&&$record!==null)$g['registros']=$record;
                    unset($g);
                }
            }
            ksort($metrics['años']);$counts[$sheet]=$metrics;
        }
        $duplicates=0;$exactDuplicates=0;$conflictGroups=0;$uncertain=0;
        $rows=[];$ignoredKeys=0;$ignoredRows=0;
        foreach($groups as $entry){
            $repeated=$entry['cantidad']>1;
            if($repeated){
                $ignoredKeys++;$ignoredRows+=$entry['cantidad'];
                $duplicates+=$entry['cantidad']-1;
                if($entry['conflicto'])$conflictGroups++;
                else $exactDuplicates+=$entry['cantidad']-1;
            }
            if($entry['cancelacion']||$entry['pendiente']||$entry['nota']||
               $entry['conflicto']||$entry['sinFecha']||$entry['sinReferencia']||
               $entry['sinImporte']||$entry['ambiguaFecha'])$uncertain++;
            if($entry['mesOriginal']!==null){
                $m=&$perMonth[$entry['mesOriginal']];
                if($repeated){
                    $m['filasRepetidasIgnoradas']=($m['filasRepetidasIgnoradas']??0)+$entry['cantidad'];
                }else{
                    $m['contratosUnicosNoRepetidos']=($m['contratosUnicosNoRepetidos']??0)+1;
                    if($entry['importeOriginal']!==null)
                        $m['importeNominalSinRepetidosCentavos']=
                            ($m['importeNominalSinRepetidosCentavos']??0)+$entry['importeOriginal'];
                }
                unset($m);
            }
            // Todos los registros con clave repetida se ignoran temporalmente.
            // No elegir arbitrariamente el primero ni el ultimo.
            if($repeated)continue;
            if($details&&$entry['registros']!==null){
                $item=$entry['registros'];
                $item['repeticionesOrigen']=$entry['cantidad'];
                $item['duplicadoIdentico']=$repeated&&!$entry['conflicto'];
                $item['estadoFuente']=$entry['cancelacion']?'CANCELACION_EXPLICITA':
                    ($entry['conflicto']?'CLAVE_CON_DATOS_CONFLICTIVOS':
                    ($entry['pendiente']?'PENDIENTE_DE_VALIDACION':
                    ($entry['nota']?'NOTA_DE_MODIFICACION':'SIN_ESTADO_DE_VIGENCIA')));
                $item['integridad']=$entry['conflicto']||$entry['ambiguaFecha']?
                    'REQUIERE_CONCILIACION':($entry['sinFecha']||$entry['sinReferencia']||
                    $entry['sinImporte']?'INCOMPLETO':'ESTRUCTURALMENTE_VALIDO');
                // No afirmar "vigente" a partir de ausencia de texto de cancelación.
                $item['ventaVigenteConfirmada']=false;
                if($entry['conflicto'])$item['importeContrato']=null;
                $rows[]=$item;
            }
        }
        ksort($perMonth);
        $audit=[
            'origen'=>'HOJAS_ORIGINALES_CONTRATOS',
            'origenes'=>$names,'registrosCandidatos'=>$candidates,
            'clavesUnicas'=>count($groups),
            'repeticionesDetectadas'=>$duplicates,
            'repeticionesIdenticas'=>$exactDuplicates,
            'gruposRepetidosIgnorados'=>$ignoredKeys,
            'filasRepetidasIgnoradas'=>$ignoredRows,
            'clavesUnicasNoRepetidas'=>count($groups)-$ignoredKeys,
            'gruposConDatosConflictivos'=>$conflictGroups,
            'sinFecha'=>$noDate,'sinReferencia'=>$noReference,
            'importesNoNumericos'=>$noPrice,
            'cancelacionesExplicitas'=>$rawCancelled,
            'gruposConIncidencias'=>$uncertain,
            'porHoja'=>$counts,'porMes'=>$perMonth,
            'criterio'=>'Contrato/referencia identifica un expediente; ningún contrato se suma al monto vendido por asesor.',
            'listoParaActivar'=>false
        ];
        return ['auditoria'=>$audit,'registros'=>$rows];
    }finally{$zip->close();}
}
/** Cache privada para 2026, excluyendo todos los contratos de clave repetida. */
function veLeerContratosAnio(string $filename,int $year=VE_YEAR):array {
    if($year!==VE_YEAR)throw new InvalidArgumentException('Anio fuera de alcance QA.');
    return veProcesarContratosOriginales($filename,(string)$year,true)['registros'];
}
function veAuditContratos(string $filename):array {
    return veProcesarContratosOriginales($filename,null,false)['auditoria'];
}
/** Detalle de un mes para vistas de contratos; nunca sumar al KPI de ventas. */
function veLeerContratosOriginales(string $filename,string $month):array {
    return veProcesarContratosOriginales($filename,$month,true)['registros'];
}
/**
 * Comparación diagnóstica de fuentes NO aditivas. No se exige igualdad:
 * Comercial registra ventas mensuales por asesor; Cobranza expedientes.
 */
function veConciliarFuentesOriginales(?array $comercial,?array $contracts):array {
    if(!is_array($comercial)||!is_array($contracts)||
       !isset($comercial['meses'])||!isset($contracts['porMes']))
        return ['estado'=>'SIN_COMPARACION','sumarAmbasFuentes'=>false,'meses'=>[]];
    $months=array_unique(array_merge(array_keys($comercial['meses']),
                                      array_keys($contracts['porMes'])));
    sort($months,SORT_STRING);$items=[];
    foreach($months as $month){
        $sales=$comercial['meses'][$month]??null;
        $contract=$contracts['porMes'][$month]??null;
        if($sales===null&&$contract===null)continue;
        $items[$month]=[
            'mes'=>$month,
            'ventasComercialCentavos'=>$sales['ventasCentavos']??null,
            'contratosCandidatos'=>$contract['candidatos']??0,
            'contratosUnicosNoRepetidos'=>$contract['contratosUnicosNoRepetidos']??0,
            'filasRepetidasIgnoradas'=>$contract['filasRepetidasIgnoradas']??0,
            'contratosPorOrigen'=>$contract['porHoja']??[],
            'importeNominalContratosCentavos'=>$contract['importeNominalCandidatosCentavos']??null,
            'importeNominalSinRepetidosCentavos'=>$contract['importeNominalSinRepetidosCentavos']??null,
            'diferenciaSoloDiagnosticaCentavos'=>$sales!==null&&$contract!==null?
                ($sales['ventasCentavos']-$contract['importeNominalCandidatosCentavos']):null,
            'sumarAmbasFuentes'=>false
        ];
    }
    return ['estado'=>'ORIGENES_COMPLEMENTARIOS','sumarAmbasFuentes'=>false,
        'prohibidoSumaComercialMasContratos'=>true,'meses'=>$items,
        'nota'=>'No son dos listados de ventas a sumar: uno es mensual Comercial y otro detalle de expedientes, con fechas y condiciones distintas.'];
}
/** Descarga solo los dos IDs permitidos. No muestra datos personales ni contenido del libro. */
,' '],'',ltrim($rawFormula,'=')));
        $value=$v[$col]??null;
        if($formula!==$expected||!is_numeric($value))return false;
        if(abs(egUnits($value)-$sum[$k])>5000)return false;
    }
    return true;
}
function egAudit(string $file,string $year):array {
    $zip=new ZipArchive();if($zip->open($file)!==true)throw new RuntimeException('Excel no válido.');
    try{$strings=readStrings($zip);$book=readXml($zip,'xl/workbook.xml');$names=[];foreach($book->getElementsByTagName('sheet') as $sheet)$names[]=$sheet->getAttribute('name');
        $months=[];$monthNames=['ENERO','FEBRERO','MARZO','ABRIL','MAYO','JUNIO','JULIO','AGOSTO','SEPTIEMBRE','OCTUBRE','NOVIEMBRE','DICIEMBRE'];$extra=[];$legacy=in_array($year,['2022','2023'],true);
        foreach($names as $sheet){$number=null;if($legacy)$number=egLegacyMonth($sheet,$year);else foreach($monthNames as $i=>$label)if(strtoupper(trim($sheet))===$label.' '.$year)$number=$i+1;if($number===null){$extra[]=$sheet;continue;}
            $month=$year.'-'.str_pad((string)$number,2,'0',STR_PAD_LEFT);if(isset($months[$month]))throw new RuntimeException('MES_EGRESOS_DUPLICADO');$table=$legacy?egLegacyTable($zip,$sheet):egTable($zip,$sheet);$headers=[];$rows=[];$sum=['importe'=>0,'pagado'=>0,'porPagar'=>0];$warnings=[];$errors=[];$fields=[];$filteredSubtotal=null;$controlOk=false;
            foreach(hsRows($zip,$sheet,$strings) as [$ri,$v,$f]){
                if($ri===$table['encabezado']){foreach($v as $col=>$label)$headers[strtoupper(trim((string)preg_replace('/\s+/u',' ',hsText($label))))]=$col;
                    foreach(['fecha'=>'FECHA','banco'=>'BANCO','tipoPago'=>'TIPO DE PAGO','empresa'=>'EMPRESA','rubro'=>'RUBRO','tipoGasto'=>'TIPO DE GASTO','beneficiario'=>'BENEFICIARIO','concepto'=>'CONCEPTO','importe'=>'IMPORTE','porPagar'=>'POR PAGAR','pagado'=>'PAGADO','tipoMov'=>'TIPO MOV','fechaPago'=>'FECHA PAGO'] as $key=>$label){if(!array_key_exists($label,$headers)){if($key==='banco'||($legacy&&($year==='2022'||$number===1)&&in_array($key,['tipoPago','empresa'],true))){$fields[$key]=null;continue;}throw new RuntimeException('Falta columna '.$label.' en '.$sheet);}$fields[$key]=$headers[$label];}if($legacy&&($year==='2022'||$number===1)&&!isset($headers['NEGOCIO']))throw new RuntimeException('NEGOCIO_HISTORICO_AUSENTE');if($legacy)$fields['negocio']=$headers['NEGOCIO']??null;continue;}
                if($ri<=$table['encabezado'])continue;
                if($ri>$table['fin']){if($ri===$table['fin']+1)$filteredSubtotal=['fila'=>$ri,'importe'=>$v[$fields['importe']]??null,'porPagar'=>$v[$fields['porPagar']]??null,'pagado'=>$v[$fields['pagado']]??null];if(isset($table['controlFila'])&&$ri===$table['controlFila'])$controlOk=egLegacyControl($f,$v,$fields,$table,$sum);break;}
                $benef=trim((string)($v[$fields['beneficiario']]??''));$concept=trim((string)($v[$fields['concepto']]??''));
                if($benef===''&&$concept===''){foreach(['importe','pagado','porPagar'] as $key)if(isset($v[$fields[$key]])&&trim((string)$v[$fields[$key]])!==''&&egUnits($v[$fields[$key]])!==0)$errors[]=['fila'=>$ri,'motivo'=>'Importe sin beneficiario o concepto'];continue;}
                $rowKey=($legacy?$year.'|':'').$sheet.'|'.$ri;$row=['id'=>'EXCEL-EGRESOS|'.$rowKey,'mes'=>$month,'mesHoja'=>$month,'hojaOrigen'=>$sheet,'filaOrigen'=>$ri,'claveRegistro'=>'EGRESOS|'.$rowKey,'fuenteOrigen'=>'excel_original_egresos','fuente'=>'RELACION DE PAGOS '.$year.'.xlsx'];
                foreach(['banco','tipoPago','empresa','rubro','tipoGasto','tipoMov'] as $key)$row[$key]=trim((string)($fields[$key]===null?'':($v[$fields[$key]]??'')));if($legacy)$row['negocio']=isset($fields['negocio'])?trim((string)($v[$fields['negocio']]??'')):null;$row['beneficiario']=$benef;$row['concepto']=$concept;$row['contexto']=$concept;
                foreach(['fecha','fechaPago'] as $key){$raw=$v[$fields[$key]]??null;$row[$key.'Original']=$raw;$row[$key]=hsDate($raw);if(!$row[$key]&&($key==='fecha'||trim((string)$raw)!==''))$warnings[]=['fila'=>$ri,'tipo'=>'fecha','campo'=>$key];}
                try{foreach(['importe','pagado','porPagar'] as $key){$raw=$v[$fields[$key]]??null;$units=egUnits($raw);$row[$key.'Micros']=$units;$row[$key]=$units/1000000;$row[$key.'Original']=$raw;$sum[$key]+=$units;}}
                catch(Throwable $e){$errors[]=['fila'=>$ri,'motivo'=>'Importe no numérico'];continue;}
                $difference=$row['importeMicros']-$row['pagadoMicros']-$row['porPagarMicros'];if(abs($difference)>11000)$warnings[]=['fila'=>$ri,'tipo'=>'descuadre_origen','diferenciaMicros'=>$difference];
                $row['estatus']=$row['porPagarMicros']>0?($row['pagadoMicros']>0?'Parcial':'Por pagar'):($row['pagadoMicros']>0?'Pagado':'Sin pago registrado');$rows[]=$row;
            }
            $check=['importe'=>0,'pagado'=>0,'porPagar'=>0];$ids=[];foreach($rows as $row){if(isset($ids[$row['claveRegistro']]))$errors[]=['motivo'=>'Clave duplicada'];$ids[$row['claveRegistro']]=true;foreach(array_keys($check) as $key)$check[$key]+=$row[$key.'Micros'];}if($check!==$sum)$errors[]=['motivo'=>'No coinciden totales del detalle'];
            if(isset($table['controlFila'])&&!$controlOk)$errors[]=['motivo'=>'SUM_HISTORICO_NO_CONCILIADO'];$absent=[];foreach(['banco'=>'BANCO','tipoPago'=>'TIPO DE PAGO','empresa'=>'EMPRESA'] as $k=>$label)if(($fields[$k]??null)===null)$absent[]=$label;$audit=['validado'=>!$errors,'registros'=>count($rows),'totalesMicros'=>$sum,'totales'=>array_map(fn($v)=>$v/1000000,$sum),'tablaOrigen'=>$table,'control'=>isset($table['controlFila'])?'AUTOFILTRO_COMPLETO_SUM_CONCILIADO':'TABLA_COMPLETA_SIN_FILTROS','subtotalVisibleExcel'=>$filteredSubtotal,'camposAusentes'=>$absent,'advertencias'=>$warnings,'errores'=>$errors];
            $months[$month]=['mes'=>$month,'auditoria'=>$audit,'movimientos'=>$rows,'hashContenido'=>hash('sha256',json_encode($rows,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR))];
        }if(!$months)throw new RuntimeException('No hay hojas mensuales de '.$year);if($legacy&&count($months)!==12)throw new RuntimeException('EJERCICIO_HISTORICO_INCOMPLETO');ksort($months);return ['meses'=>$months,'hojasAuxiliaresNoSumadas'=>$extra];
    }finally{$zip->close();}
}
const VE_BUILD = '20261119-ui-servicios-desde-excel-qa-1';
const VE_DRIVE_COMERCIAL = 'b!tzGM-V4TiUKbUyHUBBu214AiW7yUyvxPnueBG9lB85Wh0Tv-5FAnQqSNjE7rlEJv';
const VE_ITEM_COMERCIAL = '01ZBUZ3OT6NWPAZOQW5BDZ77XXJW7IQXPD';
const VE_DRIVE_COBRANZA = 'b!EAWNGReAT02APufy0uQPFnDnY1ILcuZGv2EfFdV9rplPAV4rL4C_QoZl8LbKac5c';
const VE_ITEM_CONTRATOS = '01E77UG3RSCUNOWXES7JGJHWKPBVXHOAE2';
const VE_YEAR = 2026;
const VE_MESES = [
    'ENERO'=>1,'FEBRERO'=>2,'MARZO'=>3,'ABRIL'=>4,
    'MAYO'=>5,'JUNIO'=>6,'JULIO'=>7,'AGOSTO'=>8,
    'SEPTIEMBRE'=>9,'OCTUBRE'=>10,'NOVIEMBRE'=>11,'DICIEMBRE'=>12
];
function veFuentes():array {
    return [
        'comercial'=>['drive'=>VE_DRIVE_COMERCIAL,'id'=>VE_ITEM_COMERCIAL,'name'=>'Ventas 2026.xlsx'],
        'contratos'=>['drive'=>VE_DRIVE_COBRANZA,'id'=>VE_ITEM_CONTRATOS,'name'=>'CONTRATOS.xlsx']
    ];
}
function veMes($v,int $year=VE_YEAR):?string {
    $s=hsText($v);
    if(preg_match('/^(20\d\d)-(0[1-9]|1[0-2])$/D',$s))return $s;
    if(preg_match('/^(\d\d?)$/D',$s)&& (int)$s>=1&&(int)$s<=12)
        return $year.'-'.str_pad($s,2,'0',STR_PAD_LEFT);
    foreach(VE_MESES as $key=>$month){
        if($s===$key)return $year.'-'.str_pad((string)$month,2,'0',STR_PAD_LEFT);
        if(preg_match('/^'.preg_quote($key,'/').'\s+(20\d\d)$/D',$s,$match))
            return $match[1].'-'.str_pad((string)$month,2,'0',STR_PAD_LEFT);
    }
    return null;
}
function veSheetNames(ZipArchive $zip):array {
    $xml=readXml($zip,'xl/workbook.xml');
    $out=[];
    foreach($xml->getElementsByTagName('sheet') as $element) {
        $name=(string)$element->getAttribute('name');
        if($name!=='')$out[]=$name;
    }
    if(!$out||count($out)>128)throw new RuntimeException('Catálogo de hojas inexistente o excesivo.');
    return $out;
}
function veNorm($s):string {
    return trim(preg_replace('/\s+/u',' ',hsText($s))??'');
}
/** Normaliza diferencias de acentos/puntuación, sin inventar alias de vendedores. */
function veClaveAsesor($name):string {
    $s=veNorm($name);
    $s=strtr($s,['Á'=>'A','É'=>'E','Í'=>'I','Ó'=>'O','Ú'=>'U','Ü'=>'U','Ñ'=>'N']);
    return trim((string)preg_replace('/[^\p{L}\p{N}]+/u',' ',$s));
}
/** Solo retira anotaciones parentéticas inequívocas de alta reciente para metas.
 * No modifica el nombre original ni crea equivalencias libres entre personas.
 */
function veClaveMetaAsesor($name):string {
    $s=veNorm($name);
    $s=preg_replace('/\s*\(\s*NUEV[AO]\s*\)\s*$/u','',$s)??$s;
    $key=veClaveAsesor($s);
    // Variación comprobada en el libro: hoja de ventas GRISCELDA, metas GRISELDA.
    return $key==='GRISCELDA'?'GRISELDA':$key;
}
function veHeaders(array $row):array {
    $cols=[];$dupes=[];
    foreach($row as $column=>$raw) {
        $name=trim((string)$raw);
        if($name==='')continue;
        if(isset($cols[$name]))$dupes[]=$name;
        $cols[$name]=(int)$column;
    }
    if($dupes)throw new RuntimeException('Encabezados duplicados: '.implode(', ',array_unique($dupes)));
    return $cols;
}
function vePick(array $row,array $header,string $name) {
    return isset($header[$name])?$row[$header[$name]]??null:null;
}
/**
 * METAS es la única fuente oficial por asesor (columna C); jamás consultar
 * METAS_BI o DASHBOARD. Las filas antiguas no deben sobrescribir las nuevas.
 *
 * El libro actual contiene dos series manuales: ENERO-MAYO (sin año) y
 * FEBRERO-DICIEMBRE (también sin año tras editarse el 13/nov/2026).
 * Sin fechas explícitas, solo se toma la única serie cronológica larga
 * FEBRERO-DICIEMBRE, anclada al libro 2026. ENERO queda sin atribución
 * histórica: no se inventa su año ni se mezclan metas de series distintas.
 *
 * Si vuelven a existir marcas de fecha explícitas (01/mm/2026), tienen
 * preferencia sobre la inferencia estructural y se respeta el año mostrado.
 */
function veMetasOriginales(ZipArchive $zip,array $ss):array {
    $blocks=[];$current=null;
    $groups=['MASTER','ELITE','SENIOR','JUNIOR','PRINCIPIANTE','ASESOR','TOTAL'];
    foreach(hsRows($zip,'METAS',$ss) as [$rn,$row,$formula]){
        $a=veNorm($row[0]??'');
        $date=hsDate($row[0]??null);
        $explicit=$date!==null&&substr($date,8,2)==='01';
        if($explicit||isset(VE_MESES[$a])){
            $monthNumber=$explicit?(int)substr($date,5,2):VE_MESES[$a];
            $blocks[]=['month'=>$monthNumber,'year'=>$explicit?(int)substr($date,0,4):null,
                'fila'=>$rn,'rows'=>[]];
            $current=count($blocks)-1;
            continue;
        }
        if($current===null||$a===''||in_array($a,$groups,true))continue;
        $value=$row[2]??null;
        if($value===null||trim((string)$value)==='')continue;
        $blocks[$current]['rows'][]=['asesor'=>$a,'valor'=>$value,'fila'=>$rn];
    }

    $chosen=[];$issues=[];$hasExplicit=false;$activeYear=null;
    foreach($blocks as $i=>$block){
        if($block['year']!==null){$hasExplicit=true;$activeYear=$block['year'];}
        if($activeYear===VE_YEAR)$chosen[]=$i;
    }
    if(!$hasExplicit){
        // Separa las series cuando el mes retrocede o se repite. Nunca
        // concatena metas de secuencias antiguas aunque tengan los mismos
        // encabezados. Solo la única serie larga que termina en diciembre
        // puede identificarse como la serie del libro 2026.
        $runs=[];$run=[];$previous=0;
        foreach($blocks as $i=>$block){
            if($run&&$block['month']<=$previous){$runs[]=$run;$run=[];}
            $run[]=$i;$previous=$block['month'];
        }
        if($run)$runs[]=$run;
        $candidates=array_values(array_filter($runs,static function(array $run)use($blocks):bool{
            $first=$blocks[$run[0]]['month'];
            $last=$blocks[$run[count($run)-1]]['month'];
            return count($run)>=8&&$first<=4&&$last===12;
        }));
        if(count($candidates)===1)$chosen=$candidates[0];
        else $issues[]=['codigo'=>'SERIE_METAS_2026_SIN_ANCLA_UNICA',
            'seriesCandidatas'=>count($candidates)];
    }
    $totals=[];$advisorGoals=[];$counts=[];
    if($chosen){
        $minMonth=min(array_map(static fn($i)=>$blocks[$i]['month'],$chosen));
        if($minMonth>1)$issues[]=['codigo'=>'ENERO_2026_SIN_ANCLA_CONFIRMADA'];
    }
    foreach($chosen as $i){
        $block=$blocks[$i];
        $month=sprintf('%04d-%02d',VE_YEAR,$block['month']);
        foreach($block['rows'] as $entry){
            try{$cents=hsCents($entry['valor']);}
            catch(Throwable $e){
                $issues[]=['codigo'=>'META_INVALIDA','mes'=>$month,'fila'=>$entry['fila']];
                continue;
            }
            $advisor=veClaveMetaAsesor($entry['asesor']);
            if($cents<0||$advisor===''){
                $issues[]=['codigo'=>'META_INVALIDA','mes'=>$month,'fila'=>$entry['fila']];
                continue;
            }
            if(isset($advisorGoals[$month][$advisor])){
                $issues[]=['codigo'=>'ASESOR_META_DUPLICADA','mes'=>$month,'fila'=>$entry['fila']];
                continue;
            }
            $advisorGoals[$month][$advisor]=$cents;
            $totals[$month]=($totals[$month]??0)+$cents;
            $counts[$month]=($counts[$month]??0)+1;
        }
    }
    ksort($totals);
    return ['fuente'=>'METAS','totalesCentavos'=>$totals,
        'registrosPorMes'=>$counts,'incidencias'=>$issues,'_asesores'=>$advisorGoals];
}
function veNumeroUnidades($raw):float {
    if($raw===null)return 0.0;
    // Excel guarda un NBSP U+00A0 en AGOSTO!H22: trim() no lo elimina.
    $s=preg_replace('/[\x{00A0}\x{202F}\x{2007}\x{FEFF}]/u',' ',(string)$raw);
    if($s===null)throw new RuntimeException('Unidad con UTF-8 inválido.');
    $s=trim($s);
    if($s==='')return 0.0;
    if(!is_numeric($s)||(float)$s<0)throw new RuntimeException('Unidades no numéricas.');
    return (float)$s;
}
/**
 * Origen de ventas: ENERO ... DICIEMBRE, columna G por asesor.
 * Semanas B:F son controles de conciliación, nunca movimientos adicionales.
 */
/**
 * Fuentes manuales de control de Dirección dentro del Excel ORIGINAL:
 *   PPTO PREVISIÓN 2026: fila VENTA PROYECTADA y referencia VENTAS 2025.
 *   PPTO UI 2026: meta aprobada = 90% de PROYECCIÓN VENTA 2026
 *                  (regla conciliada con los 12 meses del presupuesto 2026).
 *   UI: venta comercial de Uso Inmediato 2026 y referencia de 2025.
 *
 * Son valores de MES COMPLETO / acumulado mensual: no acreditan una fecha diaria.
 * Nunca se consultan DASHBOARD ni METAS_BI de Power Automate.
 * Los importes se expresan siempre en centavos enteros.
 */
function vePresupuestoDireccionOriginal(ZipArchive $zip,array $ss,array $sheets):array {
    $required=['PPTO PREVISIÓN 2026','PPTO UI 2026','UI'];
    $present=array_values(array_intersect($required,$sheets));
    // Los fixtures antiguos de Ventas solo traen meses y METAS personales.
    if(!$present)return [];
    if(count($present)!==count($required))
        throw new RuntimeException('Presupuesto de Dirección incompleto en el Excel original.');

    $prevision=[];$historico=[];$proyeccionUi=[];$ui=[];
    foreach(hsRows($zip,'PPTO PREVISIÓN 2026',$ss) as [$rn,$row,$formula]){
        $label=veNorm($row[0]??null);
        if($label!=='VENTA PROYECTADA'&&$label!=='VENTAS 2025')continue;
        foreach(VE_MESES as $nombre=>$indice){
            $value=veImporteContrato($row[$indice]??null);
            if($value===null||$value<0)
                throw new RuntimeException('Presupuesto incompleto: '.$label.' '.$nombre);
            $mes=sprintf('%04d-%02d',VE_YEAR,$indice);
            if($label==='VENTA PROYECTADA'){
                // Los presupuestos oficiales se presentan en pesos enteros.
                $prevision[$mes]=intdiv($value+50,100)*100;
            }else{$historico[$mes]=$value;}
        }
    }
    foreach(hsRows($zip,'PPTO UI 2026',$ss) as [$rn,$row,$formula]){
        $nombre=veNorm($row[1]??null);
        if(!isset(VE_MESES[$nombre]))continue;
        $mes=sprintf('%04d-%02d',VE_YEAR,VE_MESES[$nombre]);
        $value=veImporteContrato($row[6]??null);
        if($value===null||$value<0)
            throw new RuntimeException('Proyección UI inválida: '.$mes);
        // 90% de la proyección, redondeado al peso comercial; no suma de asesores.
        $proyeccionUi[$mes]=intdiv($value*9+500,1000)*100;
    }
    foreach(hsRows($zip,'UI',$ss) as [$rn,$row,$formula]){
        $nombre=veNorm($row[2]??null);
        if(!isset(VE_MESES[$nombre]))continue;
        $mes=sprintf('%04d-%02d',VE_YEAR,VE_MESES[$nombre]);
        $v2025=veImporteContrato($row[3]??null);
        $v2026=veImporteContrato($row[6]??null);
        if($v2025===null||$v2025<0||($v2026!==null&&$v2026<0))
            throw new RuntimeException('Venta UI de origen inválida: '.$mes);
        $ui[$mes]=['2025'=>$v2025,'2026'=>$v2026];
    }
    if(count($prevision)!==12||count($historico)!==12||
       count($proyeccionUi)!==12||count($ui)!==12)
        throw new RuntimeException('Faltan meses en los presupuestos originales.');
    $result=[];
    foreach(VE_MESES as $nombre=>$indice){
        $mes=sprintf('%04d-%02d',VE_YEAR,$indice);
        $result[$mes]=[
            'metaDireccionCentavos'=>$prevision[$mes],
            'metaUiDireccionCentavos'=>$proyeccionUi[$mes],
            'uiVentasCentavos'=>$ui[$mes]['2026'],
            'ventas2025Centavos'=>$historico[$mes],
            'uiVentas2025Centavos'=>$ui[$mes]['2025'],
            'referencia2025MesCompleto'=>true
        ];
    }
    return $result;
}


/**
 * UI_DETALLE, hoja OPCIONAL capturada en Ventas 2026.xlsx.
 * Mismos campos de la fuente operativa usada en producción:
 * fecha del servicio, origen, clasificación, asesor, Precio_Venta y
 * Precio_Total_Servicio. No consulta BI_Servicios ni CONTRATOS.
 *
 * La hoja UI de totales mensuales se conserva como REFERENCIA, no como
 * sustituto de las operaciones individuales. Sin esta hoja no es posible
 * reproducir la fórmula operativa a partir de los dos libros originales.
 */
function veFechaServicioUi($raw):string {
    if(is_numeric($raw)&&!is_bool($raw)&&!is_string($raw)){
        $days=(float)$raw;
        if($days<36526||$days>73050||floor($days)!==$days)
            throw new RuntimeException('Fecha Excel UI fuera de rango.');
        return (new DateTimeImmutable('1899-12-30',new DateTimeZone('UTC')))
            ->modify('+'.(int)$days.' days')->format('Y-m-d');
    }
    $value=trim((string)$raw);
    if(!preg_match('/^(20\d\d)-(0[1-9]|1[0-2])-([0-3]\d)$/D',$value,$m)||
       !checkdate((int)$m[2],(int)$m[3],(int)$m[1]))
       throw new RuntimeException('FECHA_SERVICIO debe ser ISO 2026-MM-DD o fecha Excel.');
    return $value;
}
function veUiDetalleOriginal(ZipArchive $zip,array $ss,array $sheets):array {
    $empty=['disponible'=>false,'registros'=>[],'meses'=>[],
        'fuente'=>'UI_DETALLE','sinDatos'=>true];
    if(!in_array('UI_DETALLE',$sheets,true))return $empty;
    $required=['FECHA_SERVICIO','NUMERO_SERVICIO','REFERENCIA_CONTRATO','ORIGEN',
        'PREVISION_USO_INMEDIATO','ASESOR','PRECIO_VENTA','PRECIO_TOTAL_SERVICIO'];
    $cols=null;$rows=[];$stats=[];$keys=[];
    foreach(hsRows($zip,'UI_DETALLE',$ss) as [$rn,$row,$formulas]){
        if($cols===null){
            $head=[];
            foreach($row as $idx=>$val){
                $label=veNorm($val);
                if($label!=='')$head[$label]=(int)$idx;
            }
            if(isset($head['FECHA_SERVICIO'],$head['NUMERO_SERVICIO'],
               $head['REFERENCIA_CONTRATO'],$head['ORIGEN'])){
                foreach($required as $field)
                    if(!array_key_exists($field,$head))
                        throw new RuntimeException('Falta columna UI_DETALLE '.$field);
                $cols=$head;
                continue;
            }
            if($rn>10)throw new RuntimeException('Cabecera UI_DETALLE ausente.');
            continue;
        }
        $get=static fn(string $key)=>$row[$cols[$key]]??null;
        $rawFields=array_map($get,$required);
        if(count(array_filter($rawFields,static fn($v)=>
            $v!==null&&trim((string)$v)!==''))===0)continue;
        $fecha=veFechaServicioUi($get('FECHA_SERVICIO'));
        if(substr($fecha,0,4)!==(string)VE_YEAR)
            throw new RuntimeException('UI_DETALLE contiene periodo fuera de 2026.');
        $month=substr($fecha,0,7);
        $origin=veClaveAsesor($get('ORIGEN'));
        if(!in_array($origin,['CAPILLAS','PARQUE'],true))
            throw new RuntimeException('ORIGEN UI distinto a Capillas/Parque.');
        $class=veClaveAsesor($get('PREVISION_USO_INMEDIATO'));
        if(!in_array($class,['USO INMEDIATO','PREVISION'],true))
            throw new RuntimeException('Clasificacion UI de origen no reconocida.');
        $id=trim((string)$get('NUMERO_SERVICIO'));
        $reference=trim((string)$get('REFERENCIA_CONTRATO'));
        if($id===''||$reference==='')
            throw new RuntimeException('UI_DETALLE requiere servicio y referencia.');
        $uniq=$month.'|'.$origin.'|'.veNorm($id);
        if(isset($keys[$uniq]))throw new RuntimeException('UI_DETALLE contiene servicio duplicado.');
        $keys[$uniq]=true;
        if($class==='PREVISION')continue;
        $amountField=$origin==='CAPILLAS'?'PRECIO_VENTA':'PRECIO_TOTAL_SERVICIO';
        $amount=veImporteContrato($get($amountField));
        if($amount===null||$amount<0)
            throw new RuntimeException('Precio UI invalido para '.$origin);
        $advisor=trim((string)$get('ASESOR'))?:'Sin asesor';
        $rec=[
            'id'=>'UI_DETALLE_XLSX|'.hash('sha256',$uniq),
            'mes'=>$month,'fechaServicio'=>$fecha,
            'origen'=>$origin==='CAPILLAS'?'Capillas':'Parque',
            'numeroServicio'=>$id,'referenciaContrato'=>$reference,
            'asesor'=>$advisor,'previsionUsoInmediato'=>'Uso Inmediato',
            'precioVenta'=>$origin==='CAPILLAS'?$amount/100:null,
            'precioTotalServicio'=>$origin==='PARQUE'?$amount/100:null,
            'montoUiCentavos'=>$amount,
            'fuenteOrigen'=>'excel_ui_detalle','filaOrigen'=>$rn
        ];
        $rows[]=$rec;
        if(!isset($stats[$month]))
            $stats[$month]=['registros'=>0,'ventasCentavos'=>0,
                'capillas'=>0,'parque'=>0];
        $stats[$month]['registros']++;
        $stats[$month]['ventasCentavos']+=$amount;
        $stats[$month][strtolower($origin)]++;
    }
    if($cols===null)throw new RuntimeException('UI_DETALLE sin cabeceras.');
    foreach($stats as $m=>$st)
        if($st['ventasCentavos']<0||!is_int($st['ventasCentavos']))
            throw new RuntimeException('UI_DETALLE con total invalido.');
    return ['disponible'=>true,'registros'=>$rows,'meses'=>$stats,
        'fuente'=>'UI_DETALLE','sinDatos'=>!$rows];
}

function veParseComercialOriginal(string $filename):array {
    $zip=new ZipArchive();
    if($zip->open($filename,ZipArchive::CHECKCONS)!==true)
        throw new RuntimeException('Ventas 2026.xlsx incompleto.');
    try{
        $sheets=veSheetNames($zip);$ss=readStrings($zip);
        if(!in_array('METAS',$sheets,true))throw new RuntimeException('Hoja METAS ausente.');
        $metas=veMetasOriginales($zip,$ss);
        $presupuesto=vePresupuestoDireccionOriginal($zip,$ss,$sheets);
        $uiDetalle=veUiDetalleOriginal($zip,$ss,$sheets);
        $rows=[];$stats=[];$issues=[];
        foreach(VE_MESES as $sheet=>$number){
            if(!in_array($sheet,$sheets,true))continue;
            $month=sprintf('%04d-%02d',VE_YEAR,$number);
            $header=false;$summary=false;$total=0;$weekly=0;$count=0;$duplicates=[];
            $diffAdvisors=0;$missingGoals=0;
            foreach(hsRows($zip,$sheet,$ss) as [$rn,$v,$formula]){
                if($rn===2){
                    if(veNorm($v[0]??'')!=='ASESOR'||
                       !str_contains(veNorm($v[6]??''),'MONTO TOTAL'))
                        throw new RuntimeException('Cabecera mensual inesperada: '.$sheet);
                    $header=true;
                    continue;
                }
                if($rn<4)continue;
                $label=trim((string)($v[0]??''));$upper=veNorm($label);
                $g=veImporteContrato($v[6]??null);
                if($upper==='TOTAL'||($upper===''&&$g!==null&&$count>0&&abs($g-$total)<=1)){
                    $summary=true;
                    if($g===null||abs($g-$total)>1)$issues[]=['codigo'=>'TOTAL_INCONSISTENTE','mes'=>$month,'fila'=>$rn];
                    break;
                }
                if($upper===''){continue;}
                if(in_array($upper,['YA CON DEPOSITO','SOLICITUDES FIRMADAS'],true))break;
                if($g===null){
                    $issues[]=['codigo'=>'IMPORTE_MENSUAL_INVALIDO','mes'=>$month,'fila'=>$rn];
                    continue;
                }
                $advisor=veClaveAsesor($label);
                if(isset($duplicates[$advisor])){
                    $issues[]=['codigo'=>'ASESOR_REPETIDO','mes'=>$month,'fila'=>$rn];continue;
                }
                $duplicates[$advisor]=true;$week=0;
                foreach([1,2,3,4,5] as $col){
                    if(!isset($v[$col])||trim((string)$v[$col])==='')continue;
                    $part=veImporteContrato($v[$col]);
                    if($part===null)throw new RuntimeException('Importe semanal inválido en '.$sheet.'!'.$rn);
                    $week+=$part;
                }
                if($g!==$week)$diffAdvisors++;
                $weekly+=$week;$total+=$g;$count++;
                $meta=$metas['_asesores'][$month][veClaveMetaAsesor($label)]??null;
                if($meta===null)$missingGoals++;
                $rows[]=[
                    'id'=>'VENTAS_XLSX|'.hash('sha256',$month.'|'.$advisor),
                    'mes'=>$month,'fecha'=>$month.'-01','fechaExactaDisponible'=>false,
                    'asesor'=>$label,'tipoRegistro'=>'Mensual','fuente'=>'Ventas 2026',
                    'montoVenta'=>$g/100,'metaMensual'=>$meta===null?null:$meta/100,
                    'serviciosAf'=>veNumeroUnidades($v[7]??null),
                    'serviciosCh'=>veNumeroUnidades($v[8]??null),
                    'propiedades'=>veNumeroUnidades($v[9]??null),
                    'nichos'=>veNumeroUnidades($v[15]??null),
                    'tsTsc'=>veNumeroUnidades($v[21]??null),
                    'totalUnidades'=>veNumeroUnidades($v[22]??null),
                    'hojaOrigen'=>$sheet,'filaOrigen'=>$rn
                ];
            }
            if(!$header||!$summary)$issues[]=['codigo'=>'MES_SIN_TOTAL_VALIDO','mes'=>$month];
            $stats[$month]=[
                'registros'=>$count,'ventasCentavos'=>$total,'semanasCentavos'=>$weekly,
                'diferenciaCentavos'=>$total-$weekly,
                'asesoresConDiferenciaSemanal'=>$diffAdvisors,
                'metaDisponible'=>isset($metas['totalesCentavos'][$month]),
                'metaCentavos'=>$metas['totalesCentavos'][$month]??null,
                'asesoresSinMeta'=>$missingGoals,
                'metaDireccionCentavos'=>$presupuesto[$month]['metaDireccionCentavos']??null,
                'metaUiDireccionCentavos'=>$presupuesto[$month]['metaUiDireccionCentavos']??null,
                'uiVentasCentavos'=>$presupuesto[$month]['uiVentasCentavos']??null,
                'ventas2025Centavos'=>$presupuesto[$month]['ventas2025Centavos']??null,
                'uiVentas2025Centavos'=>$presupuesto[$month]['uiVentas2025Centavos']??null,
                'referencia2025MesCompleto'=>$presupuesto[$month]['referencia2025MesCompleto']??false
            ];
        }
        if(!$rows)throw new RuntimeException('Sin registros originales de ventas.');
        $publicGoals=$metas;unset($publicGoals['_asesores']);
        return ['registros'=>$rows,'uiDetalle'=>$uiDetalle['registros'],'auditoria'=>[
            'fuentes'=>['meses_originales','METAS'],'registros'=>count($rows),
            'meses'=>$stats,'metas'=>$publicGoals,
            'uiDetalle'=>['disponible'=>$uiDetalle['disponible'],
                'sinDatos'=>$uiDetalle['sinDatos'],'meses'=>$uiDetalle['meses']],
            'presupuestoDireccion'=>['fuentes'=>['PPTO PREVISIÓN 2026','PPTO UI 2026','UI'],
                'reglaMetaUi'=>'90_POR_CIENTO_DE_PROYECCION_REDONDEADA_AL_PESO',
                'disponible'=>(bool)$presupuesto],
            'incidencias'=>$issues,
            'listoParaActivar'=>false // Falta conciliación contractual y metas incompletas.
        ]];
    }finally{$zip->close();}
}
function veAuditVentas(string $filename):array {
    return veParseComercialOriginal($filename)['auditoria'];
}
function veLeerRegistrosComercial(string $filename):array {
    return veParseComercialOriginal($filename)['registros'];
}
/**
 * Fecha original: no hay una columna fija en las tres sucursales. La hoja
 * CHURUBUSCO usa principalmente AC:AE, LOTES y AGUA FRIA usan AA:AC;
 * algunas filas intercambian esos grupos. Nunca usar año de una cabecera
 * de mes ni inferir fecha del índice de fila.
 */
function veFechaContratoOriginal(array $v):array {
    $dates=[];
    foreach([26,28] as $dayColumn){
        $d=$v[$dayColumn]??null;
        $monthName=veNorm($v[$dayColumn+1]??'');
        $year=$v[$dayColumn+2]??null;
        if(!is_numeric($d)||!is_numeric($year)||!isset(VE_MESES[$monthName]))continue;
        $day=(int)$d;$y=(int)$year;$m=VE_MESES[$monthName];
        if((float)$d!==(float)$day||(float)$year!==(float)$y||$y<2000||$y>2100||!checkdate($m,$day,$y))continue;
        $dt=sprintf('%04d-%02d-%02d',$y,$m,$day);
        $dates[$dt]=indexToLetter($dayColumn);
    }
    if(count($dates)===1)return ['fecha'=>array_key_first($dates),'columna'=>reset($dates),'ambigua'=>false];
    return ['fecha'=>null,'columna'=>null,'ambigua'=>count($dates)>1];
}
function veImporteContrato($value):?int {
    if($value===null||is_bool($value))return null;
    $text=trim((string)$value);
    $text=str_replace(["\xc2\xa0","\u{00A0}",'$',' ',",","\t","\r","\n"],'',$text);
    if($text===''||$text==='-'||$text==='–'||$text==='—')return null;
    if(preg_match('/^\((.*)\)$/D',$text,$m))$text='-'.$m[1];
    try{return hsCents($text);}
    catch(Throwable $e){return null;}
}
/** Código estable. Conserva la clave, pero aparta anotaciones como CANCELADO. */
function veNumeroContratoCanonico($number):string {
    $s=veNorm($number);
    $s=preg_replace('/^PENDIENTE[\s-]+/u','',$s)??$s;
    $s=preg_replace('/\s*\/{2}.*$/u','',$s)??$s;
    if(preg_match('/^([A-Z]{1,4}-[A-Z0-9\/-]*\d[A-Z0-9\/-]*)/u',$s,$m))
        return rtrim($m[1],'-/');
    return $s;
}
function veClaveContrato(string $sheet,$num,$ref):string {
    return hash('sha256',veNorm($sheet).'|'.veNumeroContratoCanonico($num).'|'.veNorm($ref));
}
/**
 * Clasificación conservadora: SIN MARCA NO SIGNIFICA VIGENTE.
 * Los comentarios de B pueden señalar cancelación o corrección de un contrato.
 */
function veEstadoTextoContrato($number):string {
    $s=veNorm($number);
    if(preg_match('/CANCELAD|SE\s+CANCELA|ANULAD|RESCISI|DEVOLUC/u',$s))
        return 'CANCELACION_EXPLICITA';
    if(preg_match('/PENDIENTE|POR\s+ASIGNAR|POR\s+DEFINIR/u',$s))
        return 'PENDIENTE_DE_VALIDACION';
    if(preg_match('/ANTES|AHORA|CORREGID|CAMBIO|REASIGNAD/u',$s))
        return 'NOTA_DE_MODIFICACION';
    return 'SIN_ESTADO_DE_VIGENCIA';
}
/**
 * Una lectura sobre las tres hojas ORIGINALES. No consulta hojas generadas.
 * - audit=true, details=false: estadísticas sin información personal.
 * - details=true, $month: contratos del mes con anotaciones de incertidumbre.
 * Filas idénticas se colapsan por clave, pero divergencias de fecha, precio o
 * servicio no se resuelven arbitrariamente.
 */
function veProcesarContratosOriginales(string $filename,?string $month=null,bool $details=false):array {
    if($month!==null&&!preg_match('/^20\d\d(?:-(0[1-9]|1[0-2]))?$/D',$month))
        throw new InvalidArgumentException('Mes de contratos inválido.');
    $zip=new ZipArchive();
    if($zip->open($filename,ZipArchive::CHECKCONS)!==true)
        throw new RuntimeException('Libro de contratos no íntegro.');
    try{
        $sheets=veSheetNames($zip);$ss=readStrings($zip);
        $names=['LOTES','CHURUBUSCO','AGUA FRIA'];
        $missing=array_values(array_diff($names,$sheets));
        if($missing)throw new RuntimeException('Hojas originales ausentes: '.implode(', ',$missing));
        $groups=[];$counts=[];$perMonth=[];$candidates=0;
        $noDate=0;$noReference=0;$noPrice=0;$rawCancelled=0;
        foreach($names as $sheet){
            $metrics=['candidatos'=>0,'sinFecha'=>0,'sinReferencia'=>0,
                'importeNoNumerico'=>0,'cancelacionesExplicitadas'=>0,
                'años'=>[]];
            foreach(hsRows($zip,$sheet,$ss) as [$rn,$row,$formulas]){
                $raw=trim((string)($row[1]??''));
                if(!preg_match('/[A-Z]{1,4}-[A-Z0-9\/-]*\d/i',$raw)||
                    str_contains($raw,'****'))continue;
                $reference=veNorm($row[2]??'');
                $status=veEstadoTextoContrato($raw);
                $date=veFechaContratoOriginal($row);
                $amount=veImporteContrato($row[25]??null);
                $service=veNorm($row[19]??'');
                $product=veNorm($row[20]??'');
                $candidates++;$metrics['candidatos']++;
                if($reference===''){$noReference++;$metrics['sinReferencia']++;}
                if($date['fecha']===null){$noDate++;$metrics['sinFecha']++;}
                if($amount===null){$noPrice++;$metrics['importeNoNumerico']++;}
                if($status==='CANCELACION_EXPLICITA'){
                    $rawCancelled++;$metrics['cancelacionesExplicitadas']++;
                }
                $part=$date['fecha']===null?null:substr($date['fecha'],0,7);
                if($part!==null){
                    $year=substr($part,0,4);
                    $metrics['años'][$year]=($metrics['años'][$year]??0)+1;
                    if(!isset($perMonth[$part]))$perMonth[$part]=[
                        'candidatos'=>0,'porHoja'=>[],'importeNominalCandidatosCentavos'=>0,
                        'importesSinValor'=>0,'marcasCancelacion'=>0
                    ];
                    $m=&$perMonth[$part];
                    $m['candidatos']++;
                    $m['porHoja'][$sheet]=($m['porHoja'][$sheet]??0)+1;
                    if($amount===null)$m['importesSinValor']++;
                    else $m['importeNominalCandidatosCentavos']+=$amount;
                    if($status==='CANCELACION_EXPLICITA')$m['marcasCancelacion']++;
                    unset($m);
                }
                $key=veClaveContrato($sheet,$raw,$reference);
                $fingerprint=hash('sha256',($date['fecha']??'SIN_FECHA').'|'.
                    ($amount===null?'SIN_IMPORTE':(string)$amount).'|'.$service.'|'.$product);
                $want=$details&&($month===null||$part===$month||
                    (strlen($month)===4&&str_starts_with((string)$part,$month.'-')));
                $record=null;
                if($want){
                    $customer=trim(implode(' ',array_filter(array_map(
                        static fn($v)=>trim((string)($v??'')),
                        [$row[3]??null,$row[4]??null,$row[5]??null]
                    ),static fn($v)=>$v!=='')));
                    $record=[
                        'id'=>'CONTRATO_XLSX|'.$key,
                        'fuente'=>'CONTRATOS','hojaOrigen'=>$sheet,
                        'origen'=>'CONTRATOS_ORIGINALES',
                        'numeroContrato'=>$raw,'referencia'=>$reference,
                        'fecha'=>$date['fecha'],'fechaContrato'=>$date['fecha'],'mes'=>$part,
                        'cliente'=>$customer,'tipoServicio'=>trim((string)($row[19]??'')),
                        'claveProducto'=>trim((string)($row[20]??'')),
                        'descripcionProducto'=>trim((string)($row[21]??'')),
                        'importeContrato'=>$amount===null?null:$amount/100,
                        // Evitar por construcción que se sume a los KPI de Comercial.
                        'montoVenta'=>null,'total'=>null,
                        'aportaTotalComercial'=>false,
                        'filaOrigen'=>$rn,
                        'estadoFuente'=>$status
                    ];
                }
                if(!isset($groups[$key])){
                    $groups[$key]=['huella'=>$fingerprint,'cantidad'=>1,
                        'conflicto'=>false,'cancelacion'=>$status==='CANCELACION_EXPLICITA',
                        'pendiente'=>$status==='PENDIENTE_DE_VALIDACION',
                        'nota'=>$status==='NOTA_DE_MODIFICACION',
                        'sinFecha'=>$date['fecha']===null,'sinReferencia'=>$reference==='',
                        'sinImporte'=>$amount===null,'ambiguaFecha'=>$date['ambigua'],
                        'registros'=>$record,'mesOriginal'=>$part,
                        'importeOriginal'=>$amount];
                }else{
                    $g=&$groups[$key];
                    $g['cantidad']++;
                    if($g['huella']!==$fingerprint)$g['conflicto']=true;
                    $g['cancelacion']=$g['cancelacion']||$status==='CANCELACION_EXPLICITA';
                    $g['pendiente']=$g['pendiente']||$status==='PENDIENTE_DE_VALIDACION';
                    $g['nota']=$g['nota']||$status==='NOTA_DE_MODIFICACION';
                    $g['sinFecha']=$g['sinFecha']||$date['fecha']===null;
                    $g['sinReferencia']=$g['sinReferencia']||$reference==='';
                    $g['sinImporte']=$g['sinImporte']||$amount===null;
                    $g['ambiguaFecha']=$g['ambiguaFecha']||$date['ambigua'];
                    if($g['registros']===null&&$record!==null)$g['registros']=$record;
                    unset($g);
                }
            }
            ksort($metrics['años']);$counts[$sheet]=$metrics;
        }
        $duplicates=0;$exactDuplicates=0;$conflictGroups=0;$uncertain=0;
        $rows=[];$ignoredKeys=0;$ignoredRows=0;
        foreach($groups as $entry){
            $repeated=$entry['cantidad']>1;
            if($repeated){
                $ignoredKeys++;$ignoredRows+=$entry['cantidad'];
                $duplicates+=$entry['cantidad']-1;
                if($entry['conflicto'])$conflictGroups++;
                else $exactDuplicates+=$entry['cantidad']-1;
            }
            if($entry['cancelacion']||$entry['pendiente']||$entry['nota']||
               $entry['conflicto']||$entry['sinFecha']||$entry['sinReferencia']||
               $entry['sinImporte']||$entry['ambiguaFecha'])$uncertain++;
            if($entry['mesOriginal']!==null){
                $m=&$perMonth[$entry['mesOriginal']];
                if($repeated){
                    $m['filasRepetidasIgnoradas']=($m['filasRepetidasIgnoradas']??0)+$entry['cantidad'];
                }else{
                    $m['contratosUnicosNoRepetidos']=($m['contratosUnicosNoRepetidos']??0)+1;
                    if($entry['importeOriginal']!==null)
                        $m['importeNominalSinRepetidosCentavos']=
                            ($m['importeNominalSinRepetidosCentavos']??0)+$entry['importeOriginal'];
                }
                unset($m);
            }
            // Todos los registros con clave repetida se ignoran temporalmente.
            // No elegir arbitrariamente el primero ni el ultimo.
            if($repeated)continue;
            if($details&&$entry['registros']!==null){
                $item=$entry['registros'];
                $item['repeticionesOrigen']=$entry['cantidad'];
                $item['duplicadoIdentico']=$repeated&&!$entry['conflicto'];
                $item['estadoFuente']=$entry['cancelacion']?'CANCELACION_EXPLICITA':
                    ($entry['conflicto']?'CLAVE_CON_DATOS_CONFLICTIVOS':
                    ($entry['pendiente']?'PENDIENTE_DE_VALIDACION':
                    ($entry['nota']?'NOTA_DE_MODIFICACION':'SIN_ESTADO_DE_VIGENCIA')));
                $item['integridad']=$entry['conflicto']||$entry['ambiguaFecha']?
                    'REQUIERE_CONCILIACION':($entry['sinFecha']||$entry['sinReferencia']||
                    $entry['sinImporte']?'INCOMPLETO':'ESTRUCTURALMENTE_VALIDO');
                // No afirmar "vigente" a partir de ausencia de texto de cancelación.
                $item['ventaVigenteConfirmada']=false;
                if($entry['conflicto'])$item['importeContrato']=null;
                $rows[]=$item;
            }
        }
        ksort($perMonth);
        $audit=[
            'origen'=>'HOJAS_ORIGINALES_CONTRATOS',
            'origenes'=>$names,'registrosCandidatos'=>$candidates,
            'clavesUnicas'=>count($groups),
            'repeticionesDetectadas'=>$duplicates,
            'repeticionesIdenticas'=>$exactDuplicates,
            'gruposRepetidosIgnorados'=>$ignoredKeys,
            'filasRepetidasIgnoradas'=>$ignoredRows,
            'clavesUnicasNoRepetidas'=>count($groups)-$ignoredKeys,
            'gruposConDatosConflictivos'=>$conflictGroups,
            'sinFecha'=>$noDate,'sinReferencia'=>$noReference,
            'importesNoNumericos'=>$noPrice,
            'cancelacionesExplicitas'=>$rawCancelled,
            'gruposConIncidencias'=>$uncertain,
            'porHoja'=>$counts,'porMes'=>$perMonth,
            'criterio'=>'Contrato/referencia identifica un expediente; ningún contrato se suma al monto vendido por asesor.',
            'listoParaActivar'=>false
        ];
        return ['auditoria'=>$audit,'registros'=>$rows];
    }finally{$zip->close();}
}
/** Cache privada para 2026, excluyendo todos los contratos de clave repetida. */
function veLeerContratosAnio(string $filename,int $year=VE_YEAR):array {
    if($year!==VE_YEAR)throw new InvalidArgumentException('Anio fuera de alcance QA.');
    return veProcesarContratosOriginales($filename,(string)$year,true)['registros'];
}
function veAuditContratos(string $filename):array {
    return veProcesarContratosOriginales($filename,null,false)['auditoria'];
}
/** Detalle de un mes para vistas de contratos; nunca sumar al KPI de ventas. */
function veLeerContratosOriginales(string $filename,string $month):array {
    return veProcesarContratosOriginales($filename,$month,true)['registros'];
}
/**
 * Comparación diagnóstica de fuentes NO aditivas. No se exige igualdad:
 * Comercial registra ventas mensuales por asesor; Cobranza expedientes.
 */
function veConciliarFuentesOriginales(?array $comercial,?array $contracts):array {
    if(!is_array($comercial)||!is_array($contracts)||
       !isset($comercial['meses'])||!isset($contracts['porMes']))
        return ['estado'=>'SIN_COMPARACION','sumarAmbasFuentes'=>false,'meses'=>[]];
    $months=array_unique(array_merge(array_keys($comercial['meses']),
                                      array_keys($contracts['porMes'])));
    sort($months,SORT_STRING);$items=[];
    foreach($months as $month){
        $sales=$comercial['meses'][$month]??null;
        $contract=$contracts['porMes'][$month]??null;
        if($sales===null&&$contract===null)continue;
        $items[$month]=[
            'mes'=>$month,
            'ventasComercialCentavos'=>$sales['ventasCentavos']??null,
            'contratosCandidatos'=>$contract['candidatos']??0,
            'contratosUnicosNoRepetidos'=>$contract['contratosUnicosNoRepetidos']??0,
            'filasRepetidasIgnoradas'=>$contract['filasRepetidasIgnoradas']??0,
            'contratosPorOrigen'=>$contract['porHoja']??[],
            'importeNominalContratosCentavos'=>$contract['importeNominalCandidatosCentavos']??null,
            'importeNominalSinRepetidosCentavos'=>$contract['importeNominalSinRepetidosCentavos']??null,
            'diferenciaSoloDiagnosticaCentavos'=>$sales!==null&&$contract!==null?
                ($sales['ventasCentavos']-$contract['importeNominalCandidatosCentavos']):null,
            'sumarAmbasFuentes'=>false
        ];
    }
    return ['estado'=>'ORIGENES_COMPLEMENTARIOS','sumarAmbasFuentes'=>false,
        'prohibidoSumaComercialMasContratos'=>true,'meses'=>$items,
        'nota'=>'No son dos listados de ventas a sumar: uno es mensual Comercial y otro detalle de expedientes, con fechas y condiciones distintas.'];
}
/** Descarga solo los dos IDs permitidos. No muestra datos personales ni contenido del libro. */
