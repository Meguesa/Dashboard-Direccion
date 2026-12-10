"use strict";
const assert=require("node:assert/strict"),fs=require("node:fs"),vm=require("node:vm"),path=require("node:path");
const root=path.resolve(__dirname,".."),dir=process.argv[2];
const reader=fs.readFileSync(path.join(root,"qa/ventas-excel-directo/ventas-qa-v5.js"),"utf8");
const m="2026-12",version="a".repeat(64);
let now=Date.UTC(2026,11,10,20,35);const months=Array.from({length:12},(_,i)=>"2026-"+String(i+1).padStart(2,"0"));
const sale=(month)=>({id:month+"-1",mes:month,asesor:"Asesor prueba",fuente:"Ventas "+month.slice(0,4),fuenteOrigen:"excel_original_ventas",tipoRegistro:"Mensual",montoVenta:2936654,metaMensual:750000,serviciosAf:0,serviciosCh:0,tsTsc:0,propiedades:0,nichos:0,totalUnidades:0});
const contrato=(month)=>({id:month+"-C",mes:month,fuente:"CONTRATOS",fuenteOrigen:"excel_original_contratos",tipoRegistro:"Transaccion",numeroContrato:"TEST-1AF",fechaContrato:month+"-10",hojaOrigen:"AGUA FRIA",montoVenta:null,total:null,importeContrato:59500,aportaTotalComercial:false});
const stat={cacheDisponible:true,auditoria:{validado:true,registros:1,ventasCentavos:293665400},contratosUnicosNoRepetidos:1,referencia2025MesCompleto:true,ventas2025Centavos:444900000,uiVentas2025Centavos:34683000,uiVentasCentavos:30663600};
const manifest={validado:true,fuente:"EXCEL_ORIGINAL_VENTAS",biVentas:false,soloLectura:true,version,verificadoUTC:new Date(now-1000).toISOString(),meses:Object.fromEntries(months.map(k=>[k,structuredClone(stat)]))};
function detail(month){return {validado:true,version,mes:month,fuente:"EXCEL_ORIGINAL_VENTAS",noSumarContratos:true,auditoria:structuredClone(stat.auditoria),ventas:[sale(month)],contratos:[contrato(month)],contratosUnicosNoRepetidos:1};}
let mode="valid",calls=0,annualMode="pending";
const jan="2027-01",annualVersion="c".repeat(64);
const annualStat={...stat,uiVentasCentavos:null,metaDireccionCentavos:null,metaUiDireccionCentavos:null};
function annualManifest(){
  return {validado:true,anio:2027,fuente:"EXCEL_ORIGINAL_VENTAS",biVentas:false,soloLectura:true,
    version:annualVersion,verificadoUTC:new Date(now-1000).toISOString(),meses:{[jan]:structuredClone(annualStat)}};
}
class FixedDate extends Date { static now(){return now;} constructor(...args){super(...(args.length?args:[now]));} }
const ctx={Date:FixedDate,console,fetch:async url=>{
  calls++;
  if(url.startsWith("ejercicios-anuales-qa.php")){
    if(annualMode==="http")return {ok:false,status:503};
    if(annualMode==="pending")return {ok:true,json:async()=>({validado:false,anio:2027,fuente:"EXCEL_ORIGINAL_VENTAS",meses:[]})};
    let d=url.includes("manifest")?annualManifest():{...detail(jan),version:annualVersion};
    if(annualMode==="wrongYear"&&url.includes("manifest"))d.anio=2026;
    if(annualMode==="mixed"&&!url.includes("manifest"))d.version="f".repeat(64);
    return {ok:true,json:async()=>d};
  }
  const d=url.includes("manifest")?structuredClone(manifest):detail(url.split("mes=")[1]);
  if(mode==="expired"&&url.includes("manifest"))d.verificadoUTC=new Date(now-1801000).toISOString();
  if(mode==="mixed"&&url.includes("mes=2026-12"))d.version="b".repeat(64);
  if(mode==="duplicate"&&url.includes("mes=2026-12"))d.ventas.push({...d.ventas[0],id:"duplicate"});
  return {ok:true,json:async()=>d};
}};
ctx.window=ctx;vm.createContext(ctx);vm.runInContext(reader,ctx);
const api=ctx.JJPVentasQaV5;
assert.equal(api.validateDetail(detail(m),manifest,m).length,2);
assert.throws(()=>api.validateDetail({...detail(m),ventas:[sale(m),{...sale(m),id:"x"}]},manifest,m),/duplicada/);
assert.throws(()=>api.validateDetail({...detail(m),contratos:[{...contrato(m),montoVenta:59500}]},manifest,m),/aditivo/);
assert.throws(()=>api.validateDetail({...detail(m),ventas:[{...sale(m),montoVenta:2936655}]},manifest,m),/columna G/);
assert.throws(()=>api.validateManifest({...manifest,verificadoUTC:new Date(now-1900000).toISOString()}),/vencido/);
async function run(){
  let rows=await api.load();
  assert.equal(rows.length,24);assert.equal(api.available([m]),true);assert.equal(api.available(["2025-12"]),false);
  assert.equal(api.priorMonth("2025-12").prevision,4449000);
  assert.equal(api.nominalTickets(m,()=>false).servicios.ticketPromedio,59500);
  assert.ok(Number.isNaN(api.nominalTickets(m,()=>false).propiedades.ticketPromedio));
  const dec=api.comparison(m);
  assert.equal(dec.actual.total,3243290);
  assert.equal(dec.previous.total,4795830);
  assert.equal(dec.comparable,false);
  assert.equal(dec.closed,false);
  const nov=api.comparison("2026-11");
  assert.equal(nov.comparable,true);
  assert.equal(nov.actual.total,3243290);
  assert.equal(api.comparison(["2026-10","2026-11"]).actual.total,6486580);
  assert.equal(api.comparison(["2026-10","2026-11"]).previous.total,9591660);
  assert.equal(api.comparison(["2026-11","2026-12"]).comparable,false);
  assert.equal(api.comparison(["2026-11","2026-11"]).actual,null);
  assert.equal(api.comparison("2025-12").previous,null);
  assert.equal(api.comparison("2025-12").actual.total,4795830);
  // Synthetic nominal December groups, including explicit complemento,
  // rent, both capillas and TS/TSC mapped as LOTES by historic rule.
  const originalRows=api.state.rows.slice();
  const originalCount=api.state.manifest.meses[m].contratosUnicosNoRepetidos;
  const fixtures=[
    {...contrato(m),id:"l1",hojaOrigen:"LOTES",numeroContrato:"TS-TEST-1",importeContrato:119000},
    {...contrato(m),id:"l2",hojaOrigen:"LOTES",numeroContrato:"TSC-TEST-2",importeContrato:119120},
    {...contrato(m),id:"l3",hojaOrigen:"LOTES",numeroContrato:"TEST-C",tipoServicio:"COMPLEMENTO",importeContrato:500},
    {...contrato(m),id:"c1",hojaOrigen:"CHURUBUSCO",importeContrato:40000},
    {...contrato(m),id:"a1",hojaOrigen:"AGUA FRIA",importeContrato:30000},
    {...contrato(m),id:"a2",hojaOrigen:"AGUA FRIA",numeroContrato:"RENTCAP-TEST",importeContrato:15500}
  ];
  api.state.rows=originalRows.filter(r=>r.mes!==m||r.fuenteOrigen!=="excel_original_contratos").concat(fixtures);
  api.state.manifest.meses[m].contratosUnicosNoRepetidos=fixtures.length;
  let tickets=api.nominalTickets(m,r=>r.tipoServicio==="COMPLEMENTO");
  assert.equal(tickets.propiedades.ticketPromedio,119060);
  assert.equal(tickets.servicios.ticketPromedio,28500);
  assert.equal(tickets.servicios.unidades,3);
  fixtures[4].importeContrato=null;
  assert.ok(Number.isNaN(api.nominalTickets(m,()=>false).servicios.ticketPromedio));
  fixtures[4].importeContrato=30000;
  api.state.rows.push(fixtures[4]);
  assert.ok(Number.isNaN(api.nominalTickets(m,()=>false).servicios.ticketPromedio));
  api.state.rows=originalRows;
  api.state.manifest.meses[m].contratosUnicosNoRepetidos=originalCount;

  const oldCalls=calls;await api.load();assert.equal(calls-oldCalls,2);
  mode="expired";rows=await api.load();assert.equal(rows.length,0);assert.equal(api.available(m),false);
  mode="mixed";rows=await api.load();assert.equal(rows.length,0);assert.equal(api.available(m),false);
  mode="duplicate";rows=await api.load();assert.equal(rows.length,22);assert.equal(api.available(m),false);assert.equal(api.available("2026-11"),true);
  mode="valid";rows=await api.load();assert.equal(rows.length,24);
  const base=path.join(root,"cpanel-preview-20261105/dashboard-egresos-preview");
  const prod=fs.readFileSync(path.join(base,"app.js"),"utf8"),app=fs.readFileSync(path.join(dir,"ventas-qa-v5-app.js"),"utf8");
  const graph=fs.readFileSync(path.join(dir,"ventas-qa-v5-graph.js"),"utf8");
  const index=fs.readFileSync(path.join(dir,"ventas-dashboard-qa-v5.php"),"utf8");
  const yoy=fs.readFileSync(path.join(dir,"ventas-qa-v5-yoy.js"),"utf8");
  function block(s,n){const a=s.indexOf("function "+n+"("),b=s.indexOf("\n}",a);assert.ok(a>=0&&b>a,n);return s.slice(a,b+2);}
  for(const name of ["sumarVentasUiPeriodo","calcularVentasUiPorResponsable","renderTablaServiciosRecientesCapillas","obtenerMontoServicioUiCapillas"])
    assert.equal(block(app,name),block(prod,name),name+" intacta");
  assert.ok(!graph.includes("obtenerVentasSharePoint("));assert.ok(!graph.includes("CONFIG.sharepoint.lists.ventas.listId"));
  assert.ok(app.includes('dashboardVentasDirectasQaV5CacheDB'));
  assert.ok(app.includes("ventas: [], // Ventas QA solo en memoria"));
  assert.ok(index.includes("servicios-capillas-directos-20261210-ui-v4.js"));
  assert.ok(index.includes("styles-modalidad-ventas-capillas-20261210-v1.css"));
  assert.ok(index.includes("portal_user_can_tool('dashboard')"));
  assert.ok(yoy.includes('texto("yoyVentasVariacion","No comparable")'));
  assert.ok(yoy.includes('window.JJPVentasQaV5.comparison(keys)'));
  assert.ok(index.includes('Ticket nominal LOTES'));
  assert.ok(index.includes('Ticket nominal servicios CH + AF'));
  assert.ok(app.includes('window.JJPVentasQaV5.nominalTickets(normalizarPeriodoDashboard(mes), esContratoComplementoVenta)'));
  const sandbox={window:{JJPVentasQaV5:api},normalizarPeriodoDashboard:p=>Array.isArray(p)?p:[p],
    normalizarClaveComparacion:x=>String(x).normalize("NFD").replace(/[\u0300-\u036f]/g,"").trim().toUpperCase(),
    obtenerMontoVenta:x=>x.montoVenta||0};
  vm.createContext(sandbox);vm.runInContext(block(app,"claveContratoModalidadDashboard"),sandbox);
  vm.runInContext(block(app,"obtenerUnidadesVenta"),sandbox);
  assert.equal(sandbox.claveContratoModalidadDashboard("TEST-1-AF"),"TEST-1AF");
  assert.notEqual(sandbox.claveContratoModalidadDashboard("TEST-1-AF"),sandbox.claveContratoModalidadDashboard("TEST-01-AF"));
  assert.equal(sandbox.obtenerUnidadesVenta(sale(m)),0);

  // Noviembre: categorías aditivas 58 + 41 + 55 = 154; 15 nichos dentro del subtotal.
  sandbox.redondear2=n=>Math.round(n*100)/100;
  vm.runInContext(block(app,"calcularTiposServicioDesdeVentas"),sandbox);
  vm.runInContext(block(app,"calcularVentasPorTipoServicio"),sandbox);
  vm.runInContext(block(app,"calcularVentasPorTipoServicioPorAsesor"),sandbox);
  sandbox.normalizarTexto=x=>String(x||"");
  const aggregate={asesor:"Prueba",serviciosAf:58,serviciosCh:41,tsTsc:55,
    propiedades:0,nichos:15,totalUnidades:154,montoVenta:9613853};
  const missing={asesor:"Otro",serviciosAf:0,serviciosCh:0,tsTsc:0,propiedades:0,
    nichos:0,totalUnidades:0,montoVenta:172078};
  const unitRows=[aggregate,missing];
  sandbox.obtenerVentasPorAsesorBase=()=>unitRows;
  const result=sandbox.calcularTiposServicioDesdeVentas(unitRows);
  assert.equal(result.unidadesTotales,154);
  assert.equal(result.filas.filter(x=>!x.detalle).reduce((a,x)=>a+x.unidades,0),154);
  assert.equal(result.filas.find(x=>x.campo==="nichos").unidades,15);
  assert.equal(result.filas.find(x=>x.campo==="nichos").totalVenta,null);
  assert.equal(result.filasSinUnidades,1);
  assert.equal(result.montoSinDesglose,172078);
  assert.equal(result.filasInconsistentes,0);
  assert.ok(Math.abs(result.filas.filter(x=>!x.detalle).reduce((a,x)=>a+x.totalVenta,0)-9613853)<0.02);
  assert.equal(sandbox.calcularVentasPorTipoServicio(m).length,4);
  assert.equal(sandbox.calcularVentasPorTipoServicioPorAsesor(m,"Prueba").length,4);
  assert.equal(sandbox.calcularVentasPorTipoServicioPorAsesor(m,"Otro").length,0);
  const invalid=sandbox.calcularTiposServicioDesdeVentas([{...aggregate,totalUnidades:150}]);
  assert.equal(invalid.filasInconsistentes,1);
  assert.equal(invalid.montoSinDesglose,9613853);
  const invalidSubset=sandbox.calcularTiposServicioDesdeVentas([{...aggregate,nichos:56}]);
  assert.equal(invalidSubset.filasInconsistentes,1);
  let html="";
  sandbox.document={getElementById:()=>({set innerHTML(value){html=value;}})};
  sandbox.formatoNumero=n=>String(n);
  sandbox.formatoMoneda=n=>"$"+n.toFixed(2);
  sandbox.formatoPorcentaje=n=>(n*100).toFixed(1)+"%";
  sandbox.escaparHtml=s=>String(s);
  vm.runInContext(block(app,"renderTablaVentasTipoServicio"),sandbox);
  sandbox.renderTablaVentasTipoServicio(m);
  assert.ok(html.includes("Total unidades (col. W)"));
  assert.ok(html.includes("100.0%"));
  assert.ok(html.includes("172078.00"));
  assert.ok(html.includes("no sumar"));
  sandbox.obtenerVentasPorAsesorBase=()=>[{...aggregate,totalUnidades:150}];
  sandbox.renderTablaVentasTipoServicio(m);
  assert.ok(html.includes("Porcentajes y estimaciones no disponibles"));
  assert.ok(index.includes("<th>Monto estimado</th>"));
  // Before rollover: unavailable 2027 does not hide validated 2026.
  assert.equal(api.available(jan),false);
  assert.ok(Number.isNaN(api.directorGoal(jan,"metaDireccionCentavos")));
  annualMode="http";rows=await api.load();assert.equal(rows.length,24);assert.equal(api.available(m),true);
  annualMode="wrongYear";rows=await api.load();assert.equal(rows.length,24);assert.equal(api.available(jan),false);
  annualMode="mixed";rows=await api.load();assert.equal(rows.length,24);assert.equal(api.available(m),true);
  // After rollover: use explicit years and independent manifest versions.
  now=Date.UTC(2027,0,10,20,35);
  manifest.verificadoUTC=new Date(now-1000).toISOString();
  annualMode="valid";rows=await api.load();
  assert.equal(rows.length,26);
  assert.equal(api.available([m,jan]),true);
  assert.equal(rows.filter(r=>r.mes===jan&&r.fuente==="Ventas 2027").length,1);
  assert.equal(api.comparison(jan).previous.total,3243290);
  assert.equal(api.comparison(jan).actual,null); // No UI comercial validado.
  assert.equal(api.comparison(jan).comparable,false);
  assert.equal(api.nominalTickets(jan,()=>false).servicios.ticketPromedio,59500);
  assert.ok(Number.isNaN(api.directorGoal(jan,"metaDireccionCentavos")));
  const goals=["sumarMetaPrevisionMensual","sumarMetaUiMensual"];
  sandbox.obtenerMetasVentasMes=()=>[];
  sandbox.agruparVentasPorAsesor=()=>[{metaMensual:12345}];
  for(const name of goals){
    vm.runInContext(block(app,name),sandbox);
    assert.ok(Number.isNaN(sandbox[name](jan)));
  }
  assert.equal(sandbox.sumarMetaPrevisionMensual(m),12345);
  assert.equal(sandbox.sumarMetaUiMensual(m),0);
  annualMode="http";rows=await api.load();assert.equal(rows.length,24);
  assert.equal(api.available(jan),false);assert.equal(api.available(m),true);
  console.log("PASS: Excel directo, versiones, duplicados, caducidad, unidades no inferidas y funciones productivas UI/metas/Capillas intactas.");
}
run().catch(e=>{console.error(e);process.exitCode=1;});
