<?php
declare(strict_types=1);
require_once __DIR__.'/../cpanel-preview-20261105/private-code/ingresos_engine.php';
require_once __DIR__.'/../qa/ventas-excel-directo/lector-ventas-qa.php';
function veCheck(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);}
veCheck(veContractKey('VI - TEST - 4398-AF')===veContractKey('VI-TEST-4398AF'),'Normalizar sufijo AF comprobado');
veCheck(veContractKey('VI-TEST-04398AF')!==veContractKey('VI-TEST-4398AF'),'No perder ceros');
veCheck(veContractKey('VI-TEST-4398AF')!==veContractKey('VI-TEST-4398'),'No mezclar sucursal');
veCheck(veContractKey('AB-12-34')!==veContractKey('AB1-234'),'No eliminar delimitadores internos');
veCheck(veMode('Previsión')==='Previsión'&&veMode('USO INMEDIATO')==='UI'&&veMode('CHURUBUSCO')===null,'Modalidad explícita únicamente');
veCheck(veDate([26=>'31',27=>'FEBRERO',28=>'2026'],26)===null,'Fecha imposible rechazada');
veCheck(veMoney('39809.09517241379')===3980910,'Redondear cada contrato a centavos');
veCheck(veMoney('0')===0&&veMoney('')===null,'Distinguir cero y ausente');

$h=['Mes','Tipo_Registro','Fuente','Clave_Registro','Monto_Venta','Hoja_Origen','Fila_Origen','Numero_Contrato','Referencia','Total_Contrato'];
$aux=[[1,$h,[]],
    [2,['2026-12','Transaccion','CONTRATOS','a',100,'AGUA FRIA',30,'VI-TEST-1-AF','R1',100],[]],
    [3,['2026-12','Transaccion','CONTRATOS','b',300,'LOTES',60,'TS-TEST-3','R3',300],[]],
    [4,['2026-12','Transaccion','CONTRATOS','b',300,'LOTES',60,'TS-TEST-3','R3',300],[]]];
function rawRow(string $id,string $ref,$amount,$day,int $start):array{
    return [1=>$id,2=>$ref,25=>$amount,$start=>$day,$start+1=>'DICIEMBRE',$start+2=>2026];
}
$books=['DASHBOARD'=>$aux,'LOTES'=>[[50,rawRow('TS-TEST-3','R3',300,5,26),[]],
    [51,rawRow('TS-TEST-4','R4',50,null,26),[]]],
    'CHURUBUSCO'=>[[80,rawRow('VI-TEST-5','R5',200,6,28),[]]],
    'AGUA FRIA'=>[[30,rawRow('VI-TEST-1AF','R1',100,3,26),[]],
      [31,rawRow('VI-TEST-2AF','R2',250,4,28),[]],
      [32,rawRow('VI-TEST-6AF','R6',500,4,26)+[29=>'DICIEMBRE',30=>2026],[]]]];
$report=veAuditContracts(static fn($s)=>$books[$s]);
$m='2026-12';
veCheck($report['originales'][$m]['AGUA FRIA']['registros']===2,'Leer ambos diseños AF');
veCheck($report['originales'][$m]['AGUA FRIA']['centavos']===35000,'Importes AF');
veCheck($report['coincidencias_mes_importe'][$m]['AGUA FRIA']['registros']===1,'Coincidencia sufijo AF');
veCheck($report['incidencias'][$m]['AGUA FRIA']['original_ausente_en_auxiliar']===1,'Detectar contrato omitido');
veCheck($report['incidencias'][$m]['LOTES']['fila_origen_desactualizada']===1,'Detectar referencia a fila antigua');
veCheck($report['incidencias'][$m]['CONTRATOS']['clave_duplicada']===1,'No ocultar duplicados');
veCheck($report['incidencias'][$m]['LOTES']['fecha_ausente_invalida_o_ambigua']===1,'Fecha sin día');
veCheck($report['listo_para_corte']===false,'No autorizar corte');
veCheck(!str_contains(json_encode($report),'VI-TEST'),'No emitir datos individuales');

$monthly=[
 [2,[0=>'ASESOR',6=>'MONTO TOTAL'],[]],
 [3,[7=>'AF',8=>'CH',9=>'UI'],[]],
 [4,[0=>'TEST',1=>100,6=>100,7=>1],[]],
 [5,[0=>'TEST 2',1=>150,6=>150],[]],
 [6,[0=>'TOTAL',6=>250,22=>1],[6=>'SUM(G4:G5)']]
];
$r=veAuditMonthly($monthly);
veCheck($r['control_centavos']===25000&&$r['suma_filas_centavos']===25000&&$r['semanas_centavos']===25000,'Conciliar control mensual y semanal');
veCheck($r['filas_con_venta_sin_unidades']===1,'Detectar desglose no capturado');
veCheck($r['unidades_por_columna_original']['H']['unidades']===1,'Conservar columnas originales');
$monthly[4][2][6]='SUM(G5:G5)';
try{veAuditMonthly($monthly);throw new LogicException('Aceptó control incorrecto');}catch(RuntimeException $e){}
echo "PASS: originales, modalidades explícitas, AF, discrepancias, montos, fecha y control mensual.\n";

if(isset($argv[1])){
    $r=veAuditWorkbook($argv[1],'CONTRATOS');
    veCheck($r['originales'][$m]['LOTES']['registros']===1,'Lectura XLSX real LOTES');
    veCheck($r['originales'][$m]['CHURUBUSCO']['registros']===1,'Lectura XLSX real CHURUBUSCO');
    veCheck($r['originales'][$m]['AGUA FRIA']['registros']===2,'Lectura XLSX real ambos diseños AF');
    veCheck($r['incidencias'][$m]['AGUA FRIA']['original_ausente_en_auxiliar']===1,'XLSX: contrato faltante en auxiliar');
    echo "PASS: lector XLSX completo en fixture sin datos personales.\n";
}
