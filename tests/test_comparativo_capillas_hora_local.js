// Regression tests for YoY Capillas. No network, no production writes.
"use strict";
const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const vm = require("node:vm");
const cp = require("node:child_process");
const root = path.join(__dirname, "..");
const scripts = [
  "dashboard-yoy-comparison.js",
  "cpanel-preview-20261105/dashboard-egresos-preview/dashboard-yoy-comparison.js",
  "cpanel-preview-20261105/dashboard-excel-preview/dashboard-yoy-comparison.js"
];
const fixture = (fechaServicio, previsionUsoInmediato, extra={}) => ({
  fechaServicio, previsionUsoInmediato, tipoOrigen:"Capillas",
  fuente:"Eventos Capillas", ...extra
});
const historical = (fechaServicio, previsionUsoInmediato, extra={}) =>
  fixture(fechaServicio, previsionUsoInmediato, {fuente:"Capillas HIstorico", ...extra});
const registros=[
  fixture("2026-12-01T16:00:00Z","USO INMEDIATO",{estadoDirectoMensual:"concluido"}),
  fixture("2026-12-03T00:00:00Z","USO INMEDIATO",{estadoDirectoMensual:"iniciado"}),
  fixture("2026-12-03T15:00:00Z","USO INMEDIATO",{estadoDirectoMensual:"iniciado"}),
  fixture("2026-12-03T18:00:00Z","USO INMEDIATO",{estadoDirectoMensual:"programado"}),
  fixture("2026-12-03T19:00:00Z","PREVISIÓN",{estadoDirectoMensual:"programado"}),
  fixture("2026-12-04T06:00:00Z","USO INMEDIATO",{estadoDirectoMensual:"programado"}),
  fixture("2026-12-01T04:00:00Z","PREVISIÓN"), // 30 November locally, excluded
  fixture("2026-12-03T15:00:00Z","USO INMEDIATO",{tipoOrigen:"Parque"}),
  historical("2025-12-02T20:00:00Z","USO INMEDIATO"),
  historical("2025-12-03T22:00:00Z","PREVISION"),
  historical("2025-12-03T22:00:00Z","PREVISION"),
  historical("2025-12-04T06:00:00Z","USO INMEDIATO")
];
const now = new Date("2026-12-03T17:32:00Z");
for (const name of scripts) {
  const original=fs.readFileSync(path.join(root,name),"utf8");
  assert.equal((original.match(/crearFilaServicios\("Previsión"/g)||[]).length,1);
  assert.equal((original.match(/crearFilaServicios\("Uso Inmediato"/g)||[]).length,1);
  assert.equal((original.match(/\$\{crearFilaServicios\(/g)||[]).length,2,"keep exactly two rows");
  const testSource=original.replace(/\}\)\(\);\s*$/, "window.__testYoY = { fechaCalendarioCapillas, obtenerPeriodoComparacionCapillas, calcularServiciosCapillas, descripcionPeriodoCapillas };})();");
  const context={
    Date, Intl, console,
    window:{JJPCapillasDirecto:{},state:{datos:{servicios:registros,serviciosCapillasDirectosVerificados:true}}},
    document:{addEventListener(){}}
  };
  vm.createContext(context);
  vm.runInContext(testSource,context);
  const api=context.window.__testYoY;
  assert.ok(api,name);
  const day=v=>JSON.parse(JSON.stringify(api.fechaCalendarioCapillas(v)));
  assert.deepEqual(day("2026-12-03T00:00:00Z"),{anio:2026,mes:12,dia:2});
  assert.deepEqual(day("2026-12-01T04:00:00Z"),{anio:2026,mes:11,dia:30});
  assert.deepEqual(day("2026-12-01"),{anio:2026,mes:12,dia:1});
  assert.deepEqual(day("03/12/2026 00:00"),{anio:2026,mes:12,dia:3});
  assert.deepEqual(day("2026-12-03T00:00:00-06:00"),{anio:2026,mes:12,dia:3});
  assert.equal(api.fechaCalendarioCapillas("2026-02-30"),null);
  const p=api.obtenerPeriodoComparacionCapillas({
    anio:2026, anterior:2025, mes:12,nombreMes:"Diciembre",esMesActual:true,diaFinActual:2,diaFinAnterior:2
  },now);
  assert.equal(p.diaFinActual,3);
  assert.equal(p.diaFinAnterior,3);
  assert.match(api.descripcionPeriodoCapillas(p),/incluye el día actual/);
  const result=(year,day)=>JSON.parse(JSON.stringify(api.calcularServiciosCapillas(year,12,day)));
  assert.deepEqual(result(2026,2),{totalCapillas:2,prevision:0,ui:2,tieneDatos:true});
  assert.deepEqual(result(2026,3),{totalCapillas:5,prevision:1,ui:4,tieneDatos:true});
  assert.deepEqual(result(2025,3),{totalCapillas:3,prevision:2,ui:1,tieneDatos:true});
  assert.deepEqual(result(2025,2),{totalCapillas:1,prevision:0,ui:1,tieneDatos:true});
  const pFirst=api.obtenerPeriodoComparacionCapillas({anio:2026,anterior:2025,mes:12,nombreMes:"Diciembre"},new Date("2026-12-01T08:00:00Z"));
  assert.equal(pFirst.diaFinActual,1);
  const pFeb=api.obtenerPeriodoComparacionCapillas({anio:2028,anterior:2027,mes:2,nombreMes:"Febrero"},new Date("2028-02-29T12:00:00Z"));
  assert.equal(pFeb.diaFinActual,29);
  assert.equal(pFeb.diaFinAnterior,28);
  const pPast=api.obtenerPeriodoComparacionCapillas({anio:2026,anterior:2025,mes:11,nombreMes:"Noviembre"},now);
  assert.equal(pPast.diaFinActual,30);
  assert.equal(pPast.diaFinAnterior,30);
  context.window.state.datos.serviciosCapillasDirectosVerificados=false;
  assert.equal(result(2026,3).tieneDatos,false);
  context.window.state.datos.serviciosCapillasDirectosVerificados=true;
  // Verify finance code and existing layout are byte-for-byte unchanged vs audited main.
  if(process.env.CAPILLAS_YOY_BASE) {
    const base=cp.execFileSync("git",["show",process.env.CAPILLAS_YOY_BASE+":"+name],{cwd:root,encoding:"utf8"});
    const block=(s,a,b)=>s.slice(s.indexOf(a),s.indexOf(b,s.indexOf(a)));
    for(const [a,b] of [
      ["  function obtenerPeriodoComparacion() {","  function pintarIngresos(periodo) {"],
      ["  function pintarIngresos(periodo) {","  function pintarVentas(periodo) {"],
      ["  function calcularIngresos(","  function calcularVentas("],
      ["  function insertarBloqueServicios() {","  function conectarActualizacion() {"],
      ["  function enMesHasta(","  function nombreMesCapitalizado("]
    ]) assert.equal(block(original,a,b),block(base,a,b),"unchanged: "+a);
    const oldSalesEnd="  function calcularServiciosCapillas(";
    const newSalesEnd="  // Una fecha con zona (Graph ISO/UTC)";
    assert.equal(block(original,"  function calcularVentas(",newSalesEnd),block(base,"  function calcularVentas(",oldSalesEnd));
    const oldPaintEnd="  function pintarServiciosCapillas(";
    const newPaintEnd="  // Comparativo exclusivo de Capillas:";
    assert.equal(block(original,"  function pintarVentas(periodo) {",newPaintEnd),block(base,"  function pintarVentas(periodo) {",oldPaintEnd));
  }
  console.log("PASS "+name+": corte local 1-3; 2026 UI 4, Prev 1; 2025 UI 1, Prev 2; solo dos filas.");
}
