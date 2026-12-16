#!/usr/bin/env python3
"""Build a narrowly scoped release on the actual current cPanel assets."""
import difflib
import json
import re
import subprocess
import sys
from pathlib import Path
BASE = "12c145526d519373373dbf1da914e3572c2d0157"
APPROVED = "3514f95654d5c49594e68b3124020619068eae58"
SOURCE = "cpanel-preview-20261105/dashboard-egresos-preview"
NAMES = ["app", "graph", "servicios-capillas-directos", "dashboard-daily-calendar"]
# Exact filenames recorded in the successful production publishes, not guesses.
WRAPPER_FILES = {
    "app":"app-modalidad-ventas-capillas-20261210-v1.js",
    "graph":"graph-servicios-capillas-mensual-20261203-v1.js",
    "servicios-capillas-directos":"servicios-capillas-directos-20261210-ui-v4.js",
    "dashboard-daily-calendar":"dashboard-daily-calendar-agenda-especiales-20261126-v2.js",
}

def direct_inventory(index):
    found = {}
    for name in NAMES:
        stem = ("(?:dashboard-)?" + re.escape(name)) if name in ("app","graph") else re.escape(name)
        pattern = re.compile(r'(?<![A-Za-z0-9_.-])(?P<file>' + stem + r'(?:-[a-zA-Z0-9_-]+)?\.js)(?![A-Za-z0-9_.-])')
        matches = list(pattern.finditer(index))
        unique = {m.group("file") for m in matches}
        if len(unique) != 1:
            return None
        found[name] = (pattern, matches[0].group("file"))
    return found

def inventory(index):
    direct = direct_inventory(index)
    if direct is not None:
        return direct,False
    if not ("JJP_MARKETING_EXCEL_LIVE" in index and "ob_start" in index and
            "dashboard-marketing-comparativas-" in index and direct is None):
        raise RuntimeError("Entrada no identificada como envoltorio vigente de Marketing")
    if any(old in index for old in (WRAPPER_FILES if files is None else files).values()):
        raise RuntimeError("Referencias parciales en el envoltorio; no publicar")
    return {n:(None,filename) for n,filename in WRAPPER_FILES.items()},True

def wrapper_patch(index,tag):
    # Apply all or none, exclusively to script src attributes in rendered HTML.
    # Existing auth, comparisons and PHP output remain unchanged.
    if "JJP_SERVICIOS_PARQUE_DIRECTOS" in index:
        raise RuntimeError("El envoltorio ya tiene la integración")
    start=index.index("<?php")+5
    end=index.find("?>",start)
    header=index[start:end if end!=-1 else len(index)]
    if re.search(r'\bnamespace\b|\b__halt_compiler\b',header):
        raise RuntimeError("Envoltorio PHP incompatible")
    strict=re.match(r'\s*declare\s*\(\s*strict_types\s*=\s*1\s*\)\s*;',header)
    if "strict_types" in header and not strict: raise RuntimeError("strict_types no reconocido")
    pos=start+(strict.end() if strict else 0)
    pairs={old:f"{name}-parque-directo-{tag}.js" for name,old in WRAPPER_FILES.items()}
    entries=",".join(repr(old)+" => "+repr(new) for old,new in pairs.items())
    callback='''/* JJP_SERVICIOS_PARQUE_DIRECTOS: exact four-asset switch.
       If HTML differs, leave it untouched. */
ob_start(static function(string $html): string {
    if (strpos($html, 'pageServiciosParque') === false) return $html;
    $pairs = [__PAIRS__];
    $updated = $html;
    foreach ($pairs as $old => $new) {
        $pattern = '~(<script\\b[^>]*\\bsrc\\s*=\\s*["\\x27](?:/dashboard/|\\./)?)' . preg_quote($old, '~') . '(?:\\?[^"\\x27]*)?(["\\x27])~i';
        $count = 0;
        $candidate = preg_replace_callback($pattern, static function(array $m) use ($new): string {
            return $m[1] . $new . '?v=__TAG__' . $m[2];
        }, $updated, -1, $count);
        if ($candidate === null || $count !== 1) {
            error_log('JJP Servicios Parque: referencias no confirmadas; se mantiene versión anterior.');
            return $html;
        }
        $updated = $candidate;
    }
    return $updated;
});
'''.replace("__PAIRS__",entries).replace("__TAG__",tag)
    return index[:pos]+"\n"+callback+"\n"+index[pos:],callback

