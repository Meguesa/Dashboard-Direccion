<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
umask(0077);
require_once dirname(__DIR__).'/ventas_engine.php';
require_once __DIR__.'/motor-ejercicios.php';
// Existing 2026 cron remains exactly the same function, separate from new years.
// Do not throw away the 2026 execution if the new annual source is unavailable.
$results=[];
try{$results['2026']=veRun(false);}catch(Throwable $e){$results['2026']=['estado'=>'INCIDENCIA'];}
try{$results['anuales']=jaRun();}catch(Throwable $e){$results['anuales']=['estado'=>'INCIDENCIA'];}
echo json_encode(['build'=>JJP_ANUAL_BUILD,'fechaUTC'=>gmdate('c'),'resultados'=>$results],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),PHP_EOL;
