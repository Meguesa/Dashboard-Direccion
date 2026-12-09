"use strict";
const assert=require("node:assert/strict");
const fs=require("node:fs");
const path=require("node:path");
const vm=require("node:vm");
const root=path.join(__dirname,"..","cpanel-preview-20261105","dashboard-egresos-preview");
const c={window:{},console,Intl,Date,document:{}};
vm.createContext(c);
vm.runInContext(fs.readFileSync(path.join(root,"servicios-capillas-directos.js"),"utf8"),c);
const api=c.window.JJPCapillasDirecto;
const ahora=new Date("2026-12-09T15:00:00Z");
const op=(id,price,total,extra={})=>api.transformar({id:String(id),fields:{
  Referencia:"FICT-"+id,field_1:String(id),field_9:"Uso Inmediato",field_11:"ASESOR FICTICIO",
  field_12:price,field_27:total,field_32:"INHUMACION",field_36:"2026-12-05T16:00:00Z",
  field_39:"APODACA",Created:"2026-12-05T15:00:00Z",...extra}},ahora);
const directos=[op(1,12500.25,14000),op(2,7500.75,8000),op(3,0,0),
  op(4,50000,50000,{field_9:"Previsión"}),
  op(5,10000,10000,{ModoPrueba:true})].filter(Boolean);
assert.equal(directos[0].precioVenta,12500.25);
assert.equal(directos[0].precioTotalServicio,14000);
assert.equal(op(8,null,120).precioVenta,null);
assert.equal(api.importe(""),null);
assert.equal(api.importe(undefined),null);
assert.equal(api.importe("0"),0);
assert.equal(api.importe("12x"),null);
const bi=[
  {id:"11",mes:"2026-12",origen:"Capillas",previsionUsoInmediato:"Uso Inmediato",precioVenta:90000},
  {id:"12",mes:"2026-12",origen:"Parque",previsionUsoInmediato:"Uso Inmediato",precioTotalServicio:5000.5},
  {id:"13",mes:"2026-11",origen:"Capillas",previsionUsoInmediato:"Uso Inmediato",precioVenta:2000},
  {id:"14",mes:"2026-11",origen:"Parque",previsionUsoInmediato:"Uso Inmediato",precioTotalServicio:3000}
];
const input={bi,directos,meses:["2026-12","2026-11"],biOk:true,directosOk:true,ahora};
const first=api.actualizarVentasUi({},input);
let dec=api.leerVentasUi(first,["2026-12"]);
assert.equal(dec.total,25001.5,"Capillas usa precio base, no total con extras; Parque usa total");
assert.equal(dec.filas.length,4,"No duplicar BI con origen directo; excluir previsión y pruebas");
assert.equal(api.leerVentasUi(first,["2026-11"]).total,5000,"Histórico intacto");
assert.equal(api.leerVentasUi(first,["2026-11","2026-12"]).total,30001.5);
assert.equal(dec.completo,true);
assert.equal(dec.anterior,false);
const fallo=api.actualizarVentasUi(first,{...input,bi:[],directos:[],biOk:false,directosOk:false});
dec=api.leerVentasUi(fallo,["2026-12"]);
assert.equal(dec.total,25001.5,"Error no vacía cache");
assert.equal(dec.anterior,true);
const parcial=api.actualizarVentasUi({}, {...input,bi:[],biOk:false});
assert.equal(api.leerVentasUi(parcial,["2026-12"]).completo,false);
assert.equal(Number.isNaN(api.leerVentasUi(parcial,["2026-12"]).total),true);
assert.equal(api.leerVentasUi(parcial,["2026-12"]).filas.length,3,"Capillas conocida aunque Parque no disponible");
assert.equal(api.leerVentasUi(parcial,["2026-12"]).subtotal,20001,"Mostrar subtotal real aun si Parque no trae importe");
const parqueSinImporte=api.actualizarVentasUi({}, {...input,bi:bi.map(r=>r.id==="12"?{...r,precioTotalServicio:null}:r)});
assert.equal(api.leerVentasUi(parqueSinImporte,["2026-12"]).subtotal,20001);
assert.equal(api.leerVentasUi(parqueSinImporte,["2026-12"]).completo,false);
assert.equal(Number.isNaN(api.leerVentasUi({},["2026-12"]).subtotal),true,"Sin fuentes no se muestra un cero ficticio");
const incompleto=api.actualizarVentasUi(first,{...input,directos:[op(6,null,9999)]});
assert.equal(api.leerVentasUi(incompleto,["2026-12"]).total,25001.5,"Importe ausente no reemplaza el último dato válido");
assert.equal(api.leerVentasUi(incompleto,["2026-12"]).anterior,true);
const zero=api.actualizarVentasUi(first,{...input,bi:[],directos:[]});
assert.equal(api.leerVentasUi(zero,["2026-12"]).total,0,"Cero únicamente con fuentes leídas y sin ventas");
const cache=api.restaurarVentasUi(JSON.parse(JSON.stringify(first)));
assert.equal(api.leerVentasUi(cache,["2026-12"]).total,25001.5);
assert.equal(api.leerVentasUi(cache,["2026-12"]).anterior,true,"No fingir actualización fresca al abrir cache");
const cambio=api.actualizarVentasUi(first,{...input,meses:["2026-12"],directos:[op(1,10000,12000)]});
assert.equal(api.leerVentasUi(cambio,["2026-12"]).total,15000.5);
assert.equal(api.leerVentasUi(cambio,["2026-11"]).total,5000);
const app=fs.readFileSync(path.join(root,"app.js"),"utf8");
const graph=fs.readFileSync(path.join(root,"graph.js"),"utf8");
assert.ok(app.includes("ventasUiSnapshot: state.datos.ventasUiSnapshot || {}"));
assert.ok(app.includes("restaurarVentasUi(cache.datos.ventasUiSnapshot)"));
assert.ok(app.includes("mostrarEstadoVentasUi(state.datos.ventasUiSnapshot,mes)"));
assert.ok(app.includes('setText("pageVentasUiTotal", formatoMoneda(ventasUiVisible));'));
assert.ok(graph.includes("serviciosBiLecturaOk: Array.isArray(serviciosLeidos)"));
assert.ok(graph.includes("return null; // A failed read is not a verified empty list."));
console.log("PASS: UI por fuente y periodo, precio base, cero explícito, faltantes, recuperación de cache, histórico, sin duplicar servicios.");
