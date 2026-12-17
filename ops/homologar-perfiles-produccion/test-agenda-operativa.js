// Prueba local de integración contra los cuatro archivos JS generados.
// node test-agenda-operativa.js helper.js graph.js app.js calendar.js
"use strict";
const assert = require("node:assert/strict");
const fs = require("node:fs");
const vm = require("node:vm");
const [helperPath, graphPath, appPath, calendarPath] = process.argv.slice(2);
const now = new Date("2026-12-17T18:00:00Z");
class MockDate extends Date {
  constructor(...args) { super(...(args.length ? args : [now])); }
}
const read = path => fs.readFileSync(path, "utf8");
const cap = (id, ini, fin, other={}) => ({id, fields:{
  field_1:id, field_2:"PRUEBA "+id, field_32:"INHUMACIÓN",
  field_39:"CHURUBUSCO", field_40:"SALA 1",
  field_36:ini, field_37:fin, Created:"2026-12-16T16:00:00Z",
  Referencia:id, ...other
}});
const par = (id, ini, fin, other={}) => ({id, fields:{
  Title:"PRUEBA "+id, FechaHoraInicio:ini, FechaHoraFin:fin,
  Created:"2026-12-16T16:00:00Z", TipodeServicio:"INHUMACIÓN",
  Servicio:"PARQUE", Numero_x0020_de_x0020_Contrato:"REF-IGUAL",
  ...other
}});
const datosCapillas=[
  cap("c-pasado","2026-11-20T14:00:00Z","2026-11-20T20:00:00Z"),
  cap("c-hoy","2026-12-17T14:00:00Z","2026-12-17T20:00:00Z"),
  cap("c-futuro","2026-12-20T14:00:00Z","2026-12-20T20:00:00Z"),
  cap("c-prueba","2026-12-17T14:00:00Z","2026-12-17T20:00:00Z",{ModoPrueba:true}),
  cap("c-cremacion",null,null,{field_32:"CREMACIÓN DIRECTA (SIN VELACIÓN)",
    field_39:"CREMATORIO",FechayHoraInicioCrematorio:"2026-12-20T15:00:00Z"})
];
const datosParque=[
  par("p-pasado","2026-11-20T15:00:00Z","2026-11-20T16:00:00Z"),
  par("p-activo","2026-12-17T17:00:00Z","2026-12-17T19:00:00Z"),
  par("p-programado","2026-12-17T20:00:00Z","2026-12-17T21:00:00Z"),
  par("p-futuro","2026-12-20T15:00:00Z","2026-12-20T16:00:00Z"),
  par("p-pendiente",null,null),
  par("p-prueba","2026-12-17T17:00:00Z","2026-12-17T19:00:00Z",{ModoPrueba:true})
];
const ctx = {Date:MockDate, Intl, console, state:{datos:{}},
  window:{dashboardAccess:{permissions:{servicios:true}},
    requestAnimationFrame(){}},
  document:{readyState:"loading",addEventListener(){}},
  graphGet:async endpoint=>({value:endpoint.includes("cd8cd331")?datosParque:datosCapillas})
};
vm.createContext(ctx);
vm.runInContext(read(helperPath),ctx);
const graph=read(graphPath);
const funciones=graph.slice(graph.indexOf("async function* leerEventosOperaciones"));
vm.runInContext(funciones,ctx);
const app=read(appPath);
const first=app.indexOf("window.estadoAgendaOperativa = function");
const last=app.indexOf("\n};",app.indexOf("window.obtenerServiciosCalendario = function"))+3;
assert.ok(first>=0 && last>first);
vm.runInContext(app.slice(first,last),ctx);
const calendar=read(calendarPath).replace(/\}\)\(\);\s*$/,
  "window.calendarioPrueba={normalizarServicio,obtenerServiciosDia,moverDia,fecha:()=>fechaSeleccionada};\n})();");
vm.runInContext(calendar,ctx);

(async()=>{
  const capillas=await vm.runInContext("obtenerAgendaCapillasOperacionesSeguro()",ctx);
  const parque=await vm.runInContext("obtenerEventosParqueOperacionesSeguro()",ctx);
  assert.equal(capillas.error,"");
  assert.equal(parque.error,"");
  assert.deepEqual([...capillas.agenda.map(x=>x.idOrigen)].sort(),["c-cremacion","c-futuro","c-hoy","c-pasado"]);
  assert.equal(capillas.servicios.length,1);
  assert.equal(parque.agenda.length,5);
  assert.equal(parque.servicios.length,4);
  assert.ok(!parque.servicios.some(x=>x.idOrigen==="p-pasado"));
  ctx.state.datos={agendaCapillasOperaciones:capillas.servicios,
    agendaOperacionesCompleta:{capillas:capillas.agenda,parque:parque.agenda},
    servicios:[{fuente:"BI_Servicios",tipoOrigen:"Parque",id:"bi-falso"}]};
  const {window:w}=ctx;
  assert.ok(w.estadoAgendaOperativa().parque);
  assert.ok(!w.obtenerServiciosAgendaDia().some(x=>x.fuente==="BI_Servicios"));
  const rows=w.obtenerServiciosAgendaDia();
  assert.ok(rows.some(x=>x.idOrigen==="p-activo"));
  assert.ok(rows.some(x=>x.idOrigen==="p-programado"));
  const normalizar=w.calendarioPrueba.obtenerServiciosDia;
  const dia = d => normalizar(new MockDate(d+"T07:00:00"),
    new MockDate(d+"T22:00:00"),now);
  assert.equal(dia("2026-11-20").length,2);
  assert.equal(dia("2026-12-17").length,3);
  assert.deepEqual([...dia("2026-12-17").filter(x=>x.filaKey==="parque").map(x=>x.estado)],
    ["Activo ahora","Programado"]);
  assert.equal(dia("2026-12-20").length,3);
  assert.ok(dia("2026-12-20").some(x=>x.filaKey==="cremacion-directa"));
  assert.ok(!dia("2026-12-17").some(x=>x.item.idOrigen==="p-pendiente"));
  w.calendarioPrueba.moverDia(-1);
  assert.equal(w.calendarioPrueba.fecha().getDate(),16);
  w.calendarioPrueba.moverDia(2);
  assert.equal(w.calendarioPrueba.fecha().getDate(),18);
  w.dashboardAccess.sourceError="Sin lectura validada";
  assert.equal(w.obtenerServiciosCalendario().length,0);
  assert.equal(w.estadoAgendaOperativa().parque,false);
  w.dashboardAccess.sourceError=null;
  w.dashboardAccess.permissions.servicios=false;
  assert.equal(w.obtenerServiciosAgendaDia().length,0);
  assert.equal(w.obtenerServiciosCalendario().length,0);
  console.log("PASS agenda: fuentes directas, pasado, presente, futuro, fechas pendientes, navegación y acceso.");
})().catch(e=>{console.error(e);process.exitCode=1});
