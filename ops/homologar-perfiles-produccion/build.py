#!/usr/bin/env python3
"""Patch only the live assets of the approved dashboard. Abort on ambiguity."""
from pathlib import Path
import json,re,sys,time,hashlib,shutil
from homologar_perfiles import rewrite_reader,rewrite_roles,once
from agenda_operativa import patch_agenda_helper,patch_agenda_graph,patch_agenda_app,patch_calendario
ROOT=Path(__file__).parent
CENTER="meguesajdjp.sharepoint.com,7d618515-ccdf-44ae-aec4-c446c915b022,deb28a80-f058-4343-87f1-e268cef2dc10"
OPS="meguesajdjp.sharepoint.com,b4461294-66e3-4352-9b75-d3fc01444f93,5263e770-720b-46e6-bf61-1f15d57dae99"
DIRECT="ventas-dashboard-directo-20261210.php"
HELPER="ventas-qa-private/ventas-prod-acceso-20261210.php"
API="datos-excel-unificado-20261211-v1.php"
FINANCES={"ingresos-historico.php":"ingresos","egresos-excel.php":"egresos"}
# Derive a field whitelist from *the actual* mapping functions, including aliases.
BI={
  "fb475b08-ff65-4320-b006-379bb2832c27":("BI_Servicios","servicios","obtenerServiciosSharePoint",True),
  "8cb12357-bfb4-48ce-844f-d3ab7827d143":("BI_Alertas","alertas","obtenerAlertasSharePoint",True),
  "fe30be2a-9760-477c-9b12-5bf7e0c2d657":("BI_Metas_Ventas","metasVentas","obtenerMetasVentasSharePoint",True),
  "55279eb0-2396-4da7-8277-7901b3a0a704":("BI_Parque_Propiedades","parquePropiedades","obtenerParquePropiedadesSharePoint",False),
}
CAP="a46107c3-96b4-49c4-bba5-d8b26a845c65"
PAR="cd8cd331-1cef-4b42-b49a-10eaa3795351"
def read(p):return p.read_bytes().decode("utf-8")
def write(p,s):
    p.parent.mkdir(parents=True,exist_ok=True)
    p.write_bytes(s.encode("utf-8"))
def func(s,name):
    # Top-level graph functions are unindented; helpers are two-spaces indented.
    m=re.search(r"(?m)^(?P<indent> *)(?:async )?function\*? "+re.escape(name)+r"\(",s)
    if not m:raise ValueError("Missing function "+name)
    indent=m.group("indent")
    nxt=re.search(r"(?m)^"+indent+r"\}(?:\r?\n|$)",s[m.end():])
    if not nxt:raise ValueError("Missing closing brace "+name)
    return s[m.start():m.end()+nxt.end()]
def fields(body,vars):
    f=set(re.findall(r"\b(?:"+vars+r")\.([A-Za-z_][A-Za-z0-9_]*)\b",body))
    for a in re.findall(r"obtenerCampoSharePoint\(f,\s*\[([^\]]+)\]",body):
        f.update(re.findall(r'["\']([A-Za-z_][A-Za-z0-9_]*)["\']',a))
    if not f:raise ValueError("No field projection")
    return sorted(f)
def sources(graph,helper):
    d={}
    for id,(name,area,fn,monthly) in BI.items():
        segment=func(graph,fn)
        fs=fields(segment,"f")
        if monthly: fs=sorted(set(fs)|{"Mes"})
        d[id]={"site":CENTER,"name":name,"area":area,"monthly":monthly,"fields":fs}
    d[CAP]={"site":OPS,"name":"Eventos Capillas","area":"servicios","monthly":False,"fields":sorted(set(fields(func(graph,"obtenerAgendaCapillasOperacionesSeguro"),"campos"))|set(fields(func(helper,"transformar"),"c")))}
    d[PAR]={"site":OPS,"name":"Eventos Parque","area":"servicios","monthly":False,"fields":fields(func(helper,"transformarParque"),"c")}
    return d
