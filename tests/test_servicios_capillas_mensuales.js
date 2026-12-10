// Regresion de conciliacion: fuente Operaciones vs BI_Servicios.
// Ejecutar: TZ=America/Monterrey node tests/test_servicios_capillas_mensuales.js
"use strict";
const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const vm = require("node:vm");
const file = path.join(__dirname, "..", "cpanel-preview-20261105", "dashboard-egresos-preview", "servicios-capillas-directos.js");
const js = fs.readFileSync(file, "utf8");
const c = { window:{}, console, Intl, Date, document:{} };
vm.createContext(c);
vm.runInContext(js, c);
const api=c.window.JJPCapillasDirecto;
assert.ok(api && api.CORTE==="2026-12");
const now=new Date("2026-12-03T17:05:00Z");
const r=(id,ref,type,start,end,ubic,usage="USO INMEDIATO",modo=false)=>({
  id:String(id), fields: {
    Title:ref, Referencia:ref, field_1:""+id,
    field_2:"FINADO "+id, field_9:usage,
    field_11:"ASESOR", field_32:type,
    field_36:start, field_37:end,
    field_39:ubic, field_40:"SALA 1",
    Created:"2026-12-01T14:00:00Z", ModoPrueba:modo
  }
});
const ops=[
  r(745,"VI-4397-AF","INHUMACIÓN","2026-12-01T16:00:00Z","2026-12-02T16:00:00Z","APODACA"),
  r(746,"VC-5595","CREMACIÓN","2026-12-03T00:00:00Z","2026-12-04T00:00:00Z","CHURUBUSCO"),
  r(747,"VI-4287-AF","INHUMACIÓN","2026-12-03T15:00:00Z","2026-12-03T21:30:00Z","APODACA"),
  r(748,"VC-4398-AF","CREMACIÓN","2026-12-03T18:00:00Z","2026-12-04T18:00:00Z","APODACA"),
  r(749,"VI-1713-AF","INHUMACIÓN","2026-12-03T19:00:00Z","2026-12-04T18:00:00Z","APODACA","PREVISIÓN"),
  r(744,"VC-5594","CREMACIÓN","2026-11-30T17:00:00Z","2026-12-01T18:00:00Z","CHURUBUSCO"),
  r(999,"PRUEBA","CREMACIÓN","2026-12-01T18:00:00Z","2026-12-02T18:00:00Z","APODACA","USO INMEDIATO",true)
];
const direct = ops.map(x=>api.transformar(x,now)).filter(Boolean);
assert.equal(direct.length,5, "cinco servicios iniciados/programados en diciembre");
const oldBI=[
  {origen:"Capillas",tipoOrigen:"Capillas",mes:"2026-12",referenciaContrato:"VI-4397-AF",finado:"FINADO 745"},
  {origen:"Capillas",tipoOrigen:"Capillas",mes:"2026-12",referenciaContrato:"VC-5594",finado:"FINADO 744"},
  {origen:"Capillas",tipoOrigen:"Capillas",mes:"2026-11",referenciaContrato:"OTRO-NOVIEMBRE",finado:"HIST NOV"},
  {origen:"Parque",tipoOrigen:"Parque",mes:"2026-12",referenciaContrato:"PARQUE",finado:"PARQUE DIC"}
];
const mix=api.fusionar(oldBI,direct,now);
assert.equal(mix.iniciados,3);
assert.equal(mix.concluidos.length,1,"velación de 1 de diciembre ya finalizada");
assert.equal(mix.programados.length,2);
assert.equal(mix.pendientes.length,0);
assert.equal(mix.ausentesEnBI,4,"cuatro servicios de diciembre faltan en BI");
assert.equal(mix.servicios.filter(x=>x.origen==="Capillas"&&x.mes==="2026-12").length,5,"el contador debe mostrar cinco, iniciados y programados");
assert.equal(mix.registrados,5,"total operativo registrado para diciembre");
assert.equal(mix.servicios.filter(x=>x.mes==="2026-11").length,1,"historico intacto");
assert.equal(mix.servicios.filter(x=>x.origen==="Parque").length,1,"parque intacto");
assert.equal(mix.servicios.filter(x=>x.origen==="Capillas"&&x.previsionUsoInmediato==="PREVISIÓN").length,1,"programado de previsión también debe contar");
assert.equal(mix.servicios.filter(x=>x.origen==="Capillas"&&x.previsionUsoInmediato==="USO INMEDIATO"&&x.mes==="2026-12").length,4,"desglose debe ser 4 UI y 1 previsión");
assert.equal(mix.programados.filter(x=>x.previsionUsoInmediato==="PREVISIÓN").length,1);
assert.equal(api.mesLocal(new Date("2026-12-01T04:00:00Z")),"2026-11","fecha local de Monterrey");
assert.equal(api.mesLocal(new Date("2026-12-01T06:00:00Z")),"2026-12");
const extra = r(750,"CD-2026","CREMACIÓN DIRECTA (SIN VELACIÓN)",null,null,"CREMATORIO");
extra.fields.FechayHoraInicioCrematorio="2026-12-03T18:00:00Z";
const cd=api.transformar(extra,now);
assert.equal(cd.agendaSinVelacion,true);
assert.equal(cd.sala,"");
assert.equal(cd.estadoDirectoMensual,"programado");
const fail=r(751,"CD-SIN-FECHA","CREMACIÓN DIRECTA (SIN VELACIÓN)",null,null,"CREMATORIO");
fail.fields.Created="2026-12-02T14:00:00Z";
const sinFecha=api.transformar(fail,now);
assert.equal(sinFecha.sinFechaConfirmada,true);
assert.equal(api.separar([sinFecha],now).pendientes.length,1);
const conSinFecha=api.fusionar(oldBI,direct.concat([sinFecha]),now);
assert.equal(conSinFecha.registrados,6,"también contar registrado sin horario confirmado");
assert.equal(conSinFecha.pendientes.length,1);
const home=r(752,"DOM-2026","INHUMACIÓN","2026-12-01T14:00:00Z","2026-12-02T14:00:00Z","DOMICILIO");
const domicilio=api.transformar(home,now);
assert.equal(domicilio.ubicacionServicio,"DOMICILIO");
assert.equal(domicilio.sala,"");
const repoGraph=fs.readFileSync(path.join(__dirname,"..","cpanel-preview-20261105","dashboard-egresos-preview","graph.js"),"utf8");
const repoApp=fs.readFileSync(path.join(__dirname,"..","cpanel-preview-20261105","dashboard-egresos-preview","app.js"),"utf8");
assert.ok(repoGraph.includes("serviciosCapillasMensuales: agendaCapillasOperaciones.serviciosMensuales"));
assert.ok(repoApp.includes("window.JJPCapillasDirecto.fusionar"));
assert.ok(repoApp.includes("capillasConfiables ? formatoNumero(totalCapillas) :"));
console.log("PASS: total 5 = 3 iniciados + 2 programados (4 UI, 1 Previsión); sin fecha también cuenta; histórico y Parque intactos");

