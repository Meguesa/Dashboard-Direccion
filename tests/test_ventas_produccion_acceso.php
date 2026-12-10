<?php
declare(strict_types=1);
require_once __DIR__.'/../release/ventas-produccion/ventas-acceso.php';
function ok(bool $v,string $m):void {if(!$v)throw new RuntimeException($m);}
function ctx(array $m,bool $resolved=true):array{return ['resolved'=>$resolved,'dashboard_memberships'=>$m];}
$u='prueba@example.com';
ok(vpVentasPermitidas(ctx(['BI_COMERCIAL_LECTURA']),$u),'comercial');
ok(vpVentasPermitidas(ctx(['BI_MARKETING_LECTURA']),$u),'marketing');
ok(vpVentasPermitidas(ctx(['BI_OPERACIONES_LECTURA']),$u),'operaciones');
ok(vpVentasPermitidas(ctx(['CENTRO_CONTROL_PROPIETARIOS']),$u),'propietarios');
ok(!vpVentasPermitidas(ctx(['BI_FINANZAS_COBRANZA_LECTURA']),$u),'finanzas no ventas');
ok(!vpVentasPermitidas(ctx(['BI_FINANZAS_COBRANZA_LECTURA','BI_COMERCIAL_LECTURA']),$u),'prioridad finanzas');
ok(!vpVentasPermitidas(ctx(['CENTRO_CONTROL_MIEMBROS']),$u),'membresia generica no autoriza nuevo lector');
ok(!vpVentasPermitidas(ctx(['CENTRO_CONTROL_VISITANTES']),$u),'visitante no autoriza nuevo lector');
ok(!vpVentasPermitidas(ctx(['DASHBOARD_EXTERNOS_LECTURA']),$u),'externos sin permiso comercial acreditado');
ok(!vpVentasPermitidas(ctx(['BI_COMERCIAL_LECTURA'],false),$u),'resolucion fallida');
ok(!vpVentasPermitidas(ctx([]),'gabriel.guerra@juanpablo.com.mx'),'administrador sin contexto');
ok(vpVentasPermitidas(ctx(['CENTRO_CONTROL_MIEMBROS']),'gabriel.guerra@juanpablo.com.mx'),'administrador validado');
echo "PASS: roles, prioridad, contexto no resuelto y acceso histórico sin ampliación.\n";
