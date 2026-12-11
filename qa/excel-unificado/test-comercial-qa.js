const assert=require("node:assert/strict"),vm=require("node:vm"),fs=require("node:fs"),path=require("node:path");
const source=fs.readFileSync(path.join(__dirname,"comercial-qa-conciliacion.js"),"utf8");
const month="2026-12", original={mes:month,montoVenta:3165793,asesor:"Prueba",totalUnidades:0,metaMensual:100,fuenteOrigen:"excel_unificado_comercial"};
const records=Array.from({length:20},(_,i)=>({mes:month,id:"fixture-"+i,hojaOrigen:i<2?"LOTES":i<12?"CHURUBUSCO":"AGUA FRIA"}));
const row={ventasCentavos:316579300,uiVentasCentavos:30663600,metaDireccionCentavos:504961500,metaUiDireccionCentavos:54216000,ventas2025Centavos:444900000,uiVentas2025Centavos:34683000,referencia2025MesCompleto:true};
const snapshot={ok:true,fuente:"EXCEL_UNIFICADO_CONCILIACION_COMERCIAL",ventas:{"2026":{meses:{[month]:row},registros:[original]}},contratos:{meses:{[month]:{contratosUnicosNoRepetidos:20}},registros2026:records},archivos:{}};
let requests=0;
const c={console,document:{getElementById:()=>null},state:{datos:{servicios:[]}},sumarVentas:()=>3205601,sumarVentasPrevision:()=>3205601,sumarMetaPrevisionMensual:()=>5049615,sumarMetaUiMensual:()=>542160,sumarVentasUiPeriodo:()=>395986,obtenerVentasPorAsesorBase:()=>[],obtenerVentasMensuales:()=>[],obtenerMetasVentasMes:()=>[],obtenerUnidadesVenta:()=>1,contarContratos:()=>12,calcularTicketsPromedioVentasPorTipo:()=>({}),renderTablaVentasContratos:()=>{},renderDetalleVentas:()=>{},fetch:async()=>{requests++;return {ok:true,json:async()=>snapshot}}};
c.window=c;vm.createContext(c);vm.runInContext(source,c);
assert.ok(Number.isNaN(c.sumarVentasPrevision(month)));
assert.equal(c.sumarVentasPrevision("2025-12"),3205601);
c.renderDetalleVentas([month],0);
setImmediate(()=>{
  try{
    assert.equal(requests,1);
    assert.equal(c.sumarVentasPrevision([month]),3165793);
    assert.equal(c.sumarMetaPrevisionMensual(month),5049615);
    assert.equal(c.sumarMetaUiMensual(month),542160);
    assert.equal(c.sumarVentasUiPeriodo(month),395986);
    assert.equal(c.contarContratos(month),20);
    assert.ok(Number.isNaN(c.contarContratos(["2026-11",month])));
    assert.ok(Number.isNaN(c.sumarVentasPrevision(["2026-11",month])));
    assert.equal(c.obtenerVentasPorAsesorBase(month).length,1);
    assert.ok(Number.isNaN(c.obtenerUnidadesVenta(original)));
    assert.ok(Number.isNaN(c.calcularTicketsPromedioVentasPorTipo(month).propiedades.ticketPromedio));
    console.log("OK: Prevision y metas directas, UI operativa intacta, contratos y ausencias sin inventar.");
  }catch(e){console.error(e);process.exitCode=1;}
});