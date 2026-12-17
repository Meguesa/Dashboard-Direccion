#!/usr/bin/env python3
"""Consolidate only the actual styles of both production views. Fail closed."""
import re
import sys
from componentes import consolidate, SOURCES
from pathlib import Path

MARKER = 'JJP_LECTURA_HOMOLOGADA_PERFILES'
VIEW = re.compile(r"""require\s+__DIR__\s*\.\s*(['"])/(dashboard-perfiles-vigente-\d+-\d+\.php)\1\s*;""")
LEGACY = re.compile(r"""require\s+__DIR__\s*\.\s*(['"])/(index-ventas-legado-20261210\.php)\1\s*;""")
CAL = re.compile(r"""<script\b[^>]*\bsrc\s*=\s*(['"])(?:/dashboard/|\./)?(dashboard-daily-calendar-perfiles-\d+-\d+\.js)(?:\?[^'"]*)?\1[^>]*>""", re.I)
LINK = re.compile(r"""<link\b[^>]*>""", re.I)
NAMES = (
    'styles-modalidad-ventas-capillas-20261210-v1.css',
    'portal-integration.css',
    'account-menu.css',
    'dashboard-role-access.css',
    'dashboard-daily-calendar-agenda-especiales-20261126-v2.css',
)
IDS = ('agendaAnterior', 'agendaFecha', 'agendaSiguiente', 'agendaHoy')
TARGET = 'styles-consolidado.css'
BLOCK = """/* JJP: bloquear acceso directo; esta vista se incluye desde index.php. */
if (PHP_SAPI !== 'cli' && realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    http_response_code(404);
    exit;
}
"""
def read(p):
    return Path(p).read_bytes().decode('utf-8')
def write(p, data):
    Path(p).write_bytes(data.encode('utf-8'))
def one(pattern, source):
    found = list(pattern.finditer(source))
    if len(found) != 1:
        raise ValueError('Referencia ausente o ambigua: ' + pattern.pattern)
    return found[0]
def paths(index):
    if MARKER not in index or "jjp_dashboard_can" not in index or "historico" not in index:
        raise ValueError('Entrada de perfiles no reconocida')
    return one(VIEW,index).group(2), one(LEGACY,index).group(2)
def calendar(view):
    return one(CAL,view).group(2)
def attr(tag, name):
    m = re.search(r'\b'+name+r"""\s*=\s*(['"])(.*?)\1""",tag,re.I|re.S)
    return m.group(2) if m else None
def links(view):
    found = []
    for m in LINK.finditer(view):
        if 'stylesheet' not in (attr(m.group(), 'rel') or '').lower().split():
            continue
        href = attr(m.group(), 'href') or ''
        name = re.fullmatch(r'(?:/dashboard/|\./)?([A-Za-z0-9._-]+\.css)(?:\?[^\s"\']*)?',href)
        if not name or any(attr(m.group(), a) is not None for a in ('media','integrity','disabled','title','crossorigin')):
            raise ValueError('Hoja no consolidable automaticamente')
        found.append((m,name.group(1)))
    if tuple(name for _,name in found) != NAMES:
        raise ValueError('La secuencia de hojas no coincide con el inventario aprobado')
    for (left,_),(right,_) in zip(found,found[1:]):
        gap = re.sub(r'<!--.*?-->', '', view[left.end():right.start()],flags=re.S)
        if gap.strip():
            raise ValueError('Contenido intercalado entre hojas: revisar cascada')
    return found
def early_guard(view):
    # Preserve declare(strict_types=1) as the first statement when present.
    m = re.match(r'\A(?:\ufeff)?<\?php\s*(?:declare\s*\(\s*strict_types\s*=\s*1\s*\)\s*;\s*)?',view)
    if not m:
        raise ValueError('Inicio PHP no reconocido')
    return view[:m.end()]+'\n'+BLOCK+view[m.end():]
def replace_styles(view,tag):
    found = links(view)
    # Keep intervening comments/whitespace, and anchor the single link at the last stylesheet.
    for n,(match,_) in reversed(list(enumerate(found))):
        substitute = f'<link rel="stylesheet" href="/dashboard/{TARGET}?v={tag}">' if n == len(found)-1 else ''
        view = view[:match.start()]+substitute+view[match.end():]
    return early_guard(view)
def bundle(before, controls):
    result = []
    for name in NAMES:
        css = read(before/name).lstrip('\ufeff')
        if not css.strip() or re.search(r'@(?:charset|namespace|import)\b',css,re.I) or '</style' in css.lower():
            raise ValueError('CSS requiere tratamiento especifico: '+name)
        result.append(f'/* ===== {name} ===== */\n'+css.rstrip()+'\n')
    if not all('#'+x in controls for x in IDS) or re.search(r'@(?:charset|namespace|import)\b',controls,re.I):
        raise ValueError('Estilos de controles no reconocidos')
    result.append('/* ===== Controles de agenda diaria ===== */\n'+controls.rstrip()+'\n')
    return '\n'.join(result)