// UI: no mostrar el resumen cuando los datos son válidos, ni dejar un hueco.
let avisoCapillas = null;
c.document.getElementById = id => id === "estadoConciliacionCapillas" ? avisoCapillas : null;
c.document.querySelector = selector => ({
  insertAdjacentElement(pos, el) { avisoCapillas = el; }
});
c.document.createElement = () => ({
  style: {}, setAttribute() {},
  remove() { avisoCapillas = null; }
});
const estado = { datos: {
  serviciosCapillasDirectosVerificados: true,
  servicios: mix.servicios,
  serviciosCapillasError: ""
}};
api.mostrarEstado(estado,["2026-12"]);
assert.equal(avisoCapillas,null,"sin aviso informativo cuando la fuente esta validada");
estado.datos.serviciosCapillasDirectosVerificados=false;
estado.datos.serviciosCapillasError="Error de conexión de prueba";
api.mostrarEstado(estado,["2026-12"]);
assert.match(avisoCapillas.textContent,/ADVERTENCIA/);
assert.match(avisoCapillas.textContent,/Error de conexión de prueba/);
estado.datos.serviciosCapillasDirectosVerificados=true;
api.mostrarEstado(estado,["2026-12"]);
assert.equal(avisoCapillas,null,"retirar la advertencia y su contenedor al recuperar la lectura");
estado.datos.serviciosCapillasDirectosVerificados=false;
api.mostrarEstado(estado,["2026-11"]);
assert.equal(avisoCapillas,null,"no agregar avisos a periodos históricos");
console.log("PASS: aviso informativo oculto, advertencia de error conservada y sin espacio residual.");


 // Regresión comercial: conservar importes sin alterar estados, histórico ni Parque.
