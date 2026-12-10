#!/usr/bin/env python3
"""Create an admin-only Sales QA from the CURRENT production assets, never overwrite them."""
from pathlib import Path
import hashlib
import re
import sys

VERSION = "20261210-ventas-qa-v5"
LIVE = {
    "app": "app-modalidad-ventas-capillas-20261210-v1.js",
    "graph": "graph-servicios-capillas-mensual-20261203-v1.js",
    "yoy": "dashboard-yoy-comparison-capillas-20261203-v1.js",
}
NAMES = {
    "index": "ventas-dashboard-qa-v5.php",
    "app": "ventas-qa-v5-app.js",
    "graph": "ventas-qa-v5-graph.js",
    "yoy": "ventas-qa-v5-yoy.js",
    "reader": "ventas-qa-v5.js",
}
ROOT = Path(__file__).resolve().parents[1]
QA = ROOT / "qa" / "ventas-excel-directo"

def once(text, a, b):
    if not a or text.count(a) != 1:
        raise RuntimeError("Context missing/ambiguous: " + a[:100])
    return text.replace(a, b, 1)

def match_once(text, pattern, replacement):
    result, count = re.subn(pattern, replacement, text, flags=re.M)
    if count != 1:
        raise RuntimeError("Unexpected anchor count: " + pattern)
    return result

def edit_function(text, name, edit, indent=""):
    pat = re.compile(r"^"+re.escape(indent)+r"(?:async )?function "+re.escape(name)+r"\(", re.M)
    matches = list(pat.finditer(text))
    if len(matches) != 1:
        raise RuntimeError("Missing/ambiguous function "+name)
    start = matches[0].start()
    end = text.index("\n"+indent+"}",start)+len(indent)+2
    return text[:start]+edit(text[start:end])+text[end:]

