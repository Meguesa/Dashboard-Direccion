#!/usr/bin/env python3
"""Report references and cleanup candidates, never authorize deletion."""
import re
import subprocess
import sys
from pathlib import Path
from preparar import paths, NAMES
from componentes import SOURCES

base=Path(sys.argv[1])
index=(base/'index.php').read_text()
active,legacy=paths(index)
source='\n'.join((base/name).read_text() for name in ('index.php',active,legacy))
REF=re.compile(r'(?<![A-Za-z0-9_.-])([A-Za-z0-9_][A-Za-z0-9_.-]*\.(?:php|js|css))(?=[?\s\'"<>/;)]|$)')
refs=set(REF.findall(source))
refs.update(('index.php',active,legacy,*NAMES))
# The inspected live role version has backend dependencies not visible in HTML.
version=re.search(r'(\d+-\d+)\.php$',active).group(1)
keep={
    f'dashboard-perfiles-{name}-{version}.php'
    for name in ('authorization','datos','listas','preflight')
}
keep.update({'ventas-qa-private','ventas-prod-acceso-20261210.php',
             'ventas-dashboard-directo-20261210.php','datos-excel-unificado-20261211-v1.php',
             'dashboard_excel_cron.php','ingresos_engine.php','egresos_engine.php',
             'ingresos-historico.php','egresos-excel.php','config.php','config.js','.htaccess'})
items=sorted({line.strip().removeprefix('./') for line in (base/'lista.txt').read_text().splitlines() if line.strip() not in ('.','..','./','../','')})
def safe(s): return s.replace('`','').replace('|','/').replace('<','&lt;').replace('>','&gt;')
lines=['# Inventario observado de /dashboard/', '', 'No se autoriza borrar ningún elemento con este informe. Los nombres sin referencia directa pueden ser dependencias transitivas, cron, cachés, rutas externas o respaldos.', '', '## Referencias directas detectadas', '']
lines.extend('- `'+safe(x)+'`' for x in sorted(refs))
lines.extend(['','## Dependencias backend / cron a preservar (auditadas o precautorias)',''])
lines.extend('- `'+safe(x)+'`' for x in sorted(keep))
lines.extend(['','## Listado de raíz','', '| Archivo o carpeta | Clasificación preliminar |','|---|---|'])
for x in items:
    if x in refs or x in keep or re.fullmatch(r'comparativa-contratos-\d+-\d+\.php',x):
        status='Conservar: referencia directa o dependencia backend a preservar'
    elif re.search(r'50109113443-1|50075668476-1|50077438970-1|50084069661-1',x): status='Candidato histórico: comprobar dependencias y respaldo'
    elif re.search(r'(?i)respaldo|backup|\.upload|stage|preview|qa',x): status='Revisar: puede ser respaldo o dependencia activa'
    else: status='No determinado: conservar hasta validar'
    lines.append(f'| `{safe(x)}` | {status} |')
lines.extend(['','## Posibles sustituciones después de activar y validar',''])
lines.extend('- `'+safe(x)+'` (hojas previamente activas)' for x in NAMES)
release=Path('release')
if (release/'js-assets.txt').is_file() and (release/'js-assets.txt').read_text().strip():
    lines.extend('- `'+safe(x)+'` (JS integrado, confirmar otros consumidores)' for x in SOURCES)
lines.extend(['','## Referencias de GitHub a candidatos de consolidación','',
              'Búsqueda textual en archivos versionados; incluye históricos, pruebas y scripts. Ausencia de coincidencia no prueba que un archivo sea prescindible. No incluye fuentes externas a este repositorio.',''])
candidates=set(NAMES)|set(SOURCES)|{'styles.css','dashboard-calendar-controls.css','dashboard-daily-calendar.css','dashboard-header-map.css'}
references={name:[] for name in candidates}
try:
    tracked=subprocess.check_output(['git','ls-files','-z']).decode().split('\0')
except (OSError,subprocess.CalledProcessError):
    tracked=[]
for filename in tracked:
    path=Path(filename)
    if not filename or not path.is_file() or path.suffix not in {'.js','.css','.html','.php','.md','.yml','.yaml','.py','.sh','.txt','.json','.cjs'} or path.stat().st_size>2_000_000:
        continue
    try: text=path.read_text()
    except UnicodeError: continue
    for target in candidates:
        if target in text and path.name!=target: references[target].append(filename)
for target in sorted(candidates):
    lines.append('### `'+target+'`')
    lines.extend('- `'+safe(x)+'`' for x in references[target])
    if not references[target]: lines.append('- Sin coincidencias textuales en el conjunto inspeccionado.')
Path(sys.argv[2]).write_text('\n'.join(lines)+'\n')
