// Regression: Events Parque, direct monthly and daily agenda.
// TZ=America/Monterrey node tests/test_servicios_parque_directos.js
"use strict";
const assert = require("node:assert/strict");
const fs = require("node:fs");
const vm = require("node:vm");
const path = require("node:path");
const dir = path.join(__dirname, "..", "cpanel-preview-20261105", "dashboard-egresos-preview");
const source = n => fs.readFileSync(path.join(dir,n), "utf8");
const now = new Date("2026-12-16T18:00:00Z");
const ctx = { window:{}, console, Date, Intl, document:{readyState:"loading",addEventListener(){}} };
vm.createContext(ctx);
vm.runInContext(source("servicios-capillas-directos.js"), ctx);
const api = ctx.window.JJPCapillasDirecto;
const row = (id, start, end, other={}) => ({id, fields:{
  Title:"PERSONA DE PRUEBA - PANTEON", Titular:"TITULAR PRUEBA", TitularSubstituto:"PERSONA DE PRUEBA",
  FechaHoraInicio:start, FechaHoraFin:end, Created:"2026-12-10T16:00:00Z",
  Numero_x0020_de_x0020_Contrato:"CONTRATO-SINTETICO", NumLote_x002f_Nicho:0,
  Ubicaci_x00f3_n:"APODACA", TipodeServicio:"DEPÓSITO DE CENIZAS", Servicio:"PARQUE",
  Seccion:"A", Manzana:"B", PrevisionUsoInmediato:"PREVISIÓN", ModoPrueba:false, ...other
}});
const data = [
  row("1","2026-12-16T17:00:00Z","2026-12-16T19:00:00Z"),
  row("2","2026-12-16T20:00:00Z","2026-12-16T20:00:00Z"),
  row("3","2026-12-20T17:00:00Z","2026-12-20T19:00:00Z"),
  row("4",null,null),
  row("5","2026-12-01T04:00:00Z","2026-12-01T05:00:00Z"), // November local
  row("6","2026-12-16T18:00:00Z","2026-12-16T19:00:00Z",{ModoPrueba:true}),
  row("7","2026-12-16T22:00:00Z","2026-12-16T21:00:00Z")
];
const direct = data.map(r=>api.transformarParque(r,now)).filter(Boolean);
assert.equal(direct.length,5);
assert.equal(direct[0].loteNicho,"0");
assert.equal(direct[0].finado,"PERSONA DE PRUEBA");
assert.equal(direct[1].estadoDirectoMensual,"programado");
assert.equal(direct[3].sinFechaConfirmada,true);
assert.equal(direct[4].fechaFin,"");
assert.equal(api.esCapillas(direct[0]),false);
const historical = {id:"anterior",tipoOrigen:"Parque",mes:"2026-11"};
const stale = {id:"atrasado",tipoOrigen:"Parque",mes:"2026-12"};
const capilla = {id:"capilla",tipoOrigen:"Capillas",mes:"2026-12"};
let merged=api.fusionarParque([historical,stale,capilla], [...direct,direct[0]]);
assert.equal(merged.length,7);
assert.ok(merged.includes(historical) && merged.includes(capilla) && !merged.includes(stale));
// Refresh replaces prior snapshot, including deletions, without removing other origins.
merged=api.fusionarParque(merged,direct.slice(1));
assert.equal(merged.length,6);
assert.ok(!merged.some(x=>x.idOrigen==="1"));
assert.equal(api.parqueVerificado({datos:{}},"2026-12"),false);
assert.equal(api.parqueVerificado({datos:{}},"2026-11"),true);
const calendar=source("dashboard-daily-calendar.js").replace(/\}\)\(\);\s*$/, "window.normalizarServicioPrueba = normalizarServicio;\n})();");
vm.runInContext(calendar,ctx);
const normalizar=ctx.window.normalizarServicioPrueba;
const begin=new Date("2026-12-16T13:00:00Z"), end=new Date("2026-12-17T04:00:00Z");
const events=direct.map(x=>normalizar(x,begin,end,now)).filter(Boolean);
assert.equal(events.length,3);
assert.equal(events[0].filaKey,"parque");
assert.equal(events[0].inicio.toISOString(),"2026-12-16T17:00:00.000Z");
assert.equal(events[0].estado,"Activo ahora");
assert.equal(events[1].minutoInicio,14*60);
assert.equal(events[1].fin.getTime(),events[1].inicio.getTime());
assert.match(events[1].horarioTexto,/cita puntual/);
assert.equal(events[2].fin,null);
assert.match(events[2].horarioTexto,/hora fin no registrada/);
const graph=source("graph.js");
vm.runInContext(graph.slice(graph.indexOf("async function* leerEventosOperaciones"),graph.indexOf("async function obtenerAgendaCapillasOperacionesSeguro")),ctx);
(async()=>{
  let pages=0;
  ctx.graphGet=async endpoint=>{
    pages++;
    if(pages===1) {
      assert.match(endpoint,/cd8cd331-1cef-4b42-b49a-10eaa3795351/);
      return {value:data.slice(0,2),"@odata.nextLink":"https://graph.microsoft.com/v1.0/test"};
    }
    return {value:data.slice(2)};
  };
  const result=await vm.runInContext("obtenerEventosParqueOperacionesSeguro()",ctx);
  assert.equal(pages,2);
  assert.equal(result.error,"");
  assert.equal(result.servicios.length,5);
  pages=0;
  ctx.graphGet=async()=>{if(++pages===1)return {value:data.slice(0,2),"@odata.nextLink":"next"};throw new Error("simulated");};
  const failed=await vm.runInContext("obtenerEventosParqueOperacionesSeguro()",ctx);
  assert.ok(failed.error);
  assert.equal(failed.servicios.length,0);
  console.log("PASS Parque: paginación, error parcial, histórico, deduplicación por ID, mes local, citas puntuales y fechas sin confirmar.");
})().catch(e=>{console.error(e);process.exitCode=1;});
