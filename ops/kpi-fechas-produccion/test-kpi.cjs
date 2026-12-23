const assert=require("node:assert/strict"),vm=require("node:vm"),fs=require("node:fs");
const src=fs.readFileSync(__dirname+"/kpi-fechas.js","utf8");
const keys=["2026-11","2026-12"], t1="2026-12-23T18:45:00Z",t2="2026-12-23T19:00:00Z";
const dt=new Intl.DateTimeFormat("es-MX",{dateStyle:"short",timeStyle:"short",timeZone:"America/Monterrey"});
const expected=t=>"Excel · "+dt.format(Date.parse(t));
const card=()=>({title:"",removeAttribute(name){assert.equal(name,"title");this.title="";}});
const cards=Object.fromEntries(["kpiIngresos","kpiEgresos","kpiVentas","kpiMarketingVentas"].map(x=>[x,card()]));
cards.kpiMarketingVentas.title="Marketing intacto";
const month=t=>({cacheDisponible:true,auditoria:{validado:true},estado:"validado",verificadoUTC:t});
const ctx={Intl,Date:class extends Date{static now(){return Date.parse("2026-12-23T19:12:00Z");}},Map,Set,
  document:{readyState:"complete",hidden:false,addEventListener(){},getElementById:id=>cards[id]?{closest:()=>cards[id]}:null},
  setInterval:fn=>{ctx.tick=fn;},setTimeout:fn=>fn(),
  fetch(){throw new Error("No debe realizar consultas");},
  dashboardAccess:{role:"director",permissions:{ingresos:true,egresos:true,ventas:true}},
  JJP_DASHBOARD_SERVER_PROFILE:{role:"director"},obtenerMesesRangoSeleccionado:()=>keys,
  ingresosExcelEstado:{fuente:"EXCEL_ORIGINAL",biIngresos:false,meses:{[keys[0]]:month(t1),[keys[1]]:month(t2)}},
  egresosExcelEstado:{fuente:"EXCEL_ORIGINAL_EGRESOS",biEgresos:false,meses:{[keys[0]]:month(t2),[keys[1]]:month(t2)}},
  ingresosExcelMemoria:new Map([[keys[0],{verificadoUTC:t1}]]),
  JJPVentasQaV5:{state:{stamp:Date.parse(t2),months:new Set(keys),manifest:{meses:{[keys[0]]:month(t1),[keys[1]]:month(t2)}}},available:()=>true}};
ctx.window=ctx;vm.runInNewContext(src,ctx);
assert.equal(cards.kpiIngresos.title,expected(t1));assert.equal(cards.kpiEgresos.title,expected(t2));
assert.equal(cards.kpiVentas.title,expected(t2)+" · Previsión; UI: Operaciones");
assert.equal(cards.kpiMarketingVentas.title,"Marketing intacto");
ctx.ingresosExcelEstado.meses[keys[0]].error="Detalle no disponible";ctx.tick();
assert.equal(cards.kpiIngresos.title,expected(t1)+" · actualización pendiente");
ctx.egresosExcelEstado.meses[keys[0]].cacheDisponible=false;ctx.tick();
assert.equal(cards.kpiEgresos.title,"Excel · sin corte validado");
ctx.dashboardAccess.permissions.ventas=false;ctx.tick();assert.equal(cards.kpiVentas.title,"");
ctx.dashboardAccess.role="otro";ctx.tick();assert.equal(cards.kpiIngresos.title,"");
ctx.dashboardAccess.role="director";ctx.dashboardAccess.permissions.ventas=true;
ctx.obtenerMesesRangoSeleccionado=()=>["2027-01"];ctx.tick();assert.equal(cards.kpiVentas.title,"Excel · sin corte validado");
ctx.JJPVentasQaV5.state.months.add("2027-01");ctx.JJPVentasQaV5.state.manifest.meses["2027-01"]={auditoria:{validado:true}};
ctx.tick();assert.equal(cards.kpiVentas.title,"Excel · fecha de verificación no disponible");
console.log("Fechas: periodo, fuente, permisos, datos pendientes, sin consultas y Marketing intacto: OK");
