#!/usr/bin/env python3
"""Create an admin-only Sales QA from the CURRENT production assets, never overwrite them."""
from pathlib import Path
import hashlib
import re
import sys

VERSION = "20261210-ventas-qa-v2"
LIVE = {
    "app": "app-modalidad-ventas-capillas-20261210-v1.js",
    "graph": "graph-servicios-capillas-mensual-20261203-v1.js",
    "yoy": "dashboard-yoy-comparison-capillas-20261203-v1.js",
}
NAMES = {
    "index": "ventas-dashboard-qa-v2.php",
    "app": "ventas-qa-v2-app.js",
    "graph": "ventas-qa-v2-graph.js",
    "yoy": "ventas-qa-v2-yoy.js",
    "reader": "ventas-qa-v2.js",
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
        "DASHBOARD_CACHE_KEY_BASE":"dashboardVentasDirectasQaV2Datos",
        "DASHBOARD_CACHE_DB_NAME":"dashboardVentasDirectasQaV2CacheDB",
        "DASHBOARD_ALERTAS_VISTAS_KEY":"dashboardVentasDirectasQaV2AlertasVistas",
        "DASHBOARD_ALERTAS_CONOCIDAS_KEY":"dashboardVentasDirectasQaV2AlertasConocidas",
    }.items():
        s=match_once(s,r'^const '+name+r' = "[^"]+";', 'const '+name+' = "'+new+'";')
    s=once(s,'''    state.datos.ventas = reemplazarRegistrosPorMes(
      state.datos.ventas,
      datosSharePoint.ventas || [],
      mesesRecargados
    );''','''    // El manifiesto directo cubre todos los meses 2026; no mezclar cache BI.
    state.datos.ventas = datosSharePoint.ventas || [];''')
    s=once(s,'ventas: state.datos.ventas || [],','ventas: [], // Ventas QA solo en memoria')
    s=once(s,'state.datos.ventas = cache.datos.ventas || [];','state.datos.ventas = []; // Nunca mostrar cache comercial vencida')
    for name in ("sumarVentas","contarContratos","obtenerVentasOperativas","obtenerContratosVentas"):
        unavailable = "NaN" if name in ("sumarVentas","contarContratos") else "[]"
        def edit(block, unavailable=unavailable, name=name):
            anchor="function "+name+"(mes) {"
            return once(block,anchor,anchor+"\n  if (!window.JJPVentasQaV2.available(normalizarPeriodoDashboard(mes))) return "+unavailable+";")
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
        return once(b,'Sin contratos para el periodo seleccionado.','${window.JJPVentasQaV2.available(normalizarPeriodoDashboard(mes)) ? "Sin contratos para el periodo seleccionado." : "Información no disponible: periodo sin Excel validado."}')
    s=edit_function(s,"renderTablaVentasContratos",contracts)
    # API contractual no trae unidades de producto certificadas. No inventar
    # categoria de propiedad a partir de LOTES (que incluye TS/TSC).
    s=edit_function(s,"calcularTicketsPromedioVentasPorTipo",lambda b:
        "function calcularTicketsPromedioVentasPorTipo(mes) {\n  return {propiedades:{ticketPromedio:NaN},servicios:{ticketPromedio:NaN}}; // clasificacion original pendiente\n}")
    return s

def patch_graph(s):
    s=once(s,'const ventas = await obtenerVentasSharePoint(usarFiltroMeses ? mesesRecargados : []);',
             'const ventas = await window.JJPVentasQaV2.load();')
    s=edit_function(s,"obtenerVentasSharePoint",lambda b:"// QA: no se consulta la lista BI_Ventas.")
    if "obtenerVentasSharePoint(" in s or "CONFIG.sharepoint.lists.ventas.listId" in s:
        raise RuntimeError("Unexpected BI sales path")
    return s

def patch_yoy(s):
    def edit(b):
        return '''  function pintarVentas(periodo) {
    const key = String(periodo.anio) + "-" + String(periodo.mes).padStart(2,"0");
    const prior = String(periodo.anterior) + "-" + String(periodo.mes).padStart(2,"0");
    const valid = window.JJPVentasQaV2.available(key);
    const prevision = valid ? sumarVentasPrevision(key) : NaN;
    const ui = valid ? sumarVentasUiPeriodo(key) : NaN;
    const ref = window.JJPVentasQaV2.priorMonth(prior);
    texto("yoyVentasSubtitle","Acumulado comercial Excel y UI operativo; 2025 como referencia mensual completa, sin equivalencia diaria.");
    texto("yoyVentasActualLabel",key+" (acumulado)");
    texto("yoyVentasActual",Number.isFinite(prevision+ui)?moneda(prevision+ui):"Información no disponible");
    texto("yoyVentasActualDetail",Number.isFinite(prevision+ui)?"Previsión "+moneda(prevision)+" + UI operativo "+moneda(ui):"Sin Excel validado");
    texto("yoyVentasAnteriorLabel",prior+" (mes completo)");
    texto("yoyVentasAnterior",ref?moneda(ref.prevision+ref.ui):"Información no disponible");
    texto("yoyVentasAnteriorDetail",ref?"Previsión "+moneda(ref.prevision)+" + UI comercial "+moneda(ref.ui):"Sin referencia mensual verificada");
    texto("yoyVentasVariacion","No comparable");
    texto("yoyVentasVariacionDetail","Se requiere el mismo corte y criterio UI en ambos años.");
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
  <strong>QA V2 · Ventas Excel directo · Producción intacta</strong>
  <p id="ventasQaV2Estado">Validando Excel...</p>
  <button id="ventasQaV2Revalidar" type="button">Revalidar Ventas Excel / Graph</button>
  <a href="./">Regresar a producción</a>
  <p>Contratos: valor nominal informativo, sin acreditar vigencia. Tickets pendientes de clasificación original. UI y metas conservan la fuente vigente.</p>
</div>''')
    s=once(s,'<title>Dashboard de Dirección | Portal Interno JdJP</title>',
             '<title>QA V2 Ventas Excel | Dashboard de Dirección</title>')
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
    print("QA V2 construido a partir de activos vigentes. No se escribió ningún archivo de entrada.")

if __name__=="__main__":
    build(Path(sys.argv[1]),Path(sys.argv[2]))
