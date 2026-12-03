#!/usr/bin/env python3
"""Versioned, fail-closed release of Capillas monthly reconciliation.

Apply only the audited diff to the CURRENT, already deployed JavaScript assets.
Keep all current unrelated production edits and old assets. Switch index only
after uploading and verifying new assets. This program does NOT connect to FTP.
"""
from pathlib import Path
import hashlib
import difflib
import subprocess
import shutil
import re
import sys

ROOT=Path(__file__).resolve().parents[1]
SOURCE="cpanel-preview-20261105/dashboard-egresos-preview"
BASE="69f09ccb08d96db7be00ac8e0bf38936b65db163"
OLD_FILES={
    "app.js":"app-agenda-especiales-20261126-v2.js",
    "graph.js":"graph-agenda-especiales-20261126-v2.js",
}
NEW_FILES={
    "app.js":"app-servicios-capillas-mensual-20261203-v1.js",
    "graph.js":"graph-servicios-capillas-mensual-20261203-v1.js",
}
NEW_HELPER="servicios-capillas-directos-20261203-v1.js"
VERSION="20261203-capillas-directas-v1"

def baseline(name):
    return subprocess.check_output(["git","show",BASE+":"+SOURCE+"/"+name],cwd=ROOT,text=True)

def patch_contents(name,live,out):
    old=baseline(name)
    revised=(ROOT/SOURCE/name).read_text(encoding="utf-8")
    unified="".join(difflib.unified_diff(old.splitlines(keepends=True),
        revised.splitlines(keepends=True),fromfile=name,tofile=name,n=2))
    if not unified:
        raise RuntimeError(name+": no differences, refusing")
    (out/name).write_text(live,encoding="utf-8")
    patchfile=out/(name+".diff")
    patchfile.write_text(unified,encoding="utf-8")
    result=subprocess.run(["patch","--batch","--fuzz=0","--forward",
        "-p0","-i",str(patchfile.resolve())],
        cwd=out,text=True,capture_output=True)
    print(name,"patch result:",result.stdout,result.stderr,flush=True)
    if result.returncode:
        raise RuntimeError(name+": production differs from approved patch context; NOT deploying")
    patchfile.unlink()
    patched=(out/name).read_text(encoding="utf-8")
    if patched==live:
        raise RuntimeError(name+": patch produced no change")
    return patched

def build(inp,out):
    if out.exists() and any(out.iterdir()):
        raise RuntimeError("Output must be empty")
    out.mkdir(parents=True,exist_ok=True)
    old_index=(inp/"index.php").read_text(encoding="utf-8")
    if "20261126-especiales-v2" not in old_index:
        raise RuntimeError("Production index differs from last known safe version")
    index=old_index
    for name, deployed in OLD_FILES.items():
        original=(inp/deployed).read_text(encoding="utf-8")
        if len(original)<20000:
            raise RuntimeError("Unexpected short live asset "+name)
        updated=patch_contents(name,original,out)
        if name=="app.js":
            required=["window.JJPCapillasDirecto.fusionar",
                "serviciosCapillasDirectosVerificados",
                "capillasConfiables",
                "mostrarEstado(state, mes)"]
        else:
            required=["serviciosCapillasMensuales: agendaCapillasOperaciones.serviciosMensuales",
                "window.JJPCapillasDirecto.transformar(item, hoy)",
                "obtenerAgendaCapillasOperacionesSeguro"]
        for marker in required:
            if marker not in updated:
                raise RuntimeError(name+": missing expected reconciliation marker "+marker)
        target=NEW_FILES[name]
        (out/target).write_text(updated,encoding="utf-8")
        (out/name).unlink()
        pattern=re.compile(r'((?:src)\s*=\s*["\'])'+re.escape(deployed)
            +r'\?v=[^"\']+(["\'])',re.I)
        index,count=pattern.subn(lambda m:m.group(1)+target+"?v="+VERSION+m.group(2),index)
        if count!=1:
            raise RuntimeError("index.php: expected exactly one include "+deployed+", found "+str(count))
    helper=(ROOT/SOURCE/"servicios-capillas-directos.js").read_text(encoding="utf-8")
    if "JJPCapillasDirecto" not in helper:
        raise RuntimeError("Invalid helper")
    (out/NEW_HELPER).write_text(helper,encoding="utf-8")
    graph_include=re.compile(r'(?=<script\s+src=["\']'+re.escape(NEW_FILES["graph.js"])+r'\?)',re.I)
    index,count=graph_include.subn('<script src="'+NEW_HELPER+'?v='+VERSION+'"></script>\n',index)
    if count!=1:
        raise RuntimeError("index.php: cannot inject helper before Graph")
    if index.count(NEW_HELPER)!=1:
        raise RuntimeError("index.php: duplicate helper")
    (out/"index.php").write_text(index,encoding="utf-8")
    with (out/"manifest.sha256").open("w",encoding="utf-8") as fd:
        for file in sorted(out.iterdir()):
            if file.name=="manifest.sha256":continue
            digest=hashlib.sha256(file.read_bytes()).hexdigest()
            fd.write(digest+"  "+file.name+"\n")
    print("Release prepared with "+str(len(NEW_FILES)+1)+" versioned assets and index switch.",flush=True)

if __name__=="__main__":
    if len(sys.argv)!=3:raise SystemExit("usage: patch_live_capillas_mensual.py originals release")
    build(Path(sys.argv[1]),Path(sys.argv[2]))
