#!/usr/bin/env python3
"""Merge only reviewed, adjacent classic IIFEs shared by both production views."""
import re
import subprocess
from pathlib import Path

GROUPS = (
    ('dashboard-tablas-refresco.js', ('dashboard-table-tools.js', 'dashboard-history-refresh.js')),
    ('dashboard-tiempo-historico.js', ('dashboard-current-time.js', 'dashboard-annual-history.js')),
)
SCRIPT = re.compile(r'<script\b[^>]*>\s*</script\s*>', re.I)
SOURCES = tuple(x for _, names in GROUPS for x in names)
# Only permit ordinary blocking classic script tags with one src; no async, defer,
# id, integrity, nonce or module semantics may be discarded.
PLAIN = re.compile(r"""<script\s+src\s*=\s*(['"])(?:/dashboard/|\./)?([A-Za-z0-9._-]+\.js)(?:\?[^'"\s]*)?\1\s*>\s*</script\s*>""", re.I)
IIFE = re.compile(r'\A\s*\(\(\)\s*=>\s*\{(?:.|\n)*\}\)\(\);\s*\Z')
FORBIDDEN = re.compile(r'\bdocument\s*\.\s*currentScript\b|\bimport\s*\(|\bimportScripts\s*\(|sourceMappingURL|sourceURL|</script', re.I)
def pair(view, names):
    matches = []
    for name in names:
        found = [m for m in SCRIPT.finditer(view) if (x:=PLAIN.fullmatch(m.group())) and x.group(2)==name]
        if len(found)!=1: raise ValueError('Script ordinario unico no encontrado: '+name)
        matches.append(found[0])
    left,right=matches
    if left.end()>right.start() or view[left.end():right.start()].strip():
        raise ValueError('Scripts no contiguos: '+', '.join(names))
    return left,right

def isolated(name,code):
    # Original IIFE stays intact. Preserve independent failure boundaries so a
    # synchronous exception in one feature does not prevent the next feature.
    return ('/* ===== '+name+' ===== */\ntry {\n'+code.rstrip()+
            '\n} catch (error) {\n'
            '  if (typeof window.reportError === "function") window.reportError(error);\n'
            '  else console.error("Dashboard: '+name+'", error);\n}\n')

def consolidate(before, after, av, lv, tag, repo):
    """All-or-nothing for JS; CSS work may proceed when any reviewed input differs."""
    bundles={}
    try:
        for output,names in GROUPS:
            pair(av,names); pair(lv,names)
            blocks=[]
            for name in names:
                raw=(before/name).read_bytes()
                if raw!=(repo/name).read_bytes():
                    raise ValueError('Version FTP distinta a la fuente revisada: '+name)
                code=raw.decode('utf-8')
                if not IIFE.fullmatch(code) or FORBIDDEN.search(code):
                    raise ValueError('Encapsulamiento no reconocido: '+name)
                subprocess.run(['node','--check',str(before/name)],check=True,capture_output=True)
                blocks.append(isolated(name,code))
            bundles[output]='\n'.join(blocks)
    except (ValueError,OSError,subprocess.CalledProcessError) as e:
        print('JS conservado sin fusion: '+str(e))
        return av,lv,[],str(e)
    for output,names in GROUPS:
        for is_active, view in ((True,av),(False,lv)):
            left,right=pair(view,names)
            changed=view[:left.start()]+f'<script src="/dashboard/{output}?v={tag}"></script>'+view[right.end():]
            if is_active: av=changed
            else: lv=changed
        (after/output).write_text(bundles[output],encoding='utf-8')
        subprocess.run(['node','--check',str(after/output)],check=True,capture_output=True)
    subprocess.run(['node',str(Path(__file__).with_name('validar-componentes.cjs')),str(before),str(after)],check=True) if all('document.addEventListener' in (before/n).read_text() for n in SOURCES) else None
    return av,lv,list(bundles), 'Cuatro scripts revisados fusionados en dos; calendario separado.'

def test():
    import tempfile
    with tempfile.TemporaryDirectory() as d:
        root=Path(d); before=root/'before'; after=root/'after'; repo=root/'repo'
        for p in (before,after,repo):p.mkdir()
        text='\n'.join(f'<script src="{n}?v=1"></script>' for n in SOURCES)
        for n in SOURCES:
            code=f'(() => {{ "use strict"; window.trace.push("{n}"); }})();\n'
            if n==SOURCES[0]:code=f'(() => {{ window.trace.push("{n}"); throw new Error("prueba"); }})();\n'
            for p in (before,repo):(p/n).write_text(code)
        av,lv,files,_=consolidate(before,after,text,text,'123-1',repo)
        assert av==lv and len(files)==2 and all(n not in av for n in SOURCES)
        assert av.index(files[0])<av.index(files[1])
        js='global.window={trace:[],reportError:e=>window.trace.push("error")};\n'
        js+='\n'.join((after/n).read_text() for n in files)
        js+='\nconsole.log(JSON.stringify(window.trace));'
        import json
        trace=json.loads(subprocess.check_output(['node','-e',js],text=True))
        assert trace==[SOURCES[0],'error',*SOURCES[1:]]
        # No modifications when order, attributes or exact source differs.
        for invalid in (text.replace('</script>\n','</script><script>other()</script>\n',1), text.replace('<script src','<script defer src',1)):
            assert consolidate(before,after,invalid,text,'123-1',repo)[2]==[]
        (before/SOURCES[0]).write_text('(() => {})();')
        assert consolidate(before,after,text,text,'123-1',repo)[2]==[]
    print('PASS: agrupaciones JS, orden, aislamiento de errores y rechazo de diferencias.')
if __name__=='__main__':
    test()