const importes = [[59500,59500],[41300,43400],[34050,36150],[41300,43400],[30875,37875]];
const monetarios = ops.slice(0,5).map((x,i)=>api.transformar({
  ...x, fields:{...x.fields,field_12:importes[i][0],field_27:importes[i][1]}
},now));
const parque = {...oldBI[3],previsionUsoInmediato:"USO INMEDIATO",precioTotalServicio:12500,asesor:"PARQUE"};
const historico = {...oldBI[2],previsionUsoInmediato:"USO INMEDIATO",precioVenta:7000,asesor:"HISTORICO"};
const fusion = api.fusionar([oldBI[0],oldBI[1],historico,parque],monetarios,now);
assert.equal(fusion.registrados,mix.registrados);
assert.equal(fusion.iniciados,mix.iniciados);
assert.equal(fusion.programados.length,mix.programados.length);
assert.equal(fusion.pendientes.length,mix.pendientes.length);
assert.equal(fusion.servicios.find(x=>x.origen==="Parque"),parque);
assert.equal(fusion.servicios.find(x=>x.mes==="2026-11"),historico);
assert.equal(monetarios[1].precioVenta,41300);
assert.equal(monetarios[1].precioTotalServicio,43400);
assert.equal(api.transformar(ops[0],now).precioVenta,null);
assert.equal(api.transformar({...ops[0],fields:{...ops[0].fields,field_12:0}},now).precioVenta,0);
// Ejecutar las funciones comerciales reales, no duplicar la fórmula en la prueba.
const nombres=["sumarVentasUiPeriodo","calcularVentasUiPorResponsable","obtenerServiciosUsoInmediatoBiServicios","esServicioUsoInmediatoBiServicios","obtenerAsesorServicioUi","obtenerMontoServicioUi","obtenerMontoServicioUiCapillas","obtenerCampoFlexible","obtenerNumeroCampoFlexible","obtenerOrigenServicio","normalizarTexto","normalizarClaveComparacion","redondear2"];
const funciones=nombres.map(n=>{
  const inicio=repoApp.indexOf("function "+n+"(");
  assert.ok(inicio>=0,n);
  const fin=repoApp.indexOf("\n}",inicio);
  assert.ok(fin>inicio,n);
  return repoApp.slice(inicio,fin+2);
}).join("\n");
const ventasCtx={state:{datos:{servicios:fusion.servicios}},coincidePeriodoServicio:(s,m)=>s.mes===m};
vm.createContext(ventasCtx);
vm.runInContext(funciones,ventasCtx);
assert.equal(ventasCtx.sumarVentasUiPeriodo("2026-12"),188650);
assert.equal(ventasCtx.sumarVentasUiPeriodo("2026-11"),7000);
const porAsesor=ventasCtx.calcularVentasUiPorResponsable("2026-12");
assert.equal(porAsesor.find(x=>x.responsable==="ASESOR").montoUiCapillas,176150);
assert.equal(porAsesor.find(x=>x.responsable==="PARQUE").montoUiParque,12500);
console.log("PASS: UI comercial usa precio de venta Capillas, total Parque, excluye Previsión y preserva histórico.");