def php_literal(x):
    if isinstance(x,str):return "'"+x.replace("\\","\\\\").replace("'","\\'")+"'"
    if isinstance(x,bool):return "true" if x else "false"
    if isinstance(x,list):return "["+",".join(php_literal(v) for v in x)+"]"
    if isinstance(x,dict):return "["+",".join(php_literal(k)+"=>"+php_literal(v) for k,v in x.items())+"]"
    raise TypeError(x)
def extract_index(index,files):
    if "JJP_SERVICIOS_PARQUE_DIRECTOS" not in index or "JJP_LECTURA_HOMOLOGADA_PERFILES" in index:
        raise ValueError("No es la entrada productiva validada de Parque")
    marker=re.search(r"(?ms)/\* JJP_SERVICIOS_PARQUE_DIRECTOS:.*?^\}\);\r?\n",index)
    if not marker:raise ValueError("No se identificó el envoltorio previo")
    pairs=dict(re.findall(r"'([^']+\.js)'\s*=>\s*'([^']+-parque-directo-\d+-\d+\.js)'",marker.group()))
    if len(pairs)!=4 or any(v not in files for v in pairs.values()):raise ValueError("Activos Parque no encontrados")
    by={}
    for k,v in pairs.items():
        for role in ("app","graph","servicios-capillas-directos","dashboard-daily-calendar"):
            if v.startswith(role+"-parque-directo-"):by[role]=(k,v)
    if len(by)!=4:raise ValueError("Activos ambiguos")
    return marker.group(),by
def comparison_asset(inp):
    s=read(inp/"index.php")
    names=set(re.findall(r"dashboard-marketing-comparativas-\d+-\d+\.js",s))
    if len(names)!=1:raise ValueError("Comparativas activa no identificada")
    return names.pop()
def contract_api(inp):
    name=comparison_asset(inp)
    asset=read(inp/name)
    apis=set(re.findall(r"comparativa-contratos-\d+-\d+\.php",asset))
    if len(apis)!=1:raise ValueError("API contractual no identificada")
    return apis.pop()
def inventory(inp):
    files={p.strip().removeprefix("./") for p in read(inp/"lista.txt").splitlines()}
    index=read(inp/"index.php")
    _,by=extract_index(index,files)
    direct=read(inp/DIRECT)
    role_refs=re.findall(r'\bsrc\s*=\s*["\'](?:https://portal\.juanpablo\.com\.mx/dashboard/|/dashboard/|\./)?(dashboard-role-access(?:-[a-zA-Z0-9_-]+)?\.js)(?:\?[^"\']*)?["\']',direct)
    if len(role_refs)!=1 or role_refs[0] not in files:raise ValueError("Referencia de permisos no única")
    auth_refs=re.findall(r'\bsrc\s*=\s*["\'](?:https://portal\.juanpablo\.com\.mx/dashboard/|/dashboard/|\./)?(auth(?:-[a-zA-Z0-9_-]+)?\.js)(?:\?[^"\']*)?["\']',direct)
    if len(auth_refs)!=1 or auth_refs[0] not in files:raise ValueError("Referencia de autenticación no única")
    return by,role_refs[0],auth_refs[0]
def replace_src(s,old,new,tag):
    pattern=r'(<script\b[^>]*\bsrc\s*=\s*["\'](?:https://portal\.juanpablo\.com\.mx/dashboard/|/dashboard/|\./)?)'+re.escape(old)+r'(?:\?[^"\']*)?(["\'])'
    updated,n=re.subn(pattern,lambda m:m[1]+new+"?v="+tag+m[2],s,flags=re.I)
    if n!=1:raise ValueError("Referencia ambigua/ausente "+old)
    return updated
def guard_auth(auth,name=""):
    return "require_once __DIR__"+(".'/../"+auth+"';" if name==HELPER else ".'/"+auth+"';")
def patch_finance(s,auth,area):
    old="if(!portal_user_can_tool('dashboard')){http_response_code(403);exit('Acceso no autorizado.');}"
    if s.count(old)!=1 or "if(!$admin)" not in s:
        raise ValueError("Guardia financiera productiva no coincide "+area)
    return once(s,old,guard_auth(auth)+"\njjp_dashboard_require_area('"+area+"');")
