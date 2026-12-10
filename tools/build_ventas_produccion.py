#!/usr/bin/env python3
"""Build a guarded, versioned production cut from the exact live dashboard/QA.
Never writes input files. Rollback is the original index; historical BI is retained.
"""
from pathlib import Path
import hashlib
import re
import sys
import build_ventas_qa_v5 as qa
from quitar_banner_ventas_produccion import remove_banner

ROOT=Path(__file__).resolve().parents[1]
REL=ROOT/"release"/"ventas-produccion"
VERSION="20261210-ventas-excel-prod-v1"
DIRECT="ventas-dashboard-directo-20261210.php"
LEGACY="index-ventas-legado-20261210.php"
HELPER="ventas-prod-acceso-20261210.php"
API26="ventas-excel-prod-20261210.php"
APIAN="ventas-anuales-prod-20261210.php"
NAMES={k:v.replace("ventas-qa-v5","ventas-excel-prod-20261210") for k,v in qa.NAMES.items() if k!="index"}
NAMES["index"]=DIRECT
def put(out,name,s):
    (out/name).write_text(s,encoding="utf-8")
def read(p): return p.read_text(encoding="utf-8")
def one(s,a,b):return qa.once(s,a,b)
def common():
    return '''<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/includes/bootstrap.php';
require_once dirname(__DIR__).'/includes/portal-access.php';
portal_require_authentication();
require_once __DIR__.'/ventas-qa-private/'''+HELPER+'''';
if(!vpPuedeLeerVentas()){http_response_code(403);exit('Acceso no autorizado a Ventas.');}
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow');
if(($_SERVER['REQUEST_METHOD']??'GET')!=='GET'){http_response_code(405);exit('{"error":"METODO_NO_PERMITIDO"}');}
session_write_close();
$mode=(string)($_GET['modo']??'');
if(!in_array($mode,['manifest','detalle'],true)){http_response_code(400);exit('{"error":"MODO_INVALIDO"}');}
'''
def build(inp,out):
    if out.exists() and any(out.iterdir()):raise RuntimeError("Output not empty")
    out.mkdir(parents=True,exist_ok=True)
    # Verify QA V5 corresponds exactly to current production inputs and tested code.
    q=out/"qa-verified"
    qa.build(inp,q)
    for k,name in qa.NAMES.items():
        if (q/name).read_bytes()!=(inp/name).read_bytes():
            raise RuntimeError("QA/current live drift: "+name)
    old=read(inp/"index.php")
    if "portal_user_can_tool('dashboard')" not in old or "portal_require_authentication();" not in old:
        raise RuntimeError("Original production authorization not confirmed")
    (out/LEGACY).write_bytes((inp/"index.php").read_bytes())
    p=read(q/qa.NAMES["index"])
    p=one(p,'''if (strtolower(trim((string) (portal_user()['email'] ?? ''))) !== 'gabriel.guerra@juanpablo.com.mx'
    || !portal_user_can_tool('dashboard')) {http_response_code(403); exit('QA restringida.');}
if (empty($_SESSION['ventas_excel_qa_csrf'])) $_SESSION['ventas_excel_qa_csrf']=bin2hex(random_bytes(24));''',
        '''require_once __DIR__.'/ventas-qa-private/'''+HELPER+'''';
if (!vpPuedeLeerVentas()) {http_response_code(403); exit('Acceso no autorizado a Ventas.');}''')
    p=one(p,'<title>QA V5 Ventas Excel | Dashboard de Dirección</title>','<title>Dashboard de Dirección | Portal Interno JdJP</title>')
    p=one(p,'<div style="padding:12px 20px;border:1px solid #b68c31;background:#fff8e3;color:#593f16">','<div style="padding:10px 20px;border-bottom:1px solid #d8e2de;color:inherit;font-size:13px">')
    p=one(p,'QA V5 · Ventas Excel multianual · Producción intacta','Ventas · Excel originales · 2026 en adelante')
    p=one(p,'<p id="ventasQaV5Estado">Validando Excel...</p>', '<p id="ventasQaV5Estado">Validando Excel...</p><?php if (($cronEstado=vpEstadoCronVentas())!==\'\'): ?><p><?=htmlspecialchars($cronEstado,ENT_QUOTES,\'UTF-8\')?></p><?php endif; ?>')
    p=one(p,'  <button id="ventasQaV5Revalidar" type="button">Revalidar Excel 2026 / Graph</button>\n  <a href="./">Regresar a producción</a>','  <a href="./?historico=1">Consultar detalle anterior a 2026 (fuente histórica BI)</a>')
    p=one(p,'<script>window.VENTAS_QA_CSRF=<?=json_encode($_SESSION[\'ventas_excel_qa_csrf\'],JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT)?>;</script>\n','')
    for k in ("app","graph","yoy","reader"):
        p=one(p,qa.NAMES[k]+"?v="+qa.VERSION,NAMES[k]+"?v="+VERSION)
    p=remove_banner(p.encode("utf-8")).decode("utf-8")
    put(out,DIRECT,p)
    app=read(q/qa.NAMES["app"])
    app=app.replace("dashboardVentasDirectasQaV5","dashboardVentasExcelProduccion20261210")
    # Existing viewed notification flags must not be reset by a sales release.
    liveapp=read(inp/qa.LIVE["app"])
    for n in ("DASHBOARD_ALERTAS_VISTAS_KEY","DASHBOARD_ALERTAS_CONOCIDAS_KEY"):
        pat=r'^const '+n+r' = "[^"]+";'
        originals=re.findall(pat,liveapp,re.M)
        if len(originals)!=1:raise RuntimeError("Missing alert key "+n)
        app=qa.match_once(app,pat,originals[0])
    put(out,NAMES["app"],app)
    graph=read(q/qa.NAMES["graph"])
    graph=one(graph,"// QA: no se consulta la lista BI_Ventas.",
        '''// Compatibilidad con el cargador vigente de perfiles restringidos.
async function obtenerVentasSharePoint(mesesFiltro = []) {
  return window.JJPVentasQaV5.load();
}''')
    if "CONFIG.sharepoint.lists.ventas.listId" in graph:raise RuntimeError("BI source reintroduced")
    put(out,NAMES["graph"],graph)
    put(out,NAMES["yoy"],read(q/qa.NAMES["yoy"]))
    reader=read(q/qa.NAMES["reader"])
    reader=one(reader,'const base=y===2026?"ventas-excel.php":"ejercicios-anuales-qa.php";','const base=y===2026?"'+API26+'":"'+APIAN+'";')
    a=reader.index("  async function revalidate() {")
    b=reader.index("  root.JJPVentasQaV5=",a)
    reader=reader[:a]+reader[b:]
    reader=one(reader,",status,revalidate,validateDetail",",status,validateDetail")
    reader=one(reader,'    document.getElementById("ventasQaV5Revalidar")?.addEventListener("click",revalidate);status();','    status();')
    if "method:\"POST\"" in reader or "VENTAS_QA_CSRF" in reader:raise RuntimeError("Unexpected write mode")
    put(out,NAMES["reader"],reader)
    # Read-only endpoint uses the *live tested* 2026 validation and output tail.
    endpoint=read(inp/"ventas-excel.php")
    anchor="$state=hsRead('ventas_estado.json');"
    if endpoint.count(anchor)!=1 or "'referencia2025MesCompleto'" not in endpoint or "'noSumarContratos'=>true" not in endpoint:
        raise RuntimeError("QA endpoint contract not confirmed")
    tail=endpoint[endpoint.index(anchor):]
    pre=common()+'''$month=(string)($_GET['mes']??'');
if($mode==='detalle'&&!preg_match('/^2026-(0[1-9]|1[0-2])$/D',$month)){
    http_response_code(400);exit('{"error":"MES_INVALIDO"}');
}
require_once __DIR__.'/ventas-qa-private/ventas_engine.php';
'''
    put(out,API26,pre+tail)
    put(out,APIAN,common()+'''require_once __DIR__.'/ventas-qa-private/ventas_engine.php';
require_once __DIR__.'/ventas-qa-private/ejercicios-anuales/motor-ejercicios.php';
try{
    if($mode==='manifest'){
        $y=(string)($_GET['anio']??'');
        if(!preg_match('/^20\\d{2}$/D',$y))throw new InvalidArgumentException('EJERCICIO_INVALIDO');
        $result=jaManifest((int)$y);
    }else{
        $result=jaDetail((string)($_GET['mes']??''));
    }
    echo json_encode($result,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
}catch(InvalidArgumentException $e){http_response_code(400);echo '{"error":"PARAMETRO_INVALIDO"}';}
catch(Throwable $e){http_response_code(409);echo '{"error":"ORIGEN_O_SNAPSHOT_NO_VALIDADO"}';}
''')
    put(out,HELPER,read(REL/"ventas-acceso.php"))
    router='''<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/includes/bootstrap.php';
require_once dirname(__DIR__).'/includes/portal-access.php';
portal_require_authentication();
if(!portal_user_can_tool('dashboard')){http_response_code(403);exit('Sin permiso para consultar el Dashboard.');}
header('Cache-Control: private, no-store, max-age=0');
header('X-Robots-Tag: noindex, nofollow');
require_once __DIR__.'/ventas-qa-private/'''+HELPER+'''';
if(vpPuedeLeerVentas()&&($_GET['historico']??'')!=='1'){
    require __DIR__.'/'''+DIRECT+'''';
    exit;
}
if(($_GET['historico']??'')==='1'){
    ob_start(static function(string $html):string {
        $note='<div style="padding:10px 20px;border-bottom:1px solid #d8e2de;font-size:13px"><strong>Fuente histórica BI (sin conciliación completa con los Excel originales).</strong> Selecciona 2025 o un ejercicio anterior. <a href="./">Volver al Dashboard vigente</a></div>';
        return str_replace('<body class="dashboard-portal-page">','<body class="dashboard-portal-page">'.$note,$html);
    });
}
require __DIR__.'/'''+LEGACY+'''';
'''
    put(out,"index.php",router)
    files=[p for p in out.iterdir() if p.is_file()]
    put(out,"manifest.sha256","".join(hashlib.sha256(p.read_bytes()).hexdigest()+"  "+p.name+"\n" for p in sorted(files)))
    print("Release prepared: tested QA assets, legacy preserved, read-only role gates; no live write.")
if __name__=="__main__":
    build(Path(sys.argv[1]),Path(sys.argv[2]))