def patch_app(s):
    for marker in ("JJPCapillasDirecto.fusionar(", "function obtenerModalidadContratoDashboard(",
                   "function renderTablaServiciosRecientesCapillas(", "precioVenta"):
        if marker not in s:
            raise RuntimeError("Current production feature missing: "+marker)
    for name,new in {
        "DASHBOARD_CACHE_KEY_BASE":"dashboardVentasDirectasQaV5Datos",
        "DASHBOARD_CACHE_DB_NAME":"dashboardVentasDirectasQaV5CacheDB",
        "DASHBOARD_ALERTAS_VISTAS_KEY":"dashboardVentasDirectasQaV5AlertasVistas",
        "DASHBOARD_ALERTAS_CONOCIDAS_KEY":"dashboardVentasDirectasQaV5AlertasConocidas",
    }.items():
        s=match_once(s,r'^const '+name+r' = "[^"]+";', 'const '+name+' = "'+new+'";')
    s=once(s,'''    state.datos.ventas = reemplazarRegistrosPorMes(
      state.datos.ventas,
      datosSharePoint.ventas || [],
      mesesRecargados
    );''','''    // Los manifiestos directos cubren ejercicios independientes; no mezclar cache BI.
    state.datos.ventas = datosSharePoint.ventas || [];''')
    s=once(s,'ventas: state.datos.ventas || [],','ventas: [], // Ventas QA solo en memoria')
    s=once(s,'state.datos.ventas = cache.datos.ventas || [];','state.datos.ventas = []; // Nunca mostrar cache comercial vencida')
    for name in ("sumarVentas","contarContratos","obtenerVentasOperativas","obtenerContratosVentas"):
        unavailable = "NaN" if name in ("sumarVentas","contarContratos") else "[]"
        def edit(block, unavailable=unavailable, name=name):
            anchor="function "+name+"(mes) {"
            return once(block,anchor,anchor+"\n  if (!window.JJPVentasQaV5.available(normalizarPeriodoDashboard(mes))) return "+unavailable+";")
        s=edit_function(s,name,edit)
    s=edit_function(s,"obtenerContratosVentasMes",lambda b:"function obtenerContratosVentasMes(mes) {\n  return obtenerContratosVentas(mes);\n}")
    s=edit_function(s,"obtenerUnidadesVenta",lambda b:once(b,'  return obtenerMontoVenta(item) > 0 ? 1 : 0;','  // Un monto positivo no acredita una unidad vendida.\n  return 0;'))
    s=edit_function(s,"renderTablaVentasAsesor",lambda b:once(b,'<td>${formatoNumero(fila.unidades)}</td>','<td>${fila.unidades > 0 || fila.total === 0 ? formatoNumero(fila.unidades) : "—"}</td>'))
    s=edit_function(s,"claveContratoModalidadDashboard",lambda b:once(b,'.replace(/\\s+/g, " ");','.replace(/\\s+/g, " ").replace(/(\\d)[ -]+AF$/, "$1AF");'))
    def contracts(b):
        b=once(b,"    .sort((a, b) => Number(b.id || 0) - Number(a.id || 0));",
                  '    .sort((a, b) => String(b.fechaContrato || "").localeCompare(String(a.fechaContrato || "")) || String(a.id).localeCompare(String(b.id)));')
        b=once(b,"      const total = obtenerMontoVenta(item);",
                  "      const total = typeof item.importeContrato === 'number' && Number.isFinite(item.importeContrato) ? item.importeContrato : NaN;")
        return once(b,'Sin contratos para el periodo seleccionado.','${window.JJPVentasQaV5.available(normalizarPeriodoDashboard(mes)) ? "Sin contratos para el periodo seleccionado." : "Información no disponible: periodo sin Excel validado."}')
    s=edit_function(s,"renderTablaVentasContratos",contracts)
    # Mapeo nominal historico por hoja, validado en los expedientes originales.
    s=edit_function(s,"calcularTicketsPromedioVentasPorTipo",lambda b:
        "function calcularTicketsPromedioVentasPorTipo(mes) {\n  return window.JJPVentasQaV5.nominalTickets(normalizarPeriodoDashboard(mes), esContratoComplementoVenta);\n}")
    s=edit_function(s,"calcularTiposServicioDesdeVentas",lambda b:'''function calcularTiposServicioDesdeVentas(ventasBase) {
  const tipos = [
    {nombre:"Servicios AF", campo:"serviciosAf"},
    {nombre:"Servicios CH", campo:"serviciosCh"},
    {nombre:"TS/TSC y demás conceptos J:T", campo:"tsTsc"},
    {nombre:"Propiedades/UI (detalle col. J, no sumar)", campo:"propiedades", detalle:true},
    {nombre:"Nichos (detalle col. P, no sumar)", campo:"nichos", detalle:true}
  ];
  const filas=tipos.map(t=>({...t,unidades:0,registros:0,totalVenta:0}));
  let unidadesTotales=0, filasSinUnidades=0, filasInconsistentes=0, montoSinDesglose=0;
  const valido=n=>typeof n==="number"&&Number.isSafeInteger(n)&&n>=0;
  for(const item of ventasBase){
    const total=item.totalUnidades, af=item.serviciosAf, ch=item.serviciosCh, ts=item.tsTsc;
    const monto=obtenerMontoVenta(item);
    const conciliado=[total,af,ch,ts,item.propiedades,item.nichos].every(valido)
      && af+ch+ts===total && item.propiedades+item.nichos<=ts;
    if(valido(total))unidadesTotales+=total;
    if(!conciliado){
      filasInconsistentes++;
      if(monto>0)montoSinDesglose+=monto;
    }else if(total===0&&monto>0){
      filasSinUnidades++;montoSinDesglose+=monto;
    }
    for(const fila of filas){
      const n=item[fila.campo];
      if(!valido(n)||n===0)continue;
      fila.unidades+=n;fila.registros++;
      if(!fila.detalle&&conciliado&&total>0&&monto>0)fila.totalVenta+=monto*n/total;
    }
  }
  for(const fila of filas)fila.totalVenta=fila.detalle?null:redondear2(fila.totalVenta);
  return {filas:filas.filter(f=>f.unidades>0),unidadesTotales,filasSinUnidades,filasInconsistentes,
    montoSinDesglose:redondear2(montoSinDesglose)};
}''')
    # Preserve array contracts for expandable advisor rows.
    s=edit_function(s,"calcularVentasPorTipoServicio",lambda b:once(b,"return calcularTiposServicioDesdeVentas(obtenerVentasPorAsesorBase(mes));","return calcularTiposServicioDesdeVentas(obtenerVentasPorAsesorBase(mes)).filas;"))
    s=edit_function(s,"calcularVentasPorTipoServicioPorAsesor",lambda b:once(b,"return calcularTiposServicioDesdeVentas(ventasAsesor);","return calcularTiposServicioDesdeVentas(ventasAsesor).filas;"))
    s=edit_function(s,"renderTablaVentasTipoServicio",lambda b:'''function renderTablaVentasTipoServicio(mes) {
  const tbody=document.getElementById("tablaVentasTipoServicioBody");
  if(!tbody)return;
  if(!window.JJPVentasQaV5.available(normalizarPeriodoDashboard(mes))){
    tbody.innerHTML='<tr><td colspan="5">Información no disponible: periodo sin detalle Excel validado.</td></tr>';return;
  }
  const r=calcularTiposServicioDesdeVentas(obtenerVentasPorAsesorBase(mes));
  if(!r.filas.length){
    tbody.innerHTML='<tr><td colspan="5">'+(r.filasSinUnidades||r.filasInconsistentes?
      "Pendiente de captura: existen ventas registradas sin desglose conciliado de unidades.":"Sin unidades capturadas para el periodo seleccionado.")+'</td></tr>';return;
  }
  tbody.innerHTML=r.filas.map(f=>{
    const pct=!f.detalle&&!r.filasInconsistentes&&r.unidadesTotales>0?formatoPorcentaje(f.unidades/r.unidadesTotales):"—";
    const estimado=!f.detalle&&!r.filasInconsistentes?formatoMoneda(f.totalVenta):"—";
    return '<tr><td>'+escaparHtml(f.nombre)+'</td><td>'+formatoNumero(f.registros)+'</td><td>'+formatoNumero(f.unidades)+'</td><td>'+estimado+'</td><td>'+pct+'</td></tr>';
  }).join("")+'<tr><td colspan="2"><strong>Total unidades (col. W)</strong></td><td>'+formatoNumero(r.unidadesTotales)+'</td><td>—</td><td>'+
    (!r.filasInconsistentes&&r.unidadesTotales>0?"100.0%":"—")+'</td></tr>'+
    (r.filasInconsistentes?'<tr><td colspan="5">Diferencias en '+formatoNumero(r.filasInconsistentes)+' filas entre subtotales y total original. Porcentajes y estimaciones no disponibles hasta conciliar.</td></tr>':"")+
    (r.filasSinUnidades||r.montoSinDesglose>0?'<tr><td colspan="5">Desglose parcial: '+formatoMoneda(r.montoSinDesglose)+' de venta sin unidades conciliadas. Los montos por tipo son estimaciones proporcionales, no importes reales del producto.</td></tr>':"");
}''')
    # No transferir metas presupuestales 2026 ni usar suma de asesores en 2027+.
    for name,field in (("sumarMetaPrevisionMensual","metaDireccionCentavos"),("sumarMetaUiMensual","metaUiDireccionCentavos")):
        def goal(block,name=name,field=field):
            anchor="function "+name+"(mes) {"
            return once(block,anchor,anchor+"\n  const periodoAnualQA = normalizarPeriodoDashboard(mes);\n  if (periodoAnualQA.some(k => String(k).slice(0,4) >= '2027')) return window.JJPVentasQaV5.directorGoal(periodoAnualQA, '"+field+"');")
        s=edit_function(s,name,goal)
    s=edit_function(s,"renderTablaVentasAsesor",lambda b:once(b,"Sin información para el mes seleccionado.",'\${window.JJPVentasQaV5.available(normalizarPeriodoDashboard(mes)) ? "Sin información para el mes seleccionado." : "Información no disponible: periodo sin Excel validado."}'))
    s=edit_function(s,"renderGraficaVentasMensuales",lambda b:once(b,'formatoMoneda(context.parsed.y || 0)','formatoMoneda(Number.isFinite(context.parsed.y) ? context.parsed.y : NaN)'))
    return s