def patch_api(s,auth):
    a=s.index("$ctx=portal_authorization_context();")
    b=s.index("if(!$allowed['comercial']&&!$allowed['marketing'])",a)
    end=s.index("}",b)+1
    old=s[a:end]
    for x in ("gabriel.guerra@juanpablo.com.mx","BI_COMERCIAL_LECTURA","BI_MARKETING_LECTURA"):
        if x not in old:raise ValueError("Guardia comercial/marketing distinta")
    new=guard_auth(auth)+"""
$jjpPerfil=jjp_dashboard_require_profile();
$allowed=['comercial'=>jjp_dashboard_can($jjpPerfil,'ventas'),'marketing'=>jjp_dashboard_can($jjpPerfil,'marketing')];
if(!$allowed['comercial']&&!$allowed['marketing']){http_response_code(403);exit('Acceso restringido.');}
"""
    return once(s,old,new)
def patch_contract(s,auth):
    a=s.index("$ctx=portal_authorization_context();")
    b=s.index("header('Content-Type:",a)
    old=s[a:b]
    if "BI_COMERCIAL_LECTURA" not in old or "gabriel.guerra@juanpablo.com.mx" not in old:raise ValueError("Guardia contratos distinta")
    return once(s,old,guard_auth(auth)+"\njjp_dashboard_require_area('ventas');\n")
def patch_helper(s,auth):
    start=s.index("function vpPuedeLeerVentas():bool{")
    end=s.index("\n}",start)+2
    if "vpVentasPermitidas" not in s[start:end]:raise ValueError("Guardia de Ventas distinta")
    block="function vpPuedeLeerVentas():bool{\n    "+guard_auth(auth,HELPER)+"\n    return jjp_dashboard_can(jjp_dashboard_require_profile(),'ventas');\n}"
    return once(s,s[start:end],block)
def patch_graph(s,api,lists):
    # Existing role-gating rewrite keeps actual Excel sales/finance expressions.
    s=rewrite_reader(s)
    s=once(s,'if (perfil === "Direccion") await probarConexionSharePoint();','// Sin enumeración de sitios con permisos delegados.')
    s=once(s,'const listas = perfil === "Direccion" ? await obtenerListasSharePoint() : [];','const listas = [];')
    # Graph calls by the approved reader are closed over the six authorized lists.
    # No browser Graph token; no arbitrary endpoint/filter passthrough.
    table={k:v["site"] for k,v in lists.items()}
    graph_proxy=f'''async function graphGet(endpoint) {{
  const approved = {json.dumps(table,separators=(",",":"))};
  const path = new URL(endpoint, "https://graph.microsoft.com/v1.0/");
  if (path.origin !== "https://graph.microsoft.com") throw new Error("Ruta Graph no autorizada");
  const match = decodeURIComponent(path.pathname).match(/^\\/(?:v1\\.0\\/)?sites\\/([^/]+)\\/lists\\/([0-9a-f-]+)\\/items$/i);
  if (!match || approved[match[2].toLowerCase()] !== match[1]) throw new Error("Lista Graph no autorizada");
  const filter = path.searchParams.get("$filter") || "";
  const months = filter ? filter.split(" or ").map(part => {{
    const m = part.match(/^fields\\/Mes eq '([A-Z0-9-]+)'$/);
    if (!m) throw new Error("Filtro de mes no autorizado");
    return m[1];
  }}) : [];
  const q = new URLSearchParams({{lista:match[2].toLowerCase(),meses:months.join(",")}});
  try {{
    const response = await fetch("{api}?"+q, {{ credentials:"same-origin",cache:"no-store",headers:{{Accept:"application/json"}} }});
    if (!response.ok) throw new Error("Graph error "+response.status+": fuente no disponible");
    const data=await response.json();
    if(!Array.isArray(data.value))throw new Error("Fuente no validada");
    return data;
  }} catch(error) {{ if(window.dashboardAccess)window.dashboardAccess.graphError=error; throw error; }}
}}
'''
    s=once(s,func(s,"graphGet"),graph_proxy)
    s=once(s,func(s,"obtenerSiteIdSharePoint"),f'async function obtenerSiteIdSharePoint() {{ return "{CENTER}"; }}\n')
    # Direct Marketing Excel only, with deduplicated calls. The original production
    # renderer remains in place. When unavailable, don't silently fall back to BI.
    mreader='''let jjpMarketingLectura = null;
let jjpMarketingMomento = 0;
async function jjpMarketingExcel() {
  if (!window.dashboardAccess?.permissions?.marketing) return null;
  if(jjpMarketingLectura && Date.now()-jjpMarketingMomento<20000) return jjpMarketingLectura;
  jjpMarketingMomento=Date.now();
  jjpMarketingLectura=(async()=>{
    const r=await fetch("datos-excel-unificado-20261211-v1.php?area=marketing&modo=datos",{credentials:"same-origin",cache:"no-store",headers:{Accept:"application/json"}});
    if(!r.ok)throw new Error("Marketing Excel HTTP "+r.status);
    const d=await r.json();
    if(d?.ok!==true||d.fuente!=="EXCEL_UNIFICADO_MARKETING"||d.biMarketing!==false||
       !["marketing","marketingMedios","marketingRedes","incidencias"].every(k=>Array.isArray(d[k]))||!d.marketing.length||!Object.keys(d.archivos||{}).length)
      throw new Error("Marketing Excel sin validación");
    window.marketingExcelQA={estado:"VALIDADO",incidencias:d.incidencias,archivos:d.archivos};
    return d;
  })();
  try{return await jjpMarketingLectura;}catch(error){jjpMarketingLectura=null;throw error;}
}
'''
    for i,(fn,key) in enumerate([("obtenerMarketingSharePoint","marketing"),("obtenerMarketingMediosSharePoint","marketingMedios"),("obtenerMarketingRedesSharePoint","marketingRedes")]):
        s=once(s,func(s,fn),(mreader if i==0 else "")+f'async function {fn}() {{ const d=await jjpMarketingExcel(); return d?d.{key}:[]; }}\n')
    return s
