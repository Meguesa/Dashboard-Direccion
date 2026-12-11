#!/usr/bin/env python3
"""Build a static, minimal release from the actual live assets, preserving their code."""
from pathlib import Path
import hashlib,sys

root=Path("ops/release-excel-unificado")
qa=Path("fuente/qa/excel-unificado")
before=Path("antes")
out=Path("release")
out.mkdir(exist_ok=True)
APP="app-modalidad-ventas-capillas-20261210-v1.js"
YOY="dashboard-yoy-comparison-capillas-20261203-v1.js"
API="datos-excel-unificado-20261211-v1.php"

def read(p): return p.read_bytes().decode("utf-8")
def write(p,s): p.write_bytes(s.encode("utf-8"))
def exact(s,a,b):
    if s.count(a)!=1: raise RuntimeError("Unexpected structure: "+a[:75])
    return s.replace(a,b,1)

app=read(before/APP)
yoy=read(before/YOY)
graph=read(before/"graph-servicios-capillas-mensual-20261203-v1.js")
if "Static release adapter. Server authorization" in app:
    raise RuntimeError("Release already present; no duplicate installation")
for fn in ["renderDetalleMarketing","renderDetalleVentas","sumarVentasPrevision","obtenerVentasPorAsesorBase","renderTablaVentasContratos","sumarMarketingCampo","agruparMarketingMedios","agruparMarketingRedes"]:
    if "function "+fn+"(" not in app: raise RuntimeError("Existing app incompatible: "+fn)
for fn in ["obtenerMarketingSharePoint","obtenerMarketingMediosSharePoint","obtenerMarketingRedesSharePoint"]:
    if "function "+fn+"(" not in graph: raise RuntimeError("Existing Graph reader incompatible: "+fn)
reader=read(qa/"marketing-qa-lectura.js").replace("__MARKETING_API__",API)
renderer=read(qa/"marketing-qa-render.js")
commercial=read(qa/"comercial-qa-conciliacion.js").replace("__COMERCIAL_API__",API)
commercial=exact(commercial,"let snapshot=null, inFlight=null, refreshed=0, lastPeriod=[];","let snapshot=initial, inFlight=null, refreshed=Date.now(), lastPeriod=[];")
# Keep the verified calculations, not the QA reconciliation UI.
a=commercial.index("  function draw(){")
b=commercial.index("  async function load",a)
commercial=commercial[:a]+'''  function draw(){
    const host=document.getElementById("pageVentas");
    if(!host)return;
    let note=document.getElementById("excelUnificadoCorte");
    if(!note){note=elm("p");note.id="excelUnificadoCorte";note.style.cssText="font-size:13px;color:#52645d;margin:8px 0";host.prepend(note);}
    if(!scope2026(lastPeriod)){note.textContent="Este ejercicio conserva la fuente histórica anterior.";return;}
    const stamp=a=>a?.verificadoUTC?new Date(a.verificadoUTC).toLocaleString("es-MX",{timeZone:"America/Monterrey"})+(a.antigua?" (actualización pendiente)":""):"Información no disponible";
    const v=snapshot?.archivos?.["ventas-2026"],c=snapshot?.archivos?.["contratos-todo"];
    const ui=total(monthly(),keys(lastPeriod),"uiVentasCentavos",100);
    note.textContent="Previsión: Excel original, "+stamp(v)+". Contratos registrados: "+stamp(c)+". UI operativa independiente; UI comercial del Excel "+currency(ui)+". Vigencia contractual y tickets pendientes de certificar.";
  }
'''+commercial[b:]
addon=read(root/"adaptador.template.js")
for old,new in [("__API__",API),("__MARKETING_READER__",reader),("__MARKETING_RENDERER__",renderer),("__COMMERCIAL__",commercial)]:
    addon=exact(addon,old,new)
app=app+"\n"+addon+"\n"
needle="function pintarVentas(periodo) {"
yoy=exact(yoy,needle,needle+'\n    if(periodo.anio===2026 && typeof window.qaPintarComparativoComercial==="function"){window.qaPintarComparativoComercial(periodo);return;}')
write(out/APP,app)
write(out/YOY,yoy)

# Read-only production API: use the already verified QA data adapters.
# The existing Portal server-side authorization remains mandatory.
s=read(qa/"datos-finanzas-qa.template.php")
s=exact(s,"__MOTOR_HASH__",hashlib.sha256((qa/"motor-excel.php").read_bytes()).hexdigest())
old="if(strtolower(trim((string)(portal_user()['email']??'')))!=='gabriel.guerra@juanpablo.com.mx'||!portal_user_can_tool('dashboard')){http_response_code(403);exit('QA restringida.');}"
new=read(root/"permisos.inc.txt").strip()
s=exact(s,old,new)
s=exact(s,"if(!in_array($area,['ingresos','egresos','marketing','comercial'],true)||!is_string($mode))throw new RuntimeException('AREA_INVALIDA');","if(!is_string($area)||empty($allowed[$area])||!is_string($mode)){http_response_code(403);echo json_encode(['error'=>'AREA_NO_AUTORIZADA']);exit;}")
write(out/API,s)
print("Static application release built from current assets; no index or authentication changes.")
