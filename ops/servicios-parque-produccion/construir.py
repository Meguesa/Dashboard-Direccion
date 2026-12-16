#!/usr/bin/env python3
"""Build a narrowly scoped release on the actual current cPanel assets."""
import difflib
import re
import subprocess
import sys
from pathlib import Path
BASE = "12c145526d519373373dbf1da914e3572c2d0157"
APPROVED = "3514f95654d5c49594e68b3124020619068eae58"
SOURCE = "cpanel-preview-20261105/dashboard-egresos-preview"
NAMES = ["app", "graph", "servicios-capillas-directos", "dashboard-daily-calendar"]

def inventory(index):
    found = {}
    for name in NAMES:
        # Production can declare the filename in a PHP variable used by a
        # script tag rather than a literal HTML src. Match only known asset
        # basenames; preserve all surrounding PHP, URLs and query expressions.
        stem = ("(?:dashboard-)?" + re.escape(name)) if name in ("app","graph") else re.escape(name)
        pattern = re.compile(r'(?<![A-Za-z0-9_.-])(?P<file>' + stem + r'(?:-[a-zA-Z0-9_-]+)?\.js)(?![A-Za-z0-9_.-])')
        matches = list(pattern.finditer(index))
        unique = {m.group("file") for m in matches}
        if len(unique) != 1:
            safe = sorted(set(re.findall(r'(?<![A-Za-z0-9_.-])[a-zA-Z0-9_-]+\.js(?![A-Za-z0-9_.-])',index)))
            print("Referencias candidatas (solo nombres de archivo):", ", ".join(safe),file=sys.stderr,flush=True)
            raise RuntimeError(f"Referencia {name}: se requiere exactamente un nombre distinto; se encontraron {len(unique)}")
        found[name] = (pattern, matches[0])
    return found

def snapshot(ref,name):
    return subprocess.check_output(["git", "show", f"{ref}:{SOURCE}/{name}.js"]).decode("utf-8")

def apply_unique(old,new,live,name):
    # Use exact, unique anchored fragments rather than replace the whole asset.
    # Only changes from the two immutable, reviewed snapshots are permitted.
    a,b = old.splitlines(keepends=True),new.splitlines(keepends=True)
    ops = [x for x in difflib.SequenceMatcher(None,a,b,autojunk=False).get_opcodes() if x[0]!="equal"]
    def apply(target):
        for label,i,j,k,l in reversed(ops):
            # Prefer context on BOTH sides, but allow one side when an adjacent
            # unrelated change from a more recent release alters its context.
            candidates = [(x,y) for x in range(0,5) for y in range(0,5)
                          if x<=i and j+y<=len(a) and x+y>=1]
            candidates.sort(key=lambda v:(bool(v[0] and v[1]),sum(v)),reverse=True)
            for x,y in candidates:
                before = "".join(a[i-x:j+y])
                after = "".join(a[i-x:i]+b[k:l]+a[j:j+y])
                if before and old.count(before)==1 and target.count(before)==1:
                    target=target.replace(before,after,1)
                    break
            else:
                # A unique exact nonempty replaced fragment is also a valid
                # anchor; never allow an unanchored insertion.
                before,after="".join(a[i:j]),"".join(b[k:l])
                if not before or old.count(before)!=1 or target.count(before)!=1:
                    raise RuntimeError(f"{name}: contexto de parche {i+1}-{j} distinto o ambiguo; no publicar")
                target=target.replace(before,after,1)
        return target
    if not ops or apply(old)!=new:
        raise RuntimeError(f"{name}: no se pudo reconstruir el cambio revisado")
    return apply(live)

def build(inp,out,tag):
    if not re.fullmatch(r"\d+-\d+",tag):
        raise RuntimeError("Etiqueta no válida")
    index=(inp/"index.php").read_bytes().decode("utf-8")
    mapping=inventory(index)
    out.mkdir(parents=True,exist_ok=True)
    if any(out.iterdir()):
        raise RuntimeError("Carpeta de release no vacía")
    for name,(pattern,match) in mapping.items():
        active=match.group("file")
        target=f"{name}-parque-directo-{tag}.js"
        live=(inp/active).read_bytes().decode("utf-8")
        original=snapshot(BASE,name)
        revised=snapshot(APPROVED,name)
        if len(live)<1000 or live=="":
            raise RuntimeError(f"Activo incompleto: {name}")
        result=apply_unique(original,revised,live,name)
        if result==live:
            raise RuntimeError(f"Parche vacío: {name}")
        (out/target).write_bytes(result.encode("utf-8"))
        index,count=pattern.subn(target,index)
        if count<1: raise RuntimeError(f"Referencia cambió: {name}")
    final=inventory(index)
    if any(f"-parque-directo-{tag}.js" not in m.group("file") for _,m in final.values()):
        raise RuntimeError("No se actualizaron todas las referencias")
    (out/"index.php").write_bytes(index.encode("utf-8"))
    print("Parche incremental de los cuatro activos, sin modificar otras referencias.")
if __name__=="__main__":
    if sys.argv[1]=="inventory":
        for name,(_,m) in inventory(Path(sys.argv[2]).read_bytes().decode("utf-8")).items():
            print(name,m.group("file"))
    elif sys.argv[1]=="build":
        build(Path(sys.argv[2]),Path(sys.argv[3]),sys.argv[4])
    else: raise SystemExit("Modo inválido")
