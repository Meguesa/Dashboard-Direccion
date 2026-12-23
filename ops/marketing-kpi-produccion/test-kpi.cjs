const assert=require("node:assert/strict");
const fs=require("node:fs");
const vm=require("node:vm");
const src=fs.readFileSync(__dirname+"/marketing-kpi.js","utf8");
async function test(role,allowed){
  const classes=new Set(["card","kpi-card","dashboard-role-hidden"]);
  const attrs=new Map([["data-page","marketing"],["role","button"],["tabindex","0"]]);
  const handlers={};let callback,requests=[],months=["2026-12"];
  const card={classList:{add:x=>classes.add(x),remove:x=>classes.delete(x)},removeAttribute:x=>attrs.delete(x),
    append(){throw new Error("El KPI no debe agregar texto visible");},addEventListener:(name,fn)=>handlers[name]=fn};
  const value={id:"kpiMarketingVentas",textContent:"$0",closest:()=>card};
  const document={readyState:"complete",hidden:false,getElementById:id=>value.id===id?value:null,
    createElement:()=>({style:{},setAttribute(){}}),addEventListener(){}};
  const window={dashboardAccess:{role,permissions:{marketing:allowed}},JJP_DASHBOARD_SERVER_PROFILE:{role},
    obtenerMesesRangoSeleccionado:()=>months};
  const context={window,document,Intl,Date,Number,URLSearchParams,AbortSignal,
    setInterval:fn=>{callback=fn;},setTimeout,
    fetch:async(url)=>{requests.push(url);return {ok:true,json:async()=>({ok:true,ventaTotalDigital:123.45,verificadoUTC:"2026-12-23T18:00:00Z",antigua:false})}}};
  vm.runInNewContext(src,context);
  await new Promise(setImmediate);
  assert.equal(requests.length,1);
  assert.match(requests[0],/marketing-kpi-produccion-v1\.php\?inicio=2026-12&fin=2026-12/);
  assert.equal(value.id,"kpiMarketingVentasGeneral");
  assert.match(value.textContent,/123\.45/);
  assert(!classes.has("dashboard-role-hidden"));
  assert.equal(attrs.has("data-page"),allowed);
  assert.equal(attrs.has("tabindex"),allowed);
  assert.match(card.title,/Excel/);
  let prevented=false;
  handlers.click({preventDefault(){prevented=true},stopImmediatePropagation(){}});
  assert.equal(prevented,!allowed);
  callback();await new Promise(setImmediate);assert.equal(requests.length,1);
  months=["2026-11","2026-12"];callback();await new Promise(setImmediate);
  assert.equal(requests.length,2);assert.match(requests[1],/inicio=2026-11/);
  window.dashboardAccess.role=null;callback();assert(classes.has("dashboard-role-hidden"));
  assert.equal(requests.length,2);
}
(async()=>{for(const [role,allowed] of [["Direccion",true],["Comercial",true],["Marketing",true],["FinanzasCobranza",false],["Operaciones",false]])await test(role,allowed);console.log("KPI JS: five roles, range, no-detail request, throttle, logout OK")})().catch(e=>{console.error(e);process.exitCode=1});