def patch_graph(s):
    s=once(s,'const ventas = await obtenerVentasSharePoint(usarFiltroMeses ? mesesRecargados : []);',
             'const ventas = await window.JJPVentasQaV5.load();')
    s=edit_function(s,"obtenerVentasSharePoint",lambda b:"// QA: no se consulta la lista BI_Ventas.")
    if "obtenerVentasSharePoint(" in s or "CONFIG.sharepoint.lists.ventas.listId" in s:
        raise RuntimeError("Unexpected BI sales path")
    return s

def patch_yoy(s):
    def edit(b):
        return '''  function pintarVentas(periodo) {
    const key = String(periodo.anio) + "-" + String(periodo.mes).padStart(2,"0");
    const keys = periodo.esRango && typeof obtenerMesesRangoSeleccionado === "function"
      ? obtenerMesesRangoSeleccionado() : [key];
    const c = window.JJPVentasQaV5.comparison(keys);
    const describe = data => data ? "Previsión " + moneda(data.prevision) + " + UI comercial " + moneda(data.ui) : "Sin referencia mensual verificada";
    texto("yoyVentasSubtitle","Comparativo comercial del Excel: Previsión + UI comercial en ambos años. Independiente del KPI UI operativo.");
    texto("yoyVentasActualLabel",c.actualLabel);
    texto("yoyVentasActual",c.actual?moneda(c.actual.total):"Información no disponible");
    texto("yoyVentasActualDetail",describe(c.actual));
    texto("yoyVentasAnteriorLabel",c.previousLabel);
    texto("yoyVentasAnterior",c.previous?moneda(c.previous.total):"Información no disponible");
    texto("yoyVentasAnteriorDetail",describe(c.previous));
    if(c.comparable){
      pintarVariacion("yoyVentas",Number(c.year)-1,c.actual,c.previous,moneda,"");
      return;
    }
    texto("yoyVentasVariacion","No comparable");
    texto("yoyVentasVariacionDetail",!c.closed?"El periodo incluye un mes abierto; no comparar con meses completos.":"Falta referencia del año anterior o un mes validado.");
    const card=document.getElementById("yoyVentasVariacionCard");
    card?.classList.remove("is-positive","is-negative");
    card?.classList.add("is-neutral");
  }'''
    if "function obtenerPeriodoComparacionCapillas(" not in s:
        raise RuntimeError("Production Capillas comparator missing")
    return edit_function(s,"pintarVentas",edit,indent="  ")

