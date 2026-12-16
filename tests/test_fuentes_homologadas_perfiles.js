'use strict';
const vm = require('node:vm');
const fs = require('node:fs');
const assert = require('node:assert/strict');
const graph = fs.readFileSync(process.argv[2] || 'cpanel-preview-20261105/dashboard-egresos-preview/graph.js','utf8');
const roles = fs.readFileSync(process.argv[3] || 'cpanel-preview-20261105/dashboard-egresos-preview/dashboard-role-access.js','utf8');
const original = process.argv[4] ? fs.readFileSync(process.argv[4], 'utf8') : null;
const expected = {
  Direccion: ['ingresos','egresos','ventas','marketing','marketingMedios','marketingRedes','servicios','metasCobranza','metasVentas','alertas','parquePropiedades'],
  FinanzasCobranza: ['ingresos','egresos','metasCobranza'],
  Comercial: ['ventas','marketing','marketingMedios','marketingRedes','servicios','metasVentas'],
  Marketing: ['ventas','marketing','marketingMedios','marketingRedes','metasVentas'],
  Operaciones: ['ventas','servicios']
};
const readers = {
  ingresos:'obtenerIngresosExcel', egresos:'obtenerEgresosExcel', ventas:'obtenerVentasSharePoint',
  marketing:'obtenerMarketingSharePoint', marketingMedios:'obtenerMarketingMediosSharePoint', marketingRedes:'obtenerMarketingRedesSharePoint',
  servicios:'obtenerServiciosSharePoint', metasCobranza:'obtenerMetasCobranzaExcel', metasVentas:'obtenerMetasVentasSharePoint',
  alertas:'obtenerAlertasSharePoint', parquePropiedades:'obtenerParquePropiedadesSharePoint'
};
if (original) assert.equal(roles.match(/const ROLE_ACCESS = Object\.freeze\(\{[\s\S]*?const ROLE_PRIORITY = .*?;/)[0],original.match(/const ROLE_ACCESS = Object\.freeze\(\{[\s\S]*?const ROLE_PRIORITY = .*?;/)[0]);
const calls=[], storage = new Map();
const panel={className:'',innerHTML:'',textContent:'',setAttribute() {}};
const doc={body:{classList:{toggle(){}}},getElementById(id){return id === 'dashboardRoleAccessPanel' ? panel : null},querySelectorAll(){return []},querySelector(){return null},addEventListener(){}};
const ctx=vm.createContext({console:{log(){},info(){},error(){},warn(){}}, document:doc, localStorage:{getItem:k=>storage.get(k)||null,setItem:(k,v)=>storage.set(k,v),removeItem:k=>storage.delete(k)},setText(){},setAuthStatus(){}, state:{datos:{}},renderDashboard(){}, mostrarPagina(){}}); ctx.window=ctx;
vm.runInContext(graph,ctx);
for(const [k,v] of Object.entries(readers)) ctx[v]=async(...a)=>{calls.push(k);return [{source:k}];};
ctx.probarConexionSharePoint=async()=>{calls.push('conexion');};
ctx.obtenerListasSharePoint=async()=>{calls.push('listas');return []};
ctx.obtenerMesesRecargaReciente=()=>['2026-12','2026-11'];
ctx.obtenerAgendaCapillasOperacionesSeguro=async()=>{calls.push('capillas');return {servicios:[{source:'capillas'}],serviciosMensuales:[{source:'capillas'}],error:''}};
ctx.obtenerEventosParqueOperacionesSeguro=async()=>{calls.push('parque');return {servicios:[{source:'parque'}],error:''}};
vm.runInContext(roles,ctx);
const account=(role, id)=>({homeAccountId:id,username:id+'@test.invalid',idTokenClaims:{roles:[role]}});
(async()=>{
for(const [role, fields] of Object.entries(expected)){
  calls.length=0;
  assert.equal(ctx.configurarAccesoDashboardDesdeCuenta(account(role,role)),true);
  assert.deepEqual(Object.keys(ctx.dashboardAccess.permissions).filter(k=>k!=='label'&&ctx.dashboardAccess.permissions[k]).sort(),fields.slice().sort());
  const d=await ctx.cargarDatosSharePoint({modoCarga:'incremental'});
  assert.ok(d,role); assert.equal(d.modoCarga,'completa');
  const required=fields.concat(role==='Direccion'?['conexion','listas']:[],fields.includes('servicios')?['capillas','parque']:[]);
  assert.deepEqual(calls.slice().sort(),required.sort(),role);
  for(const k of Object.keys(readers)) assert.equal(d[k].length,fields.includes(k)?1:0,role+' '+k);
  assert.equal(d.agendaCapillasOperaciones.length,fields.includes('servicios')?1:0);
  assert.equal(d.serviciosParqueMensuales.length,fields.includes('servicios')?1:0);
  const next=await ctx.cargarDatosSharePoint({modoCarga:'incremental'});
  assert.equal(next.modoCarga,'incremental');
  console.log('OK',role);
}
ctx.configurarAccesoDashboardDesdeCuenta(account('Operaciones','other'));
assert.equal((await ctx.cargarDatosSharePoint({modoCarga:'incremental'})).modoCarga,'completa');
ctx.obtenerEventosParqueOperacionesSeguro=async()=>({servicios:[],error:'403'});
assert.equal(await ctx.cargarDatosSharePoint(),null);
assert.ok(ctx.dashboardAccess.sourceError);
ctx.renderDashboard();
assert.ok(panel.className.includes('error'));
ctx.configurarAccesoDashboardDesdeCuenta(account('NoRole','unknown'));
calls.length=0;assert.equal(await ctx.cargarDatosSharePoint(),null);assert.equal(calls.length,0);
ctx.configurarAccesoDashboardDesdeCuenta(account('FinanzasCobranza','finance-403'));
ctx.obtenerIngresosExcel=async()=>{ctx.dashboardAccess.graphError=new Error('Graph error 403');return []};
assert.equal(await ctx.cargarDatosSharePoint(),null);
ctx.configurarAccesoDashboardDesdeCuenta({homeAccountId:'multi',idTokenClaims:{roles:['Operaciones','Direccion']}});
assert.equal(ctx.dashboardAccess.role,'Direccion');
console.log('OK unauthorized, account switch, unavailable source, access denied, role priority');
})().catch(e=>{console.error(e);process.exit(1)});