def patch_roles(s):
    s=rewrite_roles(s)
    s=once(s,'      agendaCapillasOperaciones: "servicios",',
        '      agendaCapillasOperaciones: "servicios",\n      agendaOperacionesCompleta: "servicios",')
    s=once(s,"const role = obtenerRolAutorizado(claims);",'''const servidor = window.JJP_DASHBOARD_SERVER_PROFILE;
    const oid = String(claims.oid || account?.localAccountId || "").toLowerCase();
    // Same authenticated identity as the PHP Portal session; stale client claims
    // cannot change the server's role. Legacy/QAs keep the original token logic.
    const role = servidor
      ? (oid && oid === String(servidor.oid).toLowerCase() && ROLE_PRIORITY.includes(servidor.role) ? servidor.role : null)
      : obtenerRolAutorizado(claims);''')
    s=s.replace("Microsoft 365 rechazó el acceso a una o más listas de SharePoint. Revisa los permisos asignados a este perfil.","El servidor no pudo validar o leer una fuente autorizada. Contacta a Sistemas.")
    return s
def patch_auth(s):
    # The PHP Portal session already authenticated the user and checked the
    # current assigned Entra role. Avoid duplicate MSAL login/Sites.Read.All.
    init='''async function inicializarAuth() {
  const verified = window.JJP_DASHBOARD_SERVER_PROFILE;
  if (!verified?.oid || !verified?.role) { mostrarLogin(); return; }
  const username = String(window.PORTAL_USER_EMAIL || "");
  currentAccount = {localAccountId:verified.oid,username,idTokenClaims:{oid:verified.oid}};
  mostrarDashboard();
  setAuthStatus("Sesión del Portal validada.");
  actualizarEstadoLogin("Sesión del Portal validada.");
  mostrarUsuario(username);
  const authorized = typeof window.configurarAccesoDashboardDesdeCuenta === "function" &&
    window.configurarAccesoDashboardDesdeCuenta(currentAccount,currentAccount.idTokenClaims);
  configurarBotonesAuth();
  if (!authorized) return;
  if (window.dashboardCacheReady?.then) await window.dashboardCacheReady;
  if (typeof window.actualizarDatosDashboard === "function")
    await window.actualizarDatosDashboard({mensaje:"Actualizando fuentes autorizadas...",modoCarga:window.cacheCargadoDashboard?"incremental":"completa"});
}
'''
    s=once(s,func(s,"inicializarAuth"),init)
    s=once(s,func(s,"loginMicrosoft"),'''async function loginMicrosoft() { window.location.reload(); }
''')
    s=once(s,func(s,"logoutMicrosoft"),'''async function logoutMicrosoft() { window.location.assign("/logout.php"); }
''')
    s=once(s,func(s,"obtenerAccessToken"),'''async function obtenerAccessToken() { throw new Error("La lectura del Dashboard se realiza mediante el servidor."); }
''')
    return s
