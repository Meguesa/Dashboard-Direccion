#!/usr/bin/env python3
"""Attach a versioned static Marketing script to the actual production entry."""
from pathlib import Path
import re,sys

root=Path("ops/marketing-excel-produccion")
before=Path("antes")
out=Path("release")
out.mkdir(exist_ok=True)
tag=sys.argv[1]
if not re.fullmatch(r"\d+-\d+",tag):raise RuntimeError("Invalid release identifier")
asset=f"marketing-excel-unificado-{tag}.js"
name=(before/"entrada.txt").read_text().strip()
if not re.fullmatch(r"(?:index|dashboard)[A-Za-z0-9_.-]*\.php",name):raise RuntimeError("Production entry outside allowed scope")
entry=before/name
raw=entry.read_bytes()
s=raw.decode("utf-8")
if not s.lstrip("\ufeff \t\r\n").startswith("<?php") or len(raw)<30:
    raise RuntimeError("Production PHP entry not recognized")
if "JJP_MARKETING_EXCEL_LIVE" in s:raise RuntimeError("Marketing release already attached")
script=(root/"lector.template.js").read_text()
marker="__RENDERER__"
if script.count(marker)!=1:raise RuntimeError("Renderer marker mismatch")
script=script.replace(marker,(root/"render.js").read_text())
(out/asset).write_text(script,encoding="utf-8")
# Literal insertion when the live entry owns its HTML; otherwise capture only
# its rendered Dashboard HTML. Do not change auth/session, existing scripts or data.
taghtml=f'<script src="/dashboard/{asset}" defer></script>'
if re.search(r'</body\s*>',s,re.I) and re.search(r'id\s*=\s*["\x27]pageMarketing["\x27]',s):
    if len(re.findall(r'</body\s*>',s,re.I))!=1:raise RuntimeError("Ambiguous body tag")
    s=re.sub(r'</body\s*>',lambda m:'<!-- JJP_MARKETING_EXCEL_LIVE -->\n'+taghtml+'\n'+m[0],s,count=1,flags=re.I)
else:
    start=s.index("<?php")+5
    end=s.find("?>",start)
    if end==-1:end=len(s)
    header=s[start:end]
    if re.search(r'\bnamespace\b|\b__halt_compiler\b',header):raise RuntimeError("Entry requires manual integration")
    strict=re.match(r'\s*declare\s*\(\s*strict_types\s*=\s*1\s*\)\s*;',header)
    if "strict_types" in header and not strict:
        raise RuntimeError("Unrecognized strict_types declaration")
    pos=start+(strict.end() if strict else 0)
    insert=("""
/* JJP_MARKETING_EXCEL_LIVE: add only the versioned static Marketing reader
   to the rendered Dashboard page. Authentication and all existing output stay intact. */
ob_start(static function(string $html): string {
    if (stripos($html, '</body>') === false || strpos($html, 'pageMarketing') === false) return $html;
    $position = strripos($html, '</body>');
    if ($position === false) return $html;
    return substr($html, 0, $position) . '\\n__SCRIPT__\\n' . substr($html, $position);
});
""").replace("__SCRIPT__",taghtml)
    s=s[:pos]+insert+s[pos:]
(out/name).write_bytes(s.encode("utf-8"))
(out/"asset.txt").write_text(asset+"\n")
print("Marketing static reader attached to current production entry:",name)
