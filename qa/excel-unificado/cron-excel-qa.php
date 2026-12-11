<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/ejecucion.php';
$config=require __DIR__.'/fuentes.php';
$result=xuRunQa($config);
echo json_encode($result,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).PHP_EOL;
exit(($result['estado']??'')==='QA_EJECUTADO'?0:1);
