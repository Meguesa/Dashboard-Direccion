<?php
declare(strict_types=1);
/* CLI only. Independent PHP process avoids redeclaring the financial engines. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
if (realpath(__DIR__) !== '/home/juanpab1/bi-ingresos-privado/excel-unificado-qa') exit(1);
umask(0077);
try {
    require_once __DIR__.'/ejecucion.php';
    $config = require __DIR__.'/fuentes.php';
    xuRequire(isset($config['marketing']), 'MARKETING_CONFIG_AUSENTE');
    $lock = fopen(HS_DIR.'/unificado.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX|LOCK_NB)) {
        echo '{"marketing":"OCUPADO"}'.PHP_EOL;
        exit(0);
    }
    try {
        $cut = (new DateTimeImmutable('now',new DateTimeZone('America/Monterrey')))->format('Y-m');
        $state = hsRead('unificado_estado.json',['fuentes'=>[],'catalogos'=>[]]);
        $state['build'] = XU_BUILD;
        try {
            $token = hsToken();
            $items = xuDiscover('marketing',$config['marketing'],$token,$cut);
        } catch (Throwable $e) {
            // Keep previous catalog and cache available, but mark stale.
            $state['catalogos']['marketing'] = array_replace($state['catalogos']['marketing']??[],[
                'estado'=>'INCIDENCIA','codigo'=>'CATALOGO_O_PERMISO_NO_CERTIFICADO','ultimoIntentoUTC'=>hsNow()]);
            foreach ($state['catalogos']['marketing']['fuentes']??[] as $key) {
                if (preg_match('/^marketing-20\d{2}$/D',$key))
                    $state['fuentes'][$key]=array_replace($state['fuentes'][$key]??[],['estado'=>'INCIDENCIA','ultimoIntentoUTC'=>hsNow()]);
            }
            hsWrite('unificado_estado.json',$state);
            echo '{"marketing":"CATALOGO_O_PERMISO_NO_CERTIFICADO"}'.PHP_EOL;
            exit(1);
        }
        $state['catalogos']['marketing']=['estado'=>'VALIDADO','fuentes'=>array_keys($items),'verificadoUTC'=>hsNow()];
        // Current year first, then least recently checked historical sources.
        uasort($items, static function($a,$b) use ($state,$cut) {
            $year=substr($cut,0,4);
            $p=(int)($b['period']===$year)<=>(int)($a['period']===$year);
            if ($p) return $p;
            return strcmp($state['fuentes'][$a['key']]['ultimoIntentoUTC']??'',$state['fuentes'][$b['key']]['ultimoIntentoUTC']??'');
        });
        $state['pendientes']=array_values(array_filter($state['pendientes']??[],static fn($k)=>!str_starts_with((string)$k,'marketing-')));
        $started=microtime(true); $processed=0; $results=[]; $failed=false;
        foreach($items as $key=>$source) {
            if($processed>=8 || microtime(true)-$started>360) {
                $state['pendientes'][]=$key;
                continue;
            }
            $result=xuProcessSource($source,$token);
            $result['ultimoIntentoUTC']=hsNow();
            $state['fuentes'][$key]=$result;
            $results[$key]=$result['estado']??'INCIDENCIA';
            if (!in_array($results[$key],['VALIDADO','SIN_CAMBIOS'],true)) $failed=true;
            $processed++;
            hsWrite('unificado_estado.json',$state);
        }
        $state['marketingFinUTC']=hsNow();
        hsWrite('unificado_estado.json',$state);
        echo json_encode(['marketing'=>$failed?'INCIDENCIA':'VALIDADO','resultados'=>$results],JSON_THROW_ON_ERROR).PHP_EOL;
        exit($failed?1:0);
    } finally { flock($lock,LOCK_UN); fclose($lock); }
} catch (Throwable $e) {
    // Do not log tokens, paths returned by Graph, or any figures.
    echo '{"marketing":"EJECUCION_NO_CERTIFICADA"}'.PHP_EOL;
    exit(1);
}