def activos_reales(listing):
    # The browser showed ventas-e...-20261210-{app,graph}.js, not the
    # older intermediate Capillas/Modalidades assets. Require one exact match.
    names = {line.strip().removeprefix("./") for line in listing.splitlines()}
    files = {}
    for role in ("app", "graph"):
        matches = sorted(x for x in names if re.fullmatch(
            r"ventas-e[A-Za-z0-9_-]*-20261210-" + role + r"\.js", x))
        if len(matches) != 1:
            raise RuntimeError(f"{role}: activos productivos coincidentes: {matches}; cancelar")
        files[role] = matches[0]
    if files["app"].removesuffix("-app.js") != files["graph"].removesuffix("-graph.js"):
        raise RuntimeError("App y Graph no pertenecen a la misma entrega")
    for role in ("servicios-capillas-directos", "dashboard-daily-calendar"):
        files[role] = WRAPPER_FILES[role]
        if files[role] not in names:
            raise RuntimeError(f"Falta activo observado en Chrome: {files[role]}")
    return files

def verified_entry(current, original):
    # The successful activation of 49903055904 was verified before its
    # redundant post-check timed out. A later rollback could not be confirmed.
    # Accept only the exact prior original or exact ineffective wrapper.
    previous, _ = wrapper_patch(original, "49903055904-1")
    if current != original and current != previous:
        raise RuntimeError("El index vigente difiere de las dos versiones verificadas; no sobrescribir")
    return original

def wrapper_patch_real(index, tag, files):
    global WRAPPER_FILES
    old = WRAPPER_FILES
    try:
        WRAPPER_FILES = files
        revised, callback = wrapper_patch(index, tag)
    finally:
        WRAPPER_FILES = old
    # Match relative, root-relative and same-origin absolute script URLs.
    # The four unique matches are sufficient; do not rely on a page section ID.
    adjusted = callback.replace("    if (strpos($html, 'pageServiciosParque') === false) return $html;\n", "")
    adjusted = adjusted.replace("(?:/dashboard/|\\./)?", "(?:https://portal\\.juanpablo\\.com\\.mx/dashboard/|/dashboard/|\\./)?")
    if adjusted == callback or "pageServiciosParque" in adjusted:
        raise RuntimeError("No se pudo adaptar la sustitucion de referencias")
    return revised.replace(callback, adjusted, 1), adjusted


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
                    # The live agenda status can contain additional diagnostics
                    # from prior releases. Keep them; append only Parque status.
                    if name=="app" and "formatearFechaHoraCorta(ahora)" in before and "agendaCapillasError" in before and "serviciosParqueDirectosVerificados" in after:
                        pattern=re.compile(r'(setText\(\s*["\']serviciosDiaActualizado["\']\s*,\s*)(`[^`]+)(`\s*\))')
                        matches=list(pattern.finditer(target))
                        if len(matches)==1 and "serviciosParqueDirectosVerificados" not in matches[0].group(2):
                            target=pattern.sub(lambda m:m.group(1)+m.group(2)+'${!state.datos.serviciosParqueDirectosVerificados ? " · Parque sin verificar" : ""}'+m.group(3),target,count=1)
                            print("Se conserva diagnóstico productivo previo de agenda y se agrega advertencia Parque.")
                            continue
                    raise RuntimeError(f"{name}: contexto de parche {i+1}-{j} distinto o ambiguo; no publicar")
                target=target.replace(before,after,1)
        return target
    if not ops or apply(old)!=new:
        raise RuntimeError(f"{name}: no se pudo reconstruir el cambio revisado")
    return apply(live)

