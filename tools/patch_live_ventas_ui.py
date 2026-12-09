#!/usr/bin/env python3
"""Prepare ONLY the audited UI finance correction against exact live assets.
Never connects to the server. Refuses unexpected context, version or filenames.
"""
from pathlib import Path
import difflib
import hashlib
import re
import subprocess
import sys

ROOT=Path(__file__).resolve().parents[1]
BASE="9e58912b3829bc43f5483bda620062b6ab0001d9"
SOURCE="cpanel-preview-20261105/dashboard-egresos-preview"
VERSION="20261209-ventas-ui-v1"
ASSETS={
    "app.js":("app-servicios-capillas-mensual-20261203-v1.js","app-ventas-ui-20261209-v1.js"),
    "graph.js":("graph-servicios-capillas-mensual-20261203-v1.js","graph-ventas-ui-20261209-v1.js"),
    "servicios-capillas-directos.js":("servicios-capillas-directos-20261203-v3.js","servicios-capillas-directos-ventas-ui-20261209-v1.js"),
}

def baseline(name):
    return subprocess.check_output(["git","show",BASE+":"+SOURCE+"/"+name],cwd=ROOT,text=True)

def replace_once(text,old,new):
    if text.count(old)!=1:
        raise RuntimeError("Expected exactly one match: "+old)
    return text.replace(old,new,1)

def patch_asset(name,original,out):
    old=baseline(name)
    revised=(ROOT/SOURCE/name).read_text(encoding="utf-8")
    live=original.read_text(encoding="utf-8")
    if live==old:
        return revised
    if name=="servicios-capillas-directos.js":
        raise RuntimeError("Helper differs from last verified v3; do not deploy")
    diff="".join(difflib.unified_diff(old.splitlines(keepends=True),
        revised.splitlines(keepends=True),fromfile=name,tofile=name,n=3))
    if not diff:
        raise RuntimeError("No reviewed changes")
    (out/name).write_text(live,encoding="utf-8")
    patchfile=out/(name+".diff")
    patchfile.write_text(diff,encoding="utf-8")
    result=subprocess.run(["patch","--batch","--fuzz=0","--forward","-p0","-i",str(patchfile.resolve())],
        cwd=out,text=True,capture_output=True)
    if result.returncode:
        raise RuntimeError("Live asset differs from audited context: "+name)
    patched=(out/name).read_text(encoding="utf-8")
    patchfile.unlink()
    (out/name).unlink()
    if patched==live:
        raise RuntimeError("Empty patch")
    return patched

def build(original,out):
    if original.resolve()==out.resolve() or (out.exists() and any(out.iterdir())):
        raise RuntimeError("Output must be a separate empty directory")
    out.mkdir(parents=True,exist_ok=True)
    index=(original/"index.php").read_text(encoding="utf-8")
    if len(index)<20000:
        raise RuntimeError("Unexpected short index")
    for name,(old,new) in ASSETS.items():
        if len((original/old).read_bytes())<1000:
            raise RuntimeError("Unexpected short asset: "+old)
        patched=patch_asset(name,original/old,out)
        (out/new).write_text(patched,encoding="utf-8")
        pattern=re.compile(r'(\bsrc\s*=\s*["\'])(?:\./)?'+re.escape(old)+r'(?:\?[^"\']*)?(["\'])',re.I)
        index,n=pattern.subn(lambda m:m.group(1)+new+"?v="+VERSION+m.group(2),index)
        if n!=1:
            raise RuntimeError("Unexpected live include for "+old)
    if not (index.index(ASSETS["servicios-capillas-directos.js"][1]) <
            index.index(ASSETS["graph.js"][1]) <
            index.index(ASSETS["app.js"][1])):
        raise RuntimeError("Unexpected financial helper load order")
    index=replace_once(index,'<strong id="pageVentasUiTotal">$0.00</strong>',
                       '<strong id="pageVentasUiTotal">—</strong>')
    index=replace_once(index,'<strong id="pageVentasCumplimientoUi">0.0%</strong>',
                       '<strong id="pageVentasCumplimientoUi">—</strong>')
    (out/"index.php").write_text(index,encoding="utf-8")
    for p in sorted(out.iterdir()):
        print(hashlib.sha256(p.read_bytes()).hexdigest(),p.name)
    print("Prepared a versioned, fail-closed UI finance release; no server writes.")

if __name__=="__main__":
    if len(sys.argv)!=3:raise SystemExit("usage: patch_live_ventas_ui.py originals release")
    build(Path(sys.argv[1]),Path(sys.argv[2]))
