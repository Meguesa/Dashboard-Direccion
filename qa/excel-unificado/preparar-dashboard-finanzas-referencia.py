#!/usr/bin/env python3
"""Build the isolated finance preview from a byte-verified release, not from a new FTPS download."""
import base64,hashlib,re,sys
from pathlib import Path
def digest(p):return hashlib.sha256(p.read_bytes()).hexdigest()
def exact(s,a,b):
    if s.count(a)!=1:raise RuntimeError("Unexpected reference structure")
    return s.replace(a,b,1)
def main():
    src=Path(sys.argv[1]);out=Path(sys.argv[2]);tag=sys.argv[3];root=Path(__file__).resolve().parent
    if not re.fullmatch(r"\d+-\d+",tag):raise RuntimeError("Bad tag")
    idx=src/"index.php";app=src/"app-modalidad-ventas-capillas-20261210-v1.js";css=src/"styles-modalidad-ventas-capillas-20261210-v1.css"
    hashes={idx:"572c6bbdce98de648a4b22af00693f4f81e84efc62288ebbdd721ec98f357510",app:"49bc8c0dbb7d2da8602e002021bbd8c746cdaee91a9c235a4fa927a89e981213",css:"aeb65b8edba3d393eec30342e7b29f5affcc7a90d534224614edea11fed27567"}
    for file,expected in hashes.items():
        if digest(file)!=expected:raise RuntimeError("Release 10 Dec hash differs: "+file.name)
    html=idx.read_bytes().decode("utf-8")
    script=re.compile(r'(<script\b[^>]*?\bsrc\s*=\s*)(["\'])([^"\']+)\2',re.I|re.S)
    names=[]
    for m in script.finditer(html):
        local=re.fullmatch(r'([A-Za-z0-9][A-Za-z0-9_.-]*\.js)(?:\?[^"\']*)?',m[3])
        if local and local[1] not in names:names.append(local[1])
    required=['ingresos-historico.js','egresos-excel.js',app.name,'auth.js','dashboard-role-access.js','dashboard-annual-history.js']
    if not all(n in names for n in required) or len(names)>25:raise RuntimeError("Reference assets incomplete")
    page="dashboard-finanzas-unificado-qa-"+tag+".php"
    api="datos-finanzas-unificado-qa-"+tag+".php"
    guard=(root/"interfaz-finanzas-qa.guard.php.txt").read_text()
    guard=exact(guard,"__QV_ASSETS__","["+",".join("'"+n+"'" for n in names)+"]")
    guard=guard.replace("__QV_TAG__",tag)
    guard=exact(guard,"__QV_REFERENCE_INDEX__",hashes[idx])
    guard=exact(guard,"__QV_REFERENCE_APP__",hashes[app])
    guard=exact(guard,"__QV_MARKETING_READ__",base64.b64encode((root/"marketing-qa-lectura.js").read_bytes()).decode("ascii"))
    guard=exact(guard,"__QV_MARKETING_RENDER__",base64.b64encode((root/"marketing-qa-render.js").read_bytes()).decode("ascii"))
    guard=exact(guard,"__QV_COMMERCIAL_RECON__",base64.b64encode((root/"comercial-qa-conciliacion.js").read_bytes()).decode("ascii"))
    if re.search(r"__QV_[A-Z_]+__",guard):raise RuntimeError("Unresolved guard")
    html=exact(html,"declare(strict_types=1);","declare(strict_types=1);\n"+guard)
    # Keep original index and styles; all local JS is served by the auth-restricted
    # page with an exact allowlist, applying only finance/cache compatibility edits.
    def sub(m):
        local=re.fullmatch(r'([A-Za-z0-9][A-Za-z0-9_.-]*\.js)(?:\?[^"\']*)?',m[3])
        if not local:return m[0]
        return m[1]+m[2]+page+"?qa_asset="+local[1]+"&amp;v="+tag+m[2]
    html=script.sub(sub,html)
    for n in names:
        if html.count("?qa_asset="+n+"&amp;v=")!=1:raise RuntimeError("Asset reference missing or duplicate: "+n)
    html=exact(html,"<title>Dashboard de Dirección | Portal Interno JdJP</title>","<title>QA Finanzas · Dashboard de Dirección</title>")
    banner='<div role="status" style="padding:12px 24px;background:#fff3cd;color:#664d03;border-bottom:1px solid #dec991;font:14px system-ui"><strong>QA · Motor Excel unificado</strong> — Interfaz de referencia verificada del 10/12/2026. Ingresos, Egresos, metas de Cobranza y Marketing usan las cachés QA. Previsión, metas de Dirección y expedientes 2026 desde Excel; UI operativa independiente. Servicios y Parque sin cambios. <?= $qvSame ? "La huella del index y app coincide con la referencia." : "La huella del index o app vigente difiere: comparar visualmente antes de activar." ?> <a href="control-egresos-historicos-qa-20261211-48842344328-1.php">Conciliación</a>.</div><style>#ingresosExcelEstado,#egresosExcelEstado,#excelVersionGuardadaInfo{display:block!important}</style>'
    html=exact(html,'<body class="dashboard-portal-page">','<body class="dashboard-portal-page">'+banner)
    out.mkdir(parents=True,exist_ok=True)
    (out/page).write_bytes(html.encode("utf-8"))
    template=(root/"datos-finanzas-qa.template.php").read_text()
    (out/api).write_text(exact(template,"__MOTOR_HASH__",digest(root/"motor-excel.php")))
    (out/"rutas.txt").write_text(api+"\n"+page+"\n")
    print("Verified release and restricted QA page prepared; no live index download needed.")
if __name__=="__main__":main()
