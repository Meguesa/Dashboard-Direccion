#!/usr/bin/env python3
"""Build a restricted QA copy from real live assets; never replace live files."""
import hashlib, re, sys
from pathlib import Path
SCRIPT = re.compile(r'(<script\b[^>]*?\bsrc\s*=\s*)(["\'])([^"\']+)\2', re.I | re.S)
LOCAL = re.compile(r'([A-Za-z0-9][A-Za-z0-9_.-]*\.js)(?:\?[^"\']*)?\Z')
def assets(html):
    result = []
    for m in SCRIPT.finditer(html):
        a=LOCAL.fullmatch(m[3])
        if a and a[1] not in result: result.append(a[1])
    if not result: raise RuntimeError("No local JS assets detected")
    if len(result)>35: raise RuntimeError("Unexpected script inventory")
    return result
def read(p): return p.read_bytes().decode("utf-8")
def write(p,s): p.write_bytes(s.encode("utf-8"))
def exactly(s, old, new, label):
    if s.count(old)!=1: raise RuntimeError("Unexpected live context: "+label)
    return s.replace(old,new,1)
def build(src,out,tag,template,motor):
    if not re.fullmatch(r"\d+-\d+",tag): raise RuntimeError("Invalid build ID")
    html=read(src/"index.php")
    names=assets(html)
    texts={name:read(src/name) for name in names}
    def unique(predicate,label):
        found=[name for name,s in texts.items() if predicate(s)]
        if len(found)!=1: raise RuntimeError("Unexpected live assets for "+label+": "+str(found))
        return found[0]
    income=unique(lambda s:"async function cargarIngresosExcelHistorico(" in s,"Ingresos")
    expense=unique(lambda s:"async function cargarEgresosExcel(" in s,"Egresos")
    app=unique(lambda s:"const DASHBOARD_CACHE_KEY_BASE" in s and "const DASHBOARD_CACHE_DB_NAME" in s,"App")
    graph=unique(lambda s:"async function cargarDatosSharePoint(" in s,"Graph")
    if "obtenerIngresosExcel(" not in texts[graph] or "obtenerEgresosExcel(" not in texts[graph]: raise RuntimeError("Live Graph not using direct Excel loaders")
    if "obtenerMetasCobranzaExcel(" not in texts[income]: raise RuntimeError("No same-snapshot metas reader")
    endpoint="datos-finanzas-unificado-qa-"+tag+".php"
    page="dashboard-finanzas-unificado-qa-"+tag+".php"
    out.mkdir(parents=True,exist_ok=True)
    changed={}
    for name,s in texts.items():
        orig=s
        # Replace only exact finance endpoints in scripts. Preserve all other sources.
        for file,area in [("ingresos-historico.php","ingresos"),("egresos-excel.php","egresos")]:
            if file+"?" in s:
                s=s.replace(file+"?",endpoint+"?area="+area+"&")
        # No calls to the previous BI metas source in the role-filtered loader.
        s=re.sub(r'(?<!function )\bobtenerMetasCobranzaSharePoint\(', "obtenerMetasCobranzaExcel(",s)
        if name==expense:
            old="cache.auditoria.control!=='TABLA_COMPLETA_SIN_FILTROS'"
            new="!['TABLA_COMPLETA_SIN_FILTROS','AUTOFILTRO_COMPLETO_SUM_CONCILIADO'].includes(cache.auditoria.control)"
            s=exactly(s,old,new,"historical Egresos control")
            # In the UI, link to the read-only coverage control rather than the prior motor's write actions.
            s=s.replace(endpoint+"?area=egresos&modo=admin","control-egresos-historicos-qa-20261211-48842344328-1.php").replace("Revisar / actualizar Egresos","Consultar conciliación QA")
        if name==income:
            # Use the exact workbook hash for identity, not each new verification timestamp.
            s=exactly(s,"snapshot.generadoUTC!==s.generadoUTC","snapshot.excel?.sha256!==s.excel?.sha256","income cache identity")
        if name==app:
            for key in ["DASHBOARD_CACHE_KEY_BASE","DASHBOARD_CACHE_DB_NAME","DASHBOARD_ALERTAS_VISTAS_KEY","DASHBOARD_ALERTAS_CONOCIDAS_KEY"]:
                pattern=r'(const\s+'+key+r'\s*=\s*)(["\'])([^"\']+)\2'
                s,n=re.subn(pattern,lambda m:m[1]+m[2]+"unificadoQA-"+tag+"-"+m[3]+m[2],s)
                if n!=1:raise RuntimeError("Missing or duplicated browser namespace: "+key)
        if "dashboardExcelAnnualHistory:" in s:s=s.replace("dashboardExcelAnnualHistory:","unificadoQA-"+tag+":dashboardExcelAnnualHistory:")
        if "dashboardDireccionUltimosDatos" in s:s=s.replace("dashboardDireccionUltimosDatos","unificadoQA-"+tag+":dashboardDireccionUltimosDatos")
        if "dashboardGraphRedirectAttempted" in s:s=s.replace("dashboardGraphRedirectAttempted","unificadoQA-"+tag+":dashboardGraphRedirectAttempted")
        # Prevent a redirect-based login from silently navigating from QA to production.
        # The existing configured Microsoft redirect URI is preserved; start page remains this QA page.
        if s!=orig:
            target="finanzas-qa-"+tag+"-"+name
            write(out/target,s);changed[name]=target
    for n in [income,expense,app]:
        if n not in changed:raise RuntimeError("Required finance adapter not replaced: "+n)
    guard="""\n// Restricted read-only QA copy; keep live bootstrap and the rest of the UI.
require_once dirname(__DIR__).'/includes/bootstrap.php';
require_once dirname(__DIR__).'/includes/portal-access.php';
portal_require_authentication();
if(strtolower(trim((string)(portal_user()['email']??'')))!=='gabriel.guerra@juanpablo.com.mx'||!portal_user_can_tool('dashboard')){http_response_code(403);exit('QA restringida.');}
header('Cache-Control: private, no-store, max-age=0');
header('X-Robots-Tag: noindex, nofollow');
"""
    html=exactly(html,"declare(strict_types=1);","declare(strict_types=1);"+guard,"entry auth")
    # Keep original live index's markup and external resources; only change references to cloned JS.
    def sub(m):
        a=LOCAL.fullmatch(m[3])
        return m[1]+m[2]+changed[a[1]]+"?v="+tag+m[2] if a and a[1] in changed else m[0]
    html=SCRIPT.sub(sub,html)
    for n,target in changed.items():
        if target not in html:raise RuntimeError("Cloned script not referenced")
    html,n=re.subn(r"<title>.*?</title>", "<title>QA Finanzas · Dashboard de Dirección</title>",html,count=1,flags=re.S)
    if n!=1:raise RuntimeError("Title not found")
    banner='<div role="status" style="padding:12px 24px;background:#fff3cd;color:#664d03;border-bottom:1px solid #dec991;font:14px system-ui"><strong>QA · Motor Excel unificado</strong> — Ingresos, Egresos y metas de Cobranza desde las nuevas cachés. Ventas, Marketing, Servicios y Parque conservan su origen actual para comparación. Los archivos QA se sincronizaron manualmente: no hay cron nuevo ni sustitución de producción. <a href="control-egresos-historicos-qa-20261211-48842344328-1.php">Conciliación de archivos</a>.</div><style>#ingresosExcelEstado,#egresosExcelEstado,#excelVersionGuardadaInfo{display:block!important}</style>'
    html,n=re.subn(r"(<body\b[^>]*>)",lambda m:m[0]+banner,html,count=1,flags=re.I)
    if n!=1:raise RuntimeError("Body not found")
    # Every modified file has a versioned name, never index.php or any production name.
    write(out/page,html)
    body=read(template)
    body=exactly(body,"__MOTOR_HASH__",hashlib.sha256(motor.read_bytes()).hexdigest(),"motor hash")
    write(out/endpoint,body)
    files=[endpoint,*changed.values(),page]
    if len(files)!=len(set(files)):raise RuntimeError("Duplicate output names")
    write(out/"rutas.txt","\n".join(files)+"\n")
    print("QA uses exact live UI. Finance adapters and browser namespaces isolated. Other origins unchanged.")
    print("Changed local assets:",", ".join(changed))
if __name__=="__main__":
    if sys.argv[1]=="inventory":
        for n in assets(read(Path(sys.argv[2]))): print(n)
    elif sys.argv[1]=="build":
        build(Path(sys.argv[2]),Path(sys.argv[3]),sys.argv[4],Path(sys.argv[5]),Path(sys.argv[6]))
    else:raise SystemExit(1)