def build(inp,out,tag,files=None,base_entry=None):
    if not re.fullmatch(r"\d+-\d+",tag):
        raise RuntimeError("Etiqueta no válida")
    index=(inp/"index.php").read_bytes().decode("utf-8")
    if files is None:
        mapping,wrapper=inventory(index)
    else:
        index=verified_entry(index,base_entry)
        mapping,wrapper={name:(None,files[name]) for name in NAMES},True
    out.mkdir(parents=True,exist_ok=True)
    if any(out.iterdir()):
        raise RuntimeError("Carpeta de release no vacía")
    for name,(pattern,active) in mapping.items():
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
        if not wrapper:
            index,count=pattern.subn(target,index)
            if count<1: raise RuntimeError(f"Referencia cambió: {name}")
    if wrapper:
        index,callback=(wrapper_patch(index,tag) if files is None else wrapper_patch_real(index,tag,files))
        # Exercise the exact inserted callback with only synthetic HTML.
        html='<html><body id="pageServiciosParque">'+''.join(f'<script src="/dashboard/{old}?v=old"></script>' for old in (WRAPPER_FILES if files is None else files).values())+'</body></html>'
        expected=html
        for name,old in (WRAPPER_FILES if files is None else files).items(): expected=expected.replace(old+"?v=old",f"{name}-parque-directo-{tag}.js?v={tag}")
        actual_app=(WRAPPER_FILES if files is None else files)["app"]
        negative=html.replace(actual_app,"another.js")
        cases=[(html,expected),(negative,negative)]
        if files is not None:
            cases.extend([(html.replace('src="/dashboard/', 'src="https://portal.juanpablo.com.mx/dashboard/'),expected.replace('src="/dashboard/', 'src="https://portal.juanpablo.com.mx/dashboard/')),
                (html.replace('src="/dashboard/', 'src="'),expected.replace('src="/dashboard/', 'src="'))])
        for case,expected_result in cases:
            testscript="<?php\n"+callback+"\necho "+json.dumps(case)+";\n"
            result=subprocess.check_output(["php"],input=testscript.encode("utf-8")).decode("utf-8")
            if result!=expected_result: raise RuntimeError("Prueba de sustitución PHP no coincide")
        print("El envoltorio aplica las cuatro referencias o ninguna, validado con PHP.")
    else:
        final=direct_inventory(index)
        if final is None or any(f"-parque-directo-{tag}.js" not in name for _,name in final.values()):
            raise RuntimeError("No se actualizaron todas las referencias")
    (out/"index.php").write_bytes(index.encode("utf-8"))
    print("Parche incremental de los cuatro activos, sin modificar otras referencias.")
def main(argv=None):
    args = list(sys.argv[1:] if argv is None else argv)
    if not args:
        raise SystemExit("Falta modo")
    mode, *params = args
    if mode == "inventory" and len(params) == 1:
        for name, (_, filename) in inventory(Path(params[0]).read_bytes().decode("utf-8"))[0].items():
            print(name, filename)
    elif mode == "build" and len(params) == 3:
        build(Path(params[0]), Path(params[1]), params[2])
    elif mode == "activos-reales" and len(params) == 1:
        for name, filename in activos_reales(Path(params[0]).read_text()).items():
            print(name, filename)
    elif mode == "build-real" and len(params) == 5:
        inp, out, tag, listing, original = params
        build(Path(inp), Path(out), tag,
              activos_reales(Path(listing).read_text()),
              Path(original).read_bytes().decode("utf-8"))
    elif mode == "verificar-entrada" and len(params) == 2:
        verified_entry(Path(params[0]).read_bytes().decode("utf-8"),
                       Path(params[1]).read_bytes().decode("utf-8"))
        print("Entrada vigente coincide con la version respaldada o la entrega previa.")
    else:
        raise SystemExit("Modo o argumentos invalidos: " + mode)

if __name__ == "__main__":
    main()
