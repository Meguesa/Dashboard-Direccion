#!/usr/bin/env python3
"""List evidence, never infer unused files from missing static references."""
import re
import sys
from pathlib import Path
from preparar import paths, NAMES, calendar
base=Path(sys.argv[1])
index=(base/'index.php').read_text()
active,legacy=paths(index)
source='\n'.join((base/name).read_text() for name in ('index.php',active,legacy))
refs=set(re.findall(r'(?<![A-Za-z0-9_.-])([A-Za-z0-9_][A-Za-z0-9_.-]*\.(?:php|js|css))(?=[?\s\'"<>/;)]|$)',source))
refs.update(('index.php',active,legacy,*NAMES))
items=sorted({line.strip().removeprefix('./') for line in (base/'lista.txt').read_text().splitlines() if line.strip() not in ('.','..','./','../','')})
def safe(s): return s.replace('`','').replace('|','/').replace('<','&lt;').replace('>','&gt;')
lines=['# Inventario observado de /dashboard/', '', 'No se autoriza borrar ningún elemento con este informe. Los nombres sin referencia directa pueden ser dependencias transitivas, cron, cachés, rutas externas o respaldos.', '', '## Referencias directas detectadas', '']
lines.extend('- `'+safe(x)+'`' for x in sorted(refs))
lines.extend(['','## Listado de raíz','', '| Archivo o carpeta | Clasificación preliminar |','|---|---|'])
for x in items:
    if x in refs or x=='ventas-qa-private': status='Conservar: referencia directa o dependencia confirmada'
    elif re.search(r'50109113443-1|50075668476-1|50077438970-1|50084069661-1',x): status='Candidato histórico: comprobar dependencias y respaldo'
    elif re.search(r'(?i)respaldo|backup|\.upload|stage|preview|qa',x): status='Revisar: puede ser respaldo o dependencia activa'
    else: status='No determinado: conservar hasta validar'
    lines.append(f'| `{safe(x)}` | {status} |')
Path(sys.argv[2]).write_text('\n'.join(lines)+'\n')