def build(before,after,tag,controls):
    if not re.fullmatch(r'\d+-\d+',tag): raise ValueError('Tag invalido')
    index = read(before/'index.php')
    active,legacy = paths(index)
    av,lv = read(before/active),read(before/legacy)
    if 'jjp_dashboard_require_profile()' not in av or 'portal_' not in lv:
        raise ValueError('No se reconocen las guardias de las vistas')
    cal = read(before/calendar(av))
    if not all(f'id="{x}"' in cal for x in IDS):
        raise ValueError('Controles de calendario no reconocidos')
    # Same directory for CSS; relative URLs keep their meaning.
    css = bundle(before,controls)
    new_active = f'dashboard-perfiles-vigente-{tag}.php'
    new_legacy = f'index-ventas-legado-{tag}.php'
    if new_active == active or new_legacy == legacy: raise ValueError('Nombre repetido')
    for pat,new in ((VIEW,new_active),(LEGACY,new_legacy)):
        m=one(pat,index)
        start,end=m.span(2)
        index=index[:start]+new+index[end:]
    after.mkdir(parents=True,exist_ok=True)
    av,lv,js_assets,js_status = consolidate(before,after,av,lv,tag,Path.cwd())
    write(after/'js-assets.txt',''.join(x+'\n' for x in js_assets))
    write(after/'js-status.txt',js_status+'\n')
    write(after/'index.php',index)
    write(after/new_active,replace_styles(av,tag))
    write(after/new_legacy,replace_styles(lv,tag))
    write(after/TARGET,css)
    print('PASS: cinco hojas unificadas, controles institucionales, ambas vistas y guardias de acceso directo.')
def test():
    import tempfile
    with tempfile.TemporaryDirectory() as d:
        before=Path(d)/'before'; after=Path(d)/'after'; before.mkdir()
        a='dashboard-perfiles-vigente-50101617434-1.php'
        l='index-ventas-legado-20261210.php'
        c='dashboard-daily-calendar-perfiles-50101617434-1.js'
        index=f"<?php /* {MARKER} */ if(jjp_dashboard_can(1,'ventas') && isset($_GET['historico'])){{require __DIR__.'/{l}';}}else{{require __DIR__.'/{a}';}}"
        csslinks='\n'.join(f'<link rel="stylesheet" href="{name}?v=1">' for name in NAMES)
        html=f'<head>{csslinks}</head><script src="{c}"></script>'
        av='<?php declare(strict_types=1); jjp_dashboard_require_profile(); ?>'+html
        lv='<?php portal_require_tool_access(); ?>'+html
        controls=','.join('#'+x for x in IDS)+'{color:brown}'
        for p,t in [('index.php',index),(a,av),(l,lv),(c,''.join(f'<button id="{x}">' for x in IDS))]:
            write(before/p,t)
        for n,name in enumerate(NAMES): write(before/name,f'.c{n}{{color:red}}')
        build(before,after,'123-1',controls)
        out=read(after/'dashboard-perfiles-vigente-123-1.php')
        assert out.count('rel="stylesheet"')==1 and 'jjp_dashboard_require_profile()' in out
        assert out.index('declare(strict_types=1);')<out.index('http_response_code(404)')<out.index('jjp_dashboard_require_profile()')
        assert out.index(f'src="{c}"')>out.index(TARGET)
        assert read(after/'index.php').replace('dashboard-perfiles-vigente-123-1.php',a).replace('index-ventas-legado-123-1.php',l)==index
        outcss=read(after/TARGET)
        assert all(outcss.index(NAMES[i])<outcss.index(NAMES[i+1]) for i in range(len(NAMES)-1))
        for bad in (av.replace(NAMES[0],'otro.css'),av.replace('</head>','<link rel="stylesheet" href="otro.css"></head>'),av.replace('\n<link','<style>body{color:blue}</style>\n<link',1)):
            try: links(bad)
            except ValueError: pass
            else: raise AssertionError('Entrada inesperada aceptada')
    print('PASS: pruebas de orden, rutas, guardias, bloqueo de cambios no previstos.')
if __name__=='__main__':
    mode=sys.argv[1]
    if mode=='test': test()
    elif mode=='paths': print(*paths(read(sys.argv[2])),sep='\n')
    elif mode=='calendar': print(calendar(read(sys.argv[2])))
    elif mode=='css': print(*NAMES,sep='\n')
    elif mode=='js': print(*SOURCES,sep='\n')
    elif mode=='build': build(Path(sys.argv[2]),Path(sys.argv[3]),sys.argv[4],read(sys.argv[5]))
    else: raise SystemExit('Modo no reconocido')
