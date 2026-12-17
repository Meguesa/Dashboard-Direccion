'use strict';
const vm=require('node:vm'),fs=require('node:fs'),assert=require('node:assert/strict');
const graph=fs.readFileSync(process.argv[2],'utf8'),roleJS=fs.readFileSync(process.argv[3],'utf8');
const expected={
 Direccion:['ingresos','egresos','ventas','marketing','marketingMedios','marketingRedes','servicios','metasCobranza','metasVentas','alertas','parquePropiedades'],
 FinanzasCobranza:['ingresos','egresos','metasCobranza'],
 Comercial:['ventas','servicios','marketing','marketingMedios','marketingRedes','metasVentas'],
 Marketing:['ventas','marketing','marketingMedios','marketingRedes','metasVentas'],
 Operaciones:['ventas','servicios']
};
const readers={ingresos:'obtenerIngresosExcel',egresos:'obtenerEgresosExcel',ventas:'obtenerVentasSharePoint',marketing:'obtenerMarketingSharePoint',marketingMedios:'obtenerMarketingMediosSharePoint',marketingRedes:'obtenerMarketingRedesSharePoint',servicios:'obtenerServiciosSharePoint',metasCobranza:'obtenerMetasCobranzaExcel',metasVentas:'obtenerMetasVentasSharePoint',alertas:'obtenerAlertasSharePoint',parquePropiedades:'obtenerParquePropiedadesSharePoint'};
const calls=[],storage=new Map(),requests=[];
const panel={className:'',innerHTML:'',textContent:'',setAttribute(){}};
const doc={body:{classList:{toggle(){}}},getElementById:id=>id==='dashboardRoleAccessPanel'?panel:null,querySelectorAll:()=>[],querySelector:()=>null,addEventListener(){}};
const ctx=vm.createContext({URL,URLSearchParams,console:{log(){},info(){},error(){},warn(){}},document:doc,localStorage:{getItem:k=>storage.get(k)||null,setItem:(k,v)=>storage.set(k,v),removeItem:k=>storage.delete(k)},setText(){},setAuthStatus(){},state:{datos:{}},renderDashboard(){},mostrarPagina(){},fetch:async(url,opts)=>{requests.push(String(url));return {ok:true,json:async()=>({value:[]})};}});ctx.window=ctx;
vm.runInContext(graph,ctx);
ctx.JJPVentasQaV5={load:async()=>{calls.push('ventas');return [{source:'ventas'}];}};
for(const [k,v] of Object.entries(readers))ctx[v]=async()=>{calls.push(k);return [{source:k}];};
ctx.obtenerMesesRecargaReciente=()=>['2026-12','2026-11'];
ctx.obtenerAgendaCapillasOperacionesSeguro=async()=>{calls.push('capillas');return {servicios:[{}],serviciosMensuales:[{}],error:''};};
ctx.obtenerEventosParqueOperacionesSeguro=async()=>{calls.push('parque');return {servicios:[{}],error:''};};
vm.runInContext(roleJS,ctx);
function signIn(role,id=role,tokenRole='Direccion',tokenOid=id) {
 ctx.JJP_DASHBOARD_SERVER_PROFILE={role,oid:id};
 return ctx.configurarAccesoDashboardDesdeCuenta({homeAccountId:id,localAccountId:tokenOid,idTokenClaims:{roles:[tokenRole],oid:tokenOid}});
}
(async()=>{
for(const [role,fields] of Object.entries(expected)){
 calls.length=0;assert.ok(signIn(role));assert.equal(ctx.dashboardAccess.role,role);
 assert.deepEqual(Object.keys(ctx.dashboardAccess.permissions).filter(k=>k!=='label'&&ctx.dashboardAccess.permissions[k]).sort(),fields.slice().sort());
 const d=await ctx.cargarDatosSharePoint({modoCarga:'incremental'});assert.ok(d,role);assert.equal(d.modoCarga,'completa');
 assert.deepEqual(calls.slice().sort(),fields.concat(fields.includes('servicios')?['capillas','parque']:[]).sort(),role);
 for(const k of Object.keys(readers))assert.equal(d[k].length,fields.includes(k)?1:0,role+' '+k);
 assert.equal(d.serviciosParqueMensuales.length,fields.includes('servicios')?1:0);
 assert.equal((await ctx.cargarDatosSharePoint({modoCarga:'incremental'})).modoCarga,'incremental');
 console.log('OK',role);
}
assert.equal(signIn('Direccion','one','Direccion','other'),false);
assert.equal(signIn('DefaultAccess','systems'),false);
assert.equal(await ctx.cargarDatosSharePoint(),null);
assert.ok(signIn('Operaciones','other-user'));
ctx.obtenerEventosParqueOperacionesSeguro=async()=>({servicios:[],error:'403'});
assert.equal(await ctx.cargarDatosSharePoint(),null);
const site="meguesajdjp.sharepoint.com,b4461294-66e3-4352-9b75-d3fc01444f93,5263e770-720b-46e6-bf61-1f15d57dae99";
const list="a46107c3-96b4-49c4-bba5-d8b26a845c65";
await ctx.graphGet('/sites/'+site+'/lists/'+list+'/items?$expand=fields&$top=100');
assert.match(requests.at(-1),/dashboard-perfiles-datos-\d+-\d+\.php\?lista=a46107c3/);
const before=requests.length;
await assert.rejects(ctx.graphGet('https://example.invalid/sites/'+site+'/lists/'+list+'/items'));
await assert.rejects(ctx.graphGet('/sites/'+site+'/lists/00000000-0000-0000-0000-000000000000/items'));
await assert.rejects(ctx.graphGet('/sites/'+site+'/lists/'+list+'/items?$filter=fields/Title eq x'));
assert.equal(requests.length,before);
ctx.fetch=async()=>{throw new Error("Network down");};
await assert.rejects(ctx.graphGet('/sites/'+site+'/lists/'+list+'/items'));
assert.ok(ctx.dashboardAccess.graphError);
console.log('OK: roles del servidor, cuenta distinta, sin perfil, fallo y lista/filtro no autorizados');
})().catch(e=>{console.error(e);process.exitCode=1;});

// The production auth bootstrap uses the verified server identity even
// without MSAL or delegated SharePoint consent.
if(process.argv[4]){
 const auth=fs.readFileSync(process.argv[4],'utf8');
 const initializations=[];
 const a=vm.createContext({CONFIG:{microsoft:{clientId:'fixture',tenantId:'fixture',redirectUri:'https://example.invalid'}},window:null,document:{addEventListener(){},getElementById(){return null;}},console});
 a.window=a;a.PORTAL_USER_EMAIL='test@example.invalid';a.JJP_DASHBOARD_SERVER_PROFILE={oid:'fixture-oid',role:'FinanzasCobranza'};
 a.configurarAccesoDashboardDesdeCuenta=(account,claims)=>{assert.equal(account.localAccountId,'fixture-oid');assert.equal(claims.oid,'fixture-oid');initializations.push('role');return true;};
 a.actualizarDatosDashboard=async(opts)=>{assert.equal(opts.modoCarga,'completa');initializations.push('refresh');};
 vm.runInContext(auth,a);
 (async()=>{await a.inicializarAuth();assert.deepEqual(initializations,['role','refresh']);await assert.rejects(a.obtenerAccessToken());console.log('OK: sesión del Portal sin login delegado');})().catch(e=>{console.error(e);process.exitCode=1;});
}
