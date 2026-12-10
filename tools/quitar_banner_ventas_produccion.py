#!/usr/bin/env python3
"""Remove exclusively the production diagnostic banner; preserve all other bytes."""
from pathlib import Path
import sys

def remove_banner(data:bytes)->bytes:
    start=b'<div style="padding:10px 20px;border-bottom:1px solid #d8e2de;color:inherit;font-size:13px">'
    if data.count(start)!=1:
        raise RuntimeError("Expected exactly one production diagnostic block")
    a=data.index(start)
    b=data.index(b'</div>',a)+len(b'</div>')
    block=data[a:b]
    for marker in (
        "Ventas · Excel originales · 2026 en adelante",
        'id="ventasQaV5Estado"',
        'vpEstadoCronVentas()',
        'href="./?historico=1"',
        'Contratos: valor nominal informativo',
    ):
        if marker.encode('utf-8') not in block:
            raise RuntimeError("Diagnostic block not identified: "+marker)
    if b'<div' in block[len(start):] or b'<script' in block:
        raise RuntimeError("Unexpected nested content in banner")
    if data[b:b+1]==b'\n': b+=1
    result=data[:a]+data[b:]
    if b'id="ventasQaV5Estado"' in result or b'vpEstadoCronVentas()' in result:
        raise RuntimeError("Unexpected remaining diagnostic")
    if not all(x in result for x in (b"vpPuedeLeerVentas()",b"ventas-excel-prod-20261210.js",b'<body class="dashboard-portal-page">')):
        raise RuntimeError("Production controls or assets missing")
    return result

if __name__=="__main__":
    src,dst=map(Path,sys.argv[1:])
    if src.resolve()==dst.resolve() or dst.exists():
        raise RuntimeError("Unsafe output")
    dst.write_bytes(remove_banner(src.read_bytes()))