def patch_app(s):
    pat=r"(?m)^const DASHBOARD_CACHE_VERSION = (\d+);"
    if len(re.findall(pat,s))!=1:raise ValueError("Cache version ambiguous")
    s=re.sub(pat,lambda m:"const DASHBOARD_CACHE_VERSION = "+str(int(m[1])+1)+";",s,count=1)
    old='return `${DASHBOARD_CACHE_KEY_BASE}:v${DASHBOARD_CACHE_VERSION}:${usuario}`;'
    if s.count(old)!=1:raise ValueError("Cache key contract unexpected")
    return once(s,old,'return `${DASHBOARD_CACHE_KEY_BASE}:v${DASHBOARD_CACHE_VERSION}:${usuario}:${window.JJP_DASHBOARD_SERVER_PROFILE?.role || "legacy"}`;')
def build(inp,out,tag,proof_hash):
    if not re.fullmatch(r"\d+-\d+",tag):raise ValueError("tag")
    if not re.fullmatch(r"[0-9a-f]{64}",proof_hash):raise ValueError("proof hash")
    if out.exists() and any(out.iterdir()):raise ValueError("Release path not empty")
    out.mkdir(exist_ok=True,parents=True)
    by,role_old,auth_old=inventory(inp)
    auth=f"dashboard-perfiles-authorization-{tag}.php"
    lists=f"dashboard-perfiles-listas-{tag}.php"
    api=f"dashboard-perfiles-datos-{tag}.php"
    newdirect=f"dashboard-perfiles-vigente-{tag}.php"
    preflight=f"dashboard-perfiles-preflight-{tag}.php"
    graph_old=read(inp/by["graph"][1]); app_old=read(inp/by["app"][1])
    helper=read(inp/by["servicios-capillas-directos"][1])
    mapping=sources(graph_old,helper)
    # The actual source and documented current deployment must agree.
    assert len(mapping)==6 and len(mapping[CAP]["fields"])>=12 and len(mapping[PAR]["fields"])>=10
    if "JJPVentasQaV5.load()" not in graph_old:raise ValueError("Ventas Excel vigente no reconocido")
    write(out/auth,read(ROOT/"dashboard-authorization.php"))
    write(out/lists,once(read(ROOT/"dashboard-listas.php"),"__SOURCES__",php_literal(mapping)))
    for p,name in [("endpoint.template.php",api),("preflight.template.php",preflight)]:
        s=read(ROOT/p).replace("__AUTH__",auth).replace("__LISTS__",lists)
        if p.startswith("preflight"):
            s=s.replace("__PROOF_HASH__",proof_hash).replace("__EXPIRES__",str(int(time.time())+1200)).replace("__TAG__",tag)
        write(out/name,s)
    write(out/f"graph-perfiles-{tag}.js",patch_agenda_graph(patch_graph(graph_old,api,mapping)))
    write(out/f"app-perfiles-{tag}.js",patch_agenda_app(patch_app(app_old)))
    write(out/f"servicios-capillas-directos-perfiles-{tag}.js",patch_agenda_helper(helper))
    write(out/f"dashboard-daily-calendar-perfiles-{tag}.js",patch_calendario(read(inp/by["dashboard-daily-calendar"][1])))
    write(out/f"dashboard-role-access-perfiles-{tag}.js",patch_roles(read(inp/role_old)))
    write(out/f"auth-perfiles-{tag}.js",patch_auth(read(inp/auth_old)))
    direct=read(inp/DIRECT)
    old="if (!vpPuedeLeerVentas()) {http_response_code(403); exit('Acceso no autorizado a Ventas.');}"
    if direct.count(old)!=1:raise ValueError("Guardia vista vigente no reconocida")
    direct=once(direct,old,"if(PHP_SAPI!=='cli' && realpath((string)($_SERVER['SCRIPT_FILENAME']??''))===__FILE__){http_response_code(404);exit;}\n"+guard_auth(auth)+"\n$jjpPerfil=jjp_dashboard_require_profile();")
    # This direct entry is used by the router for every role. Version the four
    # operational assets together with role and session scripts.
    replacements={by["graph"][0]:f"graph-perfiles-{tag}.js",by["app"][0]:f"app-perfiles-{tag}.js",
      by["servicios-capillas-directos"][0]:f"servicios-capillas-directos-perfiles-{tag}.js",
      by["dashboard-daily-calendar"][0]:f"dashboard-daily-calendar-perfiles-{tag}.js",role_old:f"dashboard-role-access-perfiles-{tag}.js",auth_old:f"auth-perfiles-{tag}.js"}
    for old,new in replacements.items(): direct=replace_src(direct,old,new,tag)
    # Inject the server profile before *any* app script; role-aware cache key is
    # computed at script evaluation time. JSON_HEX flags protect the inline script.
    add='<script>window.JJP_DASHBOARD_SERVER_PROFILE=<?=json_encode(["role"=>$jjpPerfil,"oid"=>(string)(portal_user()["id"]??"")],JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT)?>;</script>\n'
    if len(re.findall(r"<script\b",direct,re.I))<1:raise ValueError("No scripts")
    pos=re.search(r"<script\b",direct,re.I).start()
    direct=direct[:pos]+add+direct[pos:]
    write(out/newdirect,direct)
    index=read(inp/"index.php")
    prior,_=extract_index(index,{p.strip().removeprefix("./") for p in read(inp/"lista.txt").splitlines()})
    # Keep the old output callback for explicit legacy route only. The newly
    # versioned template has its own exact script references; no runtime guessing.
    index=once(index,prior,"/* JJP_LECTURA_HOMOLOGADA_PERFILES: Parque versionado dentro de la vista vigente. */\n")
    index=once(index,"if(!portal_user_can_tool('dashboard')){http_response_code(403);exit('Sin permiso para consultar el Dashboard.');}",
               guard_auth(auth)+"\n$jjpPerfil=jjp_dashboard_require_profile();")
    index=once(index,"if(vpPuedeLeerVentas()&&($_GET['historico']??'')!=='1'){","if(($_GET['historico']??'')!=='1'||!jjp_dashboard_can($jjpPerfil,'ventas')){")
    index=once(index,"require __DIR__.'/"+DIRECT+"';","require __DIR__.'/"+newdirect+"';")
    write(out/"index.php",index)
    for name,area in FINANCES.items():write(out/name,patch_finance(read(inp/name),auth,area))
    write(out/API,patch_api(read(inp/API),auth))
    contract=contract_api(inp)
    write(out/contract,patch_contract(read(inp/contract),auth))
    write(out/HELPER,patch_helper(read(inp/HELPER),auth))
    meta={"versioned":[auth,lists,api,newdirect,f"graph-perfiles-{tag}.js",f"app-perfiles-{tag}.js",f"dashboard-role-access-perfiles-{tag}.js",f"auth-perfiles-{tag}.js",f"servicios-capillas-directos-perfiles-{tag}.js",f"dashboard-daily-calendar-perfiles-{tag}.js"],"preflight":preflight,"replace":[*FINANCES,API,contract,HELPER,"index.php"],"role_old":role_old}
    write(out/"release.json",json.dumps(meta))
    print("OK: fuentes, perfiles, entrada, y guardias validadas (estructura).")
if __name__=="__main__":
    if sys.argv[1]=="inventory":
        by,role,auth=inventory(Path(sys.argv[2]))
        print("\n".join([x[1] for x in by.values()]+[role,auth,comparison_asset(Path(sys.argv[2]))]))
    elif sys.argv[1]=="contract":
        print(contract_api(Path(sys.argv[2])))
    elif sys.argv[1]=="build":
        build(Path(sys.argv[2]),Path(sys.argv[3]),sys.argv[4],sys.argv[5])
    else:raise SystemExit("Modo inválido")
