#!/usr/bin/env python3
"""Prepare a targeted, versioned comparison update from production assets.
Does not access FTP, overwrite production files, or alter finance calculations."""
from pathlib import Path
import argparse
import hashlib
import re
import subprocess

ROOT = Path(__file__).resolve().parents[1]
BASE = "1da762973c20b730077daeeb0e3de7922b371220"
SOURCE = "cpanel-preview-20261105/dashboard-egresos-preview/dashboard-yoy-comparison.js"
ORIGINAL = "dashboard-yoy-comparison.js"
NEW = "dashboard-yoy-comparison-capillas-20261203-v1.js"
VERSION = "20261203-yoy-capillas-local-v1"

def extract(text, start, end):
    if text.count(start) != 1 or text.count(end) != 1:
        raise RuntimeError("Non-unique anchor: " + start)
    a = text.index(start)
    b = text.index(end, a)
    return text[a:b]

def patch_js(live, base, candidate):
    changes = [
        ("  function pintarServiciosCapillas(periodo) {",
         "  // Comparativo exclusivo de Capillas:",
         "  function pintarBase("),
        ("  function calcularServiciosCapillas(anio, mes, diaFin) {",
         "  // Una fecha con zona (Graph ISO/UTC)",
         "  function esCapillasPrevision(item) {"),
    ]
    result = live
    for old_start, new_start, end in changes:
        old = extract(base, old_start, end)
        new = extract(candidate, new_start, end)
        if result.count(old) != 1:
            raise RuntimeError("Production comparison block differs from audited base: " + old_start)
        result = result.replace(old, new, 1)
    if result == live or "obtenerPeriodoComparacionCapillas" not in result:
        raise RuntimeError("Missing Capillas change")
    for marker in ["function pintarIngresos(", "function pintarVentas(", "function calcularIngresos(",
                   "function calcularVentas(", "function insertarBloqueServicios("]:
        if result.count(marker) != live.count(marker):
            raise RuntimeError("Unexpected financial/layout change: " + marker)
    return result

def patch_index(index, auth):
    if "20261203-capillas-contador-v2" not in index:
        raise RuntimeError("Expected the currently verified Capillas v2 index")
    if NEW in index:
        raise RuntimeError("Already deployed; do not blindly redeploy")
    # auth.js loads the old comparator dynamically only when its installer does
    # not already exist. Load the versioned asset synchronously after app.js,
    # before DOMContentLoaded, with the same script id; never edit auth.js.
    if "cargarComparativoInteranual" not in auth or 'typeof window.instalarComparativoInteranualDashboard === "function"' not in auth:
        raise RuntimeError("Unknown production comparison loader; refuse index switch")
    if 'DOMContentLoaded' not in auth:
        raise RuntimeError("Cannot establish safe load order")
    pattern = re.compile(r'<script\b[^>]*\bsrc\s*=\s*["\'](?:\./)?dashboard-yoy-comparison\.js(?:\?[^"\']*)?["\'][^>]*>\s*</script\s*>', re.I)
    matches = list(pattern.finditer(index))
    tag = '  <script id="dashboardYoyComparisonScript" src="'+NEW+'?v='+VERSION+'"></script>'
    if len(matches) > 1:
        raise RuntimeError("Unexpected duplicate comparator script tags")
    if len(matches) == 1:
        m = matches[0]
        result = index[:m.start()] + tag + index[m.end():]
    else:
        if len(re.findall(r'</body\s*>', index, re.I)) != 1:
            raise RuntimeError("Cannot establish safe index insertion point")
        result = re.sub(r'</body\s*>', lambda m: tag+"\n"+m.group(0), index, count=1, flags=re.I)
    if result.count(NEW) != 1:
        raise RuntimeError("New comparison must be loaded exactly once")
    # Ensure the new asset follows the app and precedes the closing body.
    if "app-servicios-capillas-mensual-20261203-v1.js" not in result:
        raise RuntimeError("Unknown app version")
    if result.index(NEW) < result.index("app-servicios-capillas-mensual-20261203-v1.js"):
        raise RuntimeError("New comparison would load before app")
    return result

def main(src, out):
    if src.resolve() == out.resolve() or (out.exists() and any(out.iterdir())):
        raise RuntimeError("Unsafe output folder")
    out.mkdir(parents=True, exist_ok=True)
    live = (src/ORIGINAL).read_text(encoding="utf-8")
    index = (src/"index.php").read_text(encoding="utf-8")
    auth = (src/"auth.js").read_text(encoding="utf-8")
    if min(len(live),len(index),len(auth)) < 2000:
        raise RuntimeError("Unexpected short production file")
    base = subprocess.check_output(["git","show",BASE+":"+SOURCE],cwd=ROOT,text=True)
    candidate = (ROOT/SOURCE).read_text(encoding="utf-8")
    patched = patch_js(live,base,candidate)
    # Prove that only the two intended functions/blocks changed.
    recovered = patched
    for old_start,new_start,end in [
        ("  function pintarServiciosCapillas(periodo) {","  // Comparativo exclusivo de Capillas:","  function pintarBase("),
        ("  function calcularServiciosCapillas(anio, mes, diaFin) {","  // Una fecha con zona (Graph ISO/UTC)","  function esCapillasPrevision(item) {"),
    ]:
        recovered = recovered.replace(extract(candidate,new_start,end),extract(base,old_start,end),1)
    if recovered != live:
        raise RuntimeError("Unrelated production changes detected")
    (out/NEW).write_text(patched,encoding="utf-8")
    (out/"index.php").write_text(patch_index(index,auth),encoding="utf-8")
    for file in (out/NEW,out/"index.php"):
        print(hashlib.sha256(file.read_bytes()).hexdigest(),file.name)
    print("Production comparison patch validated. Only Capillas blocks changed; existing finance and layout preserved.")

if __name__ == "__main__":
    p=argparse.ArgumentParser()
    p.add_argument("original",type=Path)
    p.add_argument("release",type=Path)
    a=p.parse_args()
    main(a.original,a.release)
