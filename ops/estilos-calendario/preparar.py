#!/usr/bin/env python3
"""Publish only a scoped stylesheet through the current Dashboard view."""
import re
import sys
from pathlib import Path

MARKER = 'JJP_LECTURA_HOMOLOGADA_PERFILES'
LINK_MARKER = '<!-- JJP_ESTILOS_CALENDARIO -->'
VIEW = re.compile(r"""require\s+__DIR__\s*\.\s*(['"])/(dashboard-perfiles-vigente-\d+-\d+\.php)\1\s*;""")
CAL = re.compile(r"""<script\b[^>]*\bsrc\s*=\s*(['"])(?:https://portal\.juanpablo\.com\.mx/dashboard/|/dashboard/|\./)?(dashboard-daily-calendar-perfiles-\d+-\d+\.js)(?:\?[^'"]*)?\1[^>]*>""", re.I)
PRIOR_LINK = re.compile(re.escape(LINK_MARKER) + r'\s*<link rel="stylesheet" href="/dashboard/dashboard-calendar-controls-\d+-\d+\.css">')
IDS = ('agendaAnterior', 'agendaFecha', 'agendaSiguiente', 'agendaHoy')

def read(p):
    return Path(p).read_bytes().decode('utf-8')

def write(p, content):
    Path(p).write_bytes(content.encode('utf-8'))

def unique(pattern, text, message):
    matches = list(pattern.finditer(text))
    if len(matches) != 1:
        raise ValueError(message)
    return matches[0]

def active_view(index):
    if MARKER not in index:
        raise ValueError('La entrada no corresponde a la publicacion homologada.')
    match = unique(VIEW, index, 'No se identifico una sola vista vigente.')
    return match.group(2)

def active_calendar(view):
    if 'jjp_dashboard_require_profile()' not in view or '__FILE__' not in view:
        raise ValueError('No se reconoce la guardia de la vista actual.')
    return unique(CAL, view, 'No se identifico un unico calendario versionado.').group(2)

def prepare(index, view, css, calendar, tag):
    if not re.fullmatch(r'\d+-\d+', tag):
        raise ValueError('Identificador de publicacion invalido.')
    old_view = active_view(index)
    active_calendar(view)
    if not all(f'id="{i}"' in calendar and '#'+i in css for i in IDS):
        raise ValueError('Los cuatro controles esperados no estan presentes.')
    if not css.strip() or '</style' in css.lower() or '<script' in css.lower():
        raise ValueError('CSS inesperado.')
    new_view = f'dashboard-perfiles-vigente-{tag}.php'
    new_css = f'dashboard-calendar-controls-{tag}.css'
    if old_view == new_view:
        raise ValueError('La nueva vista coincide con la vigente.')
    link = f'{LINK_MARKER}\n<link rel="stylesheet" href="/dashboard/{new_css}">'
    if LINK_MARKER in view:
        match = unique(PRIOR_LINK, view, 'Referencia anterior de estilos ambigua.')
        updated = view[:match.start()] + link + view[match.end():]
    else:
        if 'dashboard-calendar-controls-' in view:
            raise ValueError('Ya existe una referencia de estilos no reconocida.')
        heads = list(re.finditer(r'</head\s*>', view, re.I))
        if len(heads) > 1:
            raise ValueError('La vista contiene varios cierres head.')
        pos = heads[0].start() if heads else unique(CAL, view, 'Calendario ambiguo.').start()
        updated = view[:pos] + link + '\n' + view[pos:]
    if updated.count(LINK_MARKER) != 1 or active_calendar(updated) != active_calendar(view):
        raise ValueError('Cambio de vista inesperado.')
    match = unique(VIEW, index, 'Entrada ambigua.')
    start, end = match.span(2)
    new_index = index[:start] + new_view + index[end:]
    if active_view(new_index) != new_view:
        raise ValueError('Nueva entrada no validada.')
    return new_index, updated, new_view, new_css

def test():
    i = "<?php\n/* JJP_LECTURA_HOMOLOGADA_PERFILES */\nrequire __DIR__.'/dashboard-perfiles-vigente-50101617434-1.php';\n"
    guard = "<?php if(realpath($_SERVER['SCRIPT_FILENAME'])===__FILE__){exit;} $jjpPerfil=jjp_dashboard_require_profile(); ?>"
    js = '<script src="dashboard-daily-calendar-perfiles-50101617434-1.js?v=50101617434-1"></script>'
    cal = ''.join(f'<button id="{x}"></button>' for x in IDS)
    css = '#agendaAnterior,#agendaFecha,#agendaSiguiente,#agendaHoy { border-radius:10px; }'
    for v in [guard+'<head></head>'+js, guard+js]:
        ni,nv,nname,style=prepare(i,v,css,cal,'123-1')
        assert ni.replace(nname,active_view(i))==i
        assert nv.replace(f'{LINK_MARKER}\n<link rel="stylesheet" href="/dashboard/{style}">\n','')==v
        ni2,nv2,nname2,style2=prepare(ni,nv,css,cal,'124-1')
        assert nv2.count(LINK_MARKER)==1 and style not in nv2 and style2 in nv2
        assert active_calendar(nv2)==active_calendar(v)
    for bad_i,bad_v,bad_cal in [(i.replace(MARKER,'OTRO'),guard+js,cal),
                                (i+i,guard+js,cal),
                                (i,guard+js+js,cal),
                                (i,guard+js,'')]:
        try: prepare(bad_i,bad_v,css,bad_cal,'123-1')
        except ValueError: pass
        else: raise AssertionError('La validacion no rechazo una entrada insegura')
    print('PASS: cambio exclusivo de estilo, preservacion de guardias y calendario, segunda publicacion, entradas ambiguas rechazadas.')

if __name__ == '__main__':
    mode = sys.argv[1]
    if mode == 'test':
        test()
    elif mode == 'view':
        print(active_view(read(sys.argv[2])))
    elif mode == 'calendar':
        print(active_calendar(read(sys.argv[2])))
    elif mode == 'build':
        _,_,before,after,tag,css_path,cal_path = sys.argv
        before,after = Path(before),Path(after)
        idx = read(before/'index.php')
        old_view = active_view(idx)
        css = read(css_path)
        new_index,new_view,view_name,css_name = prepare(idx,read(before/old_view),css,read(cal_path),tag)
        after.mkdir(parents=True,exist_ok=True)
        write(after/'index.php',new_index)
        write(after/view_name,new_view)
        write(after/css_name,css)
        print('PASS: hoja de estilo y vista versionadas; solo cambia el enlace CSS y la referencia de vista.')
    else:
        raise SystemExit('Modo no reconocido.')
