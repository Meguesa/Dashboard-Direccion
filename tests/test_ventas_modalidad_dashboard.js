// Pruebas del desglose y de las dos tablas sin datos personales ni llamadas a Graph.
"use strict";
const assert=require("node:assert/strict");
const fs=require("node:fs");
const path=require("node:path");
const vm=require("node:vm");
const base=path.join(__dirname,"..","cpanel-preview-20261105","dashboard-egresos-preview");
const source=fs.readFileSync(process.argv[2]||path.join(base,"app.js"),"utf8");
const index=fs.readFileSync(process.argv[3]||path.join(base,"index.php"),"utf8");
const names=[
  "normalizarTexto","normalizarClaveComparacion","obtenerTipoContratoServicioCapillas",
  "normalizarModalidadContratoDashboard","claveContratoModalidadDashboard",
  "obtenerModalidadServicioDashboard","crearIndiceModalidadesContratoDashboard",
  "obtenerModalidadContratoDashboard","obtenerMontoVenta","obtenerUnidadesVenta",
  "redondear2","calcularTiposServicioDesdeVentas","renderTablaVentasTipoServicio",
  "renderTablaVentasContratos","renderTablaServiciosRecientesCapillas","renderTablaServiciosRecientes"
];
const bodies=Object.fromEntries(["tablaVentasTipoServicioBody","tablaVentasContratosBody","tablaServiciosRecientesBody"].map(id=>[id,{innerHTML:""}]));
let ventas=[],contratos=[],servicios=[];
const ctx={
  document:{getElementById:id=>bodies[id]},state:{datos:{servicios:[]}},
  obtenerVentasPorAsesorBase:()=>ventas,sumarVentasPrevision:()=>ventas.reduce((n,v)=>n+(v.montoVenta||0),0),
  obtenerContratosVentas:()=>contratos,obtenerNombreClienteVenta:()=>"Cliente de prueba",
  escaparHtml:x=>String(x),formatoMoneda:x=>String(x),formatoNumero:x=>String(x),formatoPorcentaje:x=>String(x),
  obtenerServiciosCapillasMes:()=>servicios,obtenerServiciosMes:()=>servicios,
  obtenerNumeroServicioOrden:()=>1,convertirFechaServicio:x=>new Date(x),
  obtenerFechaEfectivaServicio:x=>x.fechaServicio,formatearFechaCorta:()=>"10/12/2026",
  normalizarTipoServicioCapillasDashboard:x=>x,obtenerTimestampServicio:()=>1,
  formatearFechaServicio:()=>"10/12/2026",obtenerUbicacionServicio:x=>x.sucursal
};
vm.createContext(ctx);
for(const n of names){
  const a=source.indexOf("function "+n+"("),b=source.indexOf("\n}",a);
  assert.ok(a>=0&&b>a,n);vm.runInContext(source.slice(a,b+2),ctx);
}
const ui={referenciaContrato:"TEST - SKU - 0001",previsionUsoInmediato:"USO INMEDIATO",fechaServicio:"2026-12-10T16:00:00Z",tipoServicio:"Cremación",numeroServicio:"1",sucursal:"APODACA"};
const pre={...ui,referenciaContrato:"TEST-SKU-0002",previsionUsoInmediato:"PREVISIÓN"};
const ambiguity={...ui,referenciaContrato:"TEST-SKU-0003"};
const duplicate={...ambiguity,previsionUsoInmediato:"PREVISION"};
const idx=ctx.crearIndiceModalidadesContratoDashboard([ui,pre,ambiguity,duplicate]);
assert.equal(ctx.obtenerModalidadContratoDashboard({numeroContrato:"test-sku-0001",tipoContrato:"CHURUBUSCO"},idx),"UI");
assert.equal(ctx.obtenerModalidadContratoDashboard({numeroContrato:"TEST-SKU-0002"},idx),"Previsión");
assert.equal(ctx.obtenerModalidadContratoDashboard({numeroContrato:"TEST-SKU-0003"},idx),"Sin clasificar");
assert.equal(ctx.obtenerModalidadContratoDashboard({numeroContrato:"TEST-SKU-0004",tipoContrato:"PREVISION"},idx),"Previsión");
assert.equal(ctx.obtenerModalidadContratoDashboard({numeroContrato:"TEST-SKU-0001",tipoContrato:"PREVISION"},idx),"Sin clasificar");
assert.equal(ctx.obtenerModalidadContratoDashboard({numeroContrato:"TEST-SKU-0009",referencia:"TEST-SKU-0001",tipoContrato:"LOTES"},idx),"Sin clasificar");
assert.equal(ctx.obtenerModalidadContratoDashboard({numeroContrato:"TEST-SKU-000",tipoContrato:"CHURUBUSCO"},idx),"Sin clasificar");
assert.equal(ctx.obtenerModalidadServicioDashboard({previsionUsoInmediato:"UI"}),"UI");
assert.equal(ctx.obtenerModalidadServicioDashboard({previsionUsoInmediato:"Previsión"}),"Previsión");
assert.equal(ctx.obtenerModalidadServicioDashboard({tipoServicio:"Cremación"}),"Sin clasificar");
const renderVentas=()=>{ctx.renderTablaVentasTipoServicio("2026-12");return bodies.tablaVentasTipoServicioBody.innerHTML};
ventas=[{montoVenta:1000,serviciosAf:0,serviciosCh:0,totalUnidades:0}];
assert.match(renderVentas(),/Pendiente de captura/);
ventas.push({montoVenta:1500,serviciosCh:1,totalUnidades:1});
assert.match(renderVentas(),/Servicios CH/);assert.match(renderVentas(),/Desglose parcial/);
ventas=[{montoVenta:1500,serviciosCh:1,totalUnidades:1}];
assert.match(renderVentas(),/Servicios CH/);assert.doesNotMatch(renderVentas(),/Desglose parcial/);
ventas=[];assert.match(renderVentas(),/Sin información/);
ctx.state.datos.servicios=[ui,pre];
contratos=[{id:1,numeroContrato:"TEST-SKU-0001",tipoServicio:"Cremación",montoVenta:123}];
ctx.renderTablaVentasContratos("2026-12");
let html=bodies.tablaVentasContratosBody.innerHTML;
assert.equal((html.match(/<td>/g)||[]).length,5);
assert.match(html,/<td>UI<\/td>/);assert.match(html,/<td>123<\/td>/);
contratos=[];ctx.renderTablaVentasContratos("2026-12");assert.match(bodies.tablaVentasContratosBody.innerHTML,/colspan="5"/);
servicios=[ui,pre];ctx.renderTablaServiciosRecientesCapillas("2026-12");
html=bodies.tablaServiciosRecientesBody.innerHTML;
assert.equal((html.match(/<td>/g)||[]).length,12);
assert.match(html,/<td>UI<\/td>/);assert.match(html,/<td>Previsión<\/td>/);
servicios=[];ctx.renderTablaServiciosRecientesCapillas("2026-12");assert.match(bodies.tablaServiciosRecientesBody.innerHTML,/colspan="6"/);
function table(cls,body,n){
  const a=index.indexOf(cls),b=index.indexOf("</table>",a),t=index.slice(a,b);
  assert.ok(a>=0&&b>a&&t.includes(body));
  assert.equal((t.match(/<th>/g)||[]).length,n);
  assert.equal((t.match(/<td>/g)||[]).length,n);
  if(body!=="tablaVentasTipoServicioBody")assert.match(t,/<th>Modalidad<\/th>/);
}
table("detail-table-ventas-contratos","tablaVentasContratosBody",5);
table("tabla-servicios-recientes-capillas","tablaServiciosRecientesBody",6);
table("detail-table-ventas-servicio","tablaVentasTipoServicioBody",5);
console.log("PASS: modalidades verificadas, conflicto/no coincidencia sin clasificar, desglose pendiente/parcial y columnas correctas.");
