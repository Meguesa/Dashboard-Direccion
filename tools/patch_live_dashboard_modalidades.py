#!/usr/bin/env python3
"""Prepare an exact, fail-closed patch on the live dashboard assets; no network."""
from pathlib import Path
import hashlib
import re
import subprocess
import sys

ROOT = Path(__file__).resolve().parents[1]
SRC = "cpanel-preview-20261105/dashboard-egresos-preview"
BASE = "fd7eaa12d334f3cb59d7cdf4179230a65d72e15a"
OLD_APP = "app-servicios-capillas-mensual-20261203-v1.js"
OLD_CSS = "styles.css"
NEW_APP = "app-modalidad-ventas-capillas-20261210-v1.js"
NEW_CSS = "styles-modalidad-ventas-capillas-20261210-v1.css"
VERSION = "20261210-modalidad-v1"
HELPER = "servicios-capillas-directos-20261210-ui-v4.js"

def old(name):
    return subprocess.check_output(["git", "show", BASE + ":" + SRC + "/" + name], cwd=ROOT).decode("utf-8")

def new(name):
    return (ROOT / SRC / name).read_bytes().decode("utf-8")

def once(text, before, after, label):
    if not before or text.count(before) != 1:
        raise RuntimeError(label + ": contexto ausente o ambiguo; cancelar sin publicar")
    return text.replace(before, after, 1)

def block(text, name):
    start = text.index("function " + name + "(")
    end = text.index("\n}", start) + 2
    return text[start:end]

def app_edits():
    a, b = old("app.js"), new("app.js")
    replacements = []
    for name in ("renderTablaVentasTipoServicio", "renderTablaVentasContratos",
                 "renderTablaServiciosRecientes", "renderTablaServiciosRecientesCapillas"):
        before, after = block(a, name), block(b, name)
        if name == "renderTablaVentasContratos":
            start = b.index("function normalizarModalidadContratoDashboard(")
            end = b.index("function renderTablaVentasContratos(", start)
            after = b[start:end] + after
        replacements.append((before, after, name))
    if apply(a, replacements) != b:
        raise RuntimeError("Cambios JS fuera de las cuatro funciones y auxiliares autorizados")
    return replacements

def table(text, body):
    needle = 'id="' + body + '"'
    if text.count(needle) != 1:
        raise RuntimeError("Tabla ambigua: " + body)
    point = text.index(needle)
    start = text.rindex("<table", 0, point)
    end = text.index("</table>", point) + len("</table>")
    return text[start:end]

def index_edits():
    a, b = old("index.php"), new("index.php")
    edits = [(table(a, body), table(b, body), body) for body in
             ("tablaVentasTipoServicioBody", "tablaVentasContratosBody", "tablaServiciosRecientesBody")]
    before = "<p>Todos los contratos registrados dentro del periodo seleccionado.</p>"
    after = "<p>Todos los contratos registrados dentro del periodo seleccionado. Modalidad según el dato de origen o referencia exacta de Operaciones; sin clasificar si no existe evidencia suficiente.</p>"
    edits.append((before, after, "leyenda de modalidad"))
    if apply(a, edits) != b:
        raise RuntimeError("Cambios HTML fuera de tablas y leyenda autorizadas")
    return edits

def apply(text, edits):
    for before, after, label in edits:
        text = once(text, before, after, label)
    return text

def reference(text, attr, original, replacement):
    pattern = re.compile(r'(' + attr + r'=["\'])' + re.escape(original) + r'(?:\?v=[^"\']+)?(["\'])')
    text, count = pattern.subn(lambda m: m.group(1) + replacement + "?v=" + VERSION + m.group(2), text)
    if count != 1:
        raise RuntimeError("Referencia de activo no coincide: " + original)
    return text

def build(inp, out):
    if out.exists() and any(out.iterdir()):
        raise RuntimeError("Directorio de salida no vacío")
    out.mkdir(parents=True, exist_ok=True)
    original_index = (inp / "index.php").read_bytes().decode("utf-8")
    if original_index.count(HELPER) != 1:
        raise RuntimeError("No se detectó el helper UI v4 ya publicado; cancelar")
    live_app = (inp / OLD_APP).read_bytes().decode("utf-8")
    live_css = (inp / OLD_CSS).read_bytes().decode("utf-8")
    if len(live_app) < 20000 or len(live_css) < 1000:
        raise RuntimeError("Activo productivo incompleto")
    old_css, new_css = old("styles.css"), new("styles.css")
    if not new_css.startswith(old_css):
        raise RuntimeError("CSS de repositorio alterado fuera de las adiciones")
    addition = new_css[len(old_css):]
    if "Modalidad UI / Previsión: únicamente las dos tablas" not in addition:
        raise RuntimeError("No se detectó el CSS de las dos tablas")
    if addition in live_css:
        raise RuntimeError("El CSS productivo ya incluye el parche")
    app = apply(live_app, app_edits())
    idx = apply(original_index, index_edits())
    idx = reference(idx, "src", OLD_APP, NEW_APP)
    idx = reference(idx, "href", OLD_CSS, NEW_CSS)
    if idx.count(HELPER) != 1 or idx.count(NEW_APP) != 1 or idx.count(NEW_CSS) != 1:
        raise RuntimeError("Referencias finales inválidas")
    for name, content in ((NEW_APP, app), (NEW_CSS, live_css + addition), ("index.php", idx)):
        (out / name).write_bytes(content.encode("utf-8"))
    with (out / "manifest.sha256").open("w") as handle:
        for name in (NEW_APP, NEW_CSS, "index.php"):
            handle.write(hashlib.sha256((out / name).read_bytes()).hexdigest() + "  " + name + "\n")
    print("Parche aislado preparado; los activos originales y las demás referencias se conservaron.")

if __name__ == "__main__":
    if len(sys.argv) != 3:
        raise SystemExit("usage: patch_live_dashboard_modalidades.py input output")
    build(Path(sys.argv[1]), Path(sys.argv[2]))
