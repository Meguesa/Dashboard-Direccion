#!/usr/bin/env python3
"""Release the comparison control and remove the visible Marketing diagnostic."""
from pathlib import Path
import re,sys
before=Path("antes")
out=Path("release")
root=Path("ops/comparativas-produccion")
tag=sys.argv[1]
if not re.fullmatch(r"\d+-\d+",tag):raise RuntimeError("Invalid release tag")
old=(before/"activo.txt").read_text().strip()
if not re.fullmatch(r"marketing-excel-unificado-\d+-\d+\.js",old):
    raise RuntimeError("Unrecognized current Marketing asset")
new=f"dashboard-marketing-comparativas-{tag}.js"
index=(before/"index.php").read_bytes().decode("utf-8")
needle="/dashboard/"+old
if index.count(needle)!=1 or "JJP_MARKETING_EXCEL_LIVE" not in index:
    raise RuntimeError("Current production entry has changed")
marketing=(before/old).read_bytes().decode("utf-8")
# Keep the complete validated data loader and renderer. Remove only the two
# diagnostic-message creation blocks. The compact CSS also hides remnants
# produced by the older legacy view, without removing its data.
a=marketing.index('    const host=document.getElementById("pageMarketing");\n    if(!host)return;\n    let note=document.getElementById("marketingExcelQAEstado");')
b=marketing.index("\n  };\n})();",a)
if 'Origen: Excel de Marketing' not in marketing[a:b] or 'note.textContent=' not in marketing[a:b]:
    raise RuntimeError("Unexpected Marketing message block")
marketing=marketing[:a]+marketing[b:]
a=marketing.index("  function note(){")
b=marketing.index("  async function refresh(",a)
if 'marketingExcelCorteLive' not in marketing[a:b]:
    raise RuntimeError("Unexpected secondary Marketing message")
marketing=marketing[:a]+"  function note(){}\n"+marketing[b:]
if marketing.count("function note(){}")!=1 or "__jjpMarketingExcelLiveV2" not in marketing:
    raise RuntimeError("Marketing reader was not preserved")
out.mkdir(exist_ok=True)
(out/new).write_text(marketing+"\n\n"+(root/"comparativas.js").read_text(encoding="utf-8")+"\n",encoding="utf-8")
(out/"index.php").write_bytes(index.replace(needle,"/dashboard/"+new,1).encode("utf-8"))
(out/"activo.txt").write_text(new+"\n")
print("Only the Marketing diagnostic was removed; the actual entry points to one versioned asset with flexible comparison controls.")
