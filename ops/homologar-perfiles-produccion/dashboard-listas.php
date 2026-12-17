<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli' && realpath((string)($_SERVER['SCRIPT_FILENAME']??''))===__FILE__){http_response_code(404);exit;}
/* A closed collection of lists; source map and projected fields generated at build time. */
const JJP_DASHBOARD_LISTS = __SOURCES__;
function jjp_dashboard_list_filter($raw): array {
    if (!is_string($raw) || strlen($raw)>200) throw new InvalidArgumentException('MES_INVALIDO');
    if ($raw==='') return [];
    $values=explode(',',$raw);
    if (count($values)>8) throw new InvalidArgumentException('MES_INVALIDO');
    foreach($values as $v) if (!preg_match('/\A(?:20\d{2}-(?:0[1-9]|1[0-2])|ENERO|FEBRERO|MARZO|ABRIL|MAYO|JUNIO|JULIO|AGOSTO|SEPTIEMBRE|OCTUBRE|NOVIEMBRE|DICIEMBRE)\z/D',$v)) throw new InvalidArgumentException('MES_INVALIDO');
    return array_values(array_unique($values));
}
function jjp_dashboard_list_query(string $id,array $months=[],bool $sample=false): array {
    $s=JJP_DASHBOARD_LISTS[$id]??null;
    if (!is_array($s)) throw new InvalidArgumentException('LISTA_NO_AUTORIZADA');
    if ($months && !$s['monthly']) throw new InvalidArgumentException('FILTRO_NO_AUTORIZADO');
    // No external URL, OData, field selection or Graph cursor accepted from the browser.
    $path='/v1.0/sites/'.$s['site'].'/lists/'.$id.'/items';
    $query=['$expand'=>'fields','$top'=>$sample?1:500];
    if($months) $query['$filter']=implode(' or ',array_map(static fn($m)=>"fields/Mes eq '".$m."'",$months));
    return [$path,'https://graph.microsoft.com'.$path.'?'.http_build_query($query,'','&',PHP_QUERY_RFC3986)];
}
function jjp_dashboard_list_rows(string $id, array $months): array {
    [$path,$url]=jjp_dashboard_list_query($id,$months);
    $allowed=array_fill_keys(JJP_DASHBOARD_LISTS[$id]['fields'],true);
    $rows=[];
    foreach(jjp_dashboard_graph_pages($url,$path,100) as $row){
        if(!is_array($row)||!isset($row['id'])||!is_array($row['fields']??null))throw new RuntimeException('LISTA_RESPUESTA_INCOMPLETA');
        if(count($rows)>=50000)throw new RuntimeException('LISTA_LIMITE_SUPERADO');
        // Never return columns beyond those consumed by the current Dashboard transform.
        $fields=array_intersect_key($row['fields'],$allowed);
        $rows[]=['id'=>(string)$row['id'],'fields'=>(object)$fields,'createdDateTime'=>is_string($row['createdDateTime']??null)?$row['createdDateTime']:null];
    }
    return $rows;
}