def ref(s,old,new):
    pat=r'(\bsrc=["\'])'+re.escape(old)+r'(?:\?[^"\']*)?(["\'])'
    return match_once(s,pat,lambda m:m[1]+new+"?v="+VERSION+m[2])

def patch_index(s):
    for marker in ("servicios-capillas-directos-20261210-ui-v4.js",
                   "styles-modalidad-ventas-capillas-20261210-v1.css",
                   "Modalidad"):
        if marker not in s: raise RuntimeError("Current production index not confirmed: "+marker)
    s=once(s,"declare(strict_types=1);","declare(strict_types=1);\nheader('Cache-Control: private, no-store');\nheader('X-Robots-Tag: noindex, nofollow');")
    s=once(s,"portal_require_authentication();",'''portal_require_authentication();
require_once dirname(__DIR__) . '/includes/portal-access.php';
if (strtolower(trim((string) (portal_user()['email'] ?? ''))) !== 'gabriel.guerra@juanpablo.com.mx'
    || !portal_user_can_tool('dashboard')) {http_response_code(403); exit('QA restringida.');}
if (empty($_SESSION['ventas_excel_qa_csrf'])) $_SESSION['ventas_excel_qa_csrf']=bin2hex(random_bytes(24));
''')
    s=once(s,'<body class="dashboard-portal-page">','''<body class="dashboard-portal-page">
<div style="padding:12px 20px;border:1px solid #b68c31;background:#fff8e3;color:#593f16">
  <strong>QA V5 · Ventas Excel multianual · Producción intacta</strong>
  <p id="ventasQaV5Estado">Validando Excel...</p>
  <button id="ventasQaV5Revalidar" type="button">Revalidar Excel 2026 / Graph</button>
  <a href="./">Regresar a producción</a>
  <p>Contratos: valor nominal informativo, sin acreditar vigencia. Tickets nominales por expediente: LOTES incluye paquetes TS/TSC según el mapeo histórico; servicios incluye CH y AF (rentas incluidas). No acreditan vigencia. UI operativo conserva su fuente; las metas Dirección 2026 conservan su fuente y las de 2027+ requieren presupuesto validado. El histórico 2025 disponible es mensual comercial, no detalle de asesores o contratos.</p>
</div>''')
    s=once(s,'<title>Dashboard de Dirección | Portal Interno JdJP</title>',
             '<title>QA V5 Ventas Excel | Dashboard de Dirección</title>')
    s=once(s,'<span class="detail-kpi-label">Ticket prom. propiedades</span>', '<span class="detail-kpi-label" title="Valor nominal por expediente de LOTES, incluye TS/TSC según criterio histórico.">Ticket nominal LOTES</span>')
    s=once(s,'<span class="detail-kpi-label">Ticket prom. servicios</span>', '<span class="detail-kpi-label" title="Valor nominal por expediente de CHURUBUSCO y AGUA FRIA, incluye renta de capilla.">Ticket nominal servicios CH + AF</span>')
    s=once(s,'<p>Resumen de unidades vendidas por tipo de servicio o producto.</p>', '<p>Unidades originales del Excel: AF + CH + subtotal J:T. Las filas de detalle no se suman otra vez. Montos estimados por unidades, no precios reales.</p>')
    s=once(s,'<th>Tipo de servicio</th>\n                      <th>Registros</th>\n                      <th>Unidades</th>\n                      <th>Total venta</th>', '<th>Tipo de servicio</th>\n                      <th>Registros</th>\n                      <th>Unidades</th>\n                      <th>Monto estimado</th>')
    for kind in ("app","graph","yoy"):
        s=ref(s,LIVE[kind],NAMES[kind])
    marker='src="'+NAMES["graph"]+'?v='+VERSION+'"'
    p=s.rindex("<script",0,s.index(marker))
    s=s[:p]+'''<script>window.VENTAS_QA_CSRF=<?=json_encode($_SESSION['ventas_excel_qa_csrf'],JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT)?>;</script>
<script src="'''+NAMES["reader"]+"?v="+VERSION+'"></script>\n'+s[p:]
    if not (s.index(NAMES["reader"])<s.index(NAMES["graph"])<s.index(NAMES["app"])<s.index(NAMES["yoy"])):
        raise RuntimeError("QA script order invalid")
    return s

def build(inp,out):
    if out.resolve()==inp.resolve() or (out.exists() and any(out.iterdir())):
        raise RuntimeError("Unsafe output")
    out.mkdir(parents=True,exist_ok=True)
    content={
        "index":patch_index((inp/"index.php").read_text(encoding="utf-8")),
        "app":patch_app((inp/LIVE["app"]).read_text(encoding="utf-8")),
        "graph":patch_graph((inp/LIVE["graph"]).read_text(encoding="utf-8")),
        "yoy":patch_yoy((inp/LIVE["yoy"]).read_text(encoding="utf-8")),
        "reader":(QA/NAMES["reader"]).read_text(encoding="utf-8"),
    }
    for kind,s in content.items(): (out/NAMES[kind]).write_text(s,encoding="utf-8")
    with (out/"manifest.sha256").open("w") as f:
        for name in NAMES.values():f.write(hashlib.sha256((out/name).read_bytes()).hexdigest()+"  "+name+"\n")
    print("QA V5 construido a partir de activos vigentes. No se escribió ningún archivo de entrada.")

if __name__=="__main__":
    build(Path(sys.argv[1]),Path(sys.argv[2]))
