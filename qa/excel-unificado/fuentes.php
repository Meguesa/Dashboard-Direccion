<?php
declare(strict_types=1);
/* Las ubicaciones son configuracion; no se guardan tokens ni secretos. */
return [
    'ingresos'=>['drive'=>JJP_COBRANZA_DRIVE_ID,'folder'=>'2. Reportes','layout'=>'mensual_por_anio',
        'pattern'=>'/^(ENERO|FEBRERO|MARZO|ABRIL|MAYO|JUNIO|JULIO|AGOSTO|SEPTIEMBRE|OCTUBRE|NOVIEMBRE|DICIEMBRE) (20\d{2})\.xlsx$/iD','schema'=>'ingresos'],
    'egresos'=>['drive'=>EG_DRIVE,'anchor'=>EG_ITEM,'anchorName'=>'RELACION DE PAGOS 2026.xlsx','layout'=>'anual',
        'pattern'=>'/^RELACION DE PAGOS (20\d{2})\.xlsx$/iD','schema'=>'egresos'],
    'ventas'=>['drive'=>VE_DRIVE_COMERCIAL,'anchor'=>VE_ITEM_COMERCIAL,'anchorName'=>'Ventas 2026.xlsx','layout'=>'anual',
        'pattern'=>'/^Ventas (20\d{2})\.xlsx$/iD','schema'=>'ventas'],
    'contratos'=>['drive'=>VE_DRIVE_COBRANZA,'id'=>VE_ITEM_CONTRATOS,'name'=>'CONTRATOS.xlsx','layout'=>'unico','schema'=>'contratos'],
    'marketing'=>['drive'=>'b!pSW2I1Bfqk2JYtlsmGN6LHDnY1ILcuZGv2EfFdV9rplPAV4rL4C_QoZl8LbKac5c',
        'anchor'=>'01NHWSBM3SYL2HZGRFXBCL4LVW2ZFRMEHF','anchorName'=>'Master KPIs_Marketing_Digital_2026.xlsx','layout'=>'anual',
        'pattern'=>'/^Master KPIs_Marketing_Digital_(20\d{2})\.xlsx$/iD','schema'=>'marketing'],
];
