<?php
declare(strict_types=1);
/* Mismo contexto de autorización del Portal; no confiar en roles enviados por JS. */
if(PHP_SAPI!=='cli'&&realpath((string)($_SERVER['SCRIPT_FILENAME']??''))===__FILE__){http_response_code(404);exit;}
function vpVentasPermitidas(array $context,string $email):bool{
    if(($context['resolved']??false)!==true)return false;
    $m=$context['dashboard_memberships']??[];
    if(!is_array($m)||!$m)return false;
    // Piloto validado y propietarios del Centro de Control tienen acceso de Dirección.
    if(strtolower(trim($email))==='gabriel.guerra@juanpablo.com.mx'||in_array('CENTRO_CONTROL_PROPIETARIOS',$m,true))return true;
    // La prioridad vigente de perfiles coloca Finanzas/Cobranza antes de Comercial.
    if(in_array('BI_FINANZAS_COBRANZA_LECTURA',$m,true))return false;
    foreach(['BI_COMERCIAL_LECTURA','BI_MARKETING_LECTURA','BI_OPERACIONES_LECTURA'] as $g)
        if(in_array($g,$m,true))return true;
    // Membresías genéricas/externas no acreditan autorización comercial específica.
    return false;
}
function vpPuedeLeerVentas():bool{
    if(!portal_is_authenticated())return false;
    $context=portal_authorization_context();
    return portal_user_can_tool('dashboard',$context)&&vpVentasPermitidas($context,(string)(portal_user()['email']??''));
}

/** Administrador: evidencia acotada del cron combinado, nunca su contenido bruto. */
function vpEstadoCronVentas():string{
    if(strtolower(trim((string)(portal_user()['email']??'')))!=='gabriel.guerra@juanpablo.com.mx')return '';
    $file='/home/juanpab1/bi-ingresos-privado/cron_ventas_qa.log';
    if(!is_readable($file))return 'Cron combinado: ejecución aún no acreditada.';
    $raw=@file_get_contents($file,false,null,0,65536);
    $r=is_string($raw)?json_decode(trim($raw),true):null;
    $stamp=strtotime((string)($r['fechaUTC']??''));
    if(!is_array($r)||($r['build']??null)!=='20261210-ejercicios-2027-1'||$stamp===false||$stamp>time()||time()-$stamp>1800)
        return 'Cron combinado: ejecución reciente aún no acreditada.';
    $old=$r['resultados']['2026']['estado']??'';
    $annual=$r['resultados']['anuales']['estado']??'';
    $ok=in_array($old,['auditado','sin_cambios'],true)&&in_array($annual,['AUDITADO','SIN_CAMBIOS','PENDIENTE_NUEVO_EJERCICIO'],true);
    $date=(new DateTimeImmutable('@'.$stamp))->setTimezone(new DateTimeZone('America/Monterrey'))->format('d/m/Y H:i:s');
    return 'Cron combinado: '.$date.' (Monterrey) · '.($ok?'ejecución correcta':'revisar incidencia');
}
