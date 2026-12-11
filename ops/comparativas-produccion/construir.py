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
if not re.fullmatch(r"dashboard-marketing-comparativas-\d+-\d+\.js",old):
    raise RuntimeError("Unrecognized current Marketing asset")
new=f"dashboard-marketing-comparativas-{tag}.js"
index=(before/"index.php").read_bytes().decode("utf-8")
needle="/dashboard/"+old
if index.count(needle)!=1 or "JJP_MARKETING_EXCEL_LIVE" not in index:
    raise RuntimeError("Current production entry has changed")
active=(before/old).read_bytes().decode("utf-8")
marker="/* JJP · Comparativas flexibles."
if active.count(marker)!=1 or "__jjpMarketingExcelLiveV2" not in active:
    raise RuntimeError("Existing combined asset not recognized")
marketing=active[:active.index(marker)]
# Preserve the already-functioning Marketing reader, with its banner removed.
out.mkdir(exist_ok=True)
api=f"comparativa-contratos-{tag}.php"
comparison=(root/"comparativas.js").read_text(encoding="utf-8")
if comparison.count("__CONTRATOS_API__")!=1:raise RuntimeError("Contract API marker mismatch")
(out/api).write_bytes((root/"contratos-diarios.php").read_bytes())
(out/"api.txt").write_text(api+"\n")
(out/new).write_text(marketing+"\n\n"+comparison.replace("__CONTRATOS_API__",api)+"\n",encoding="utf-8")
(out/"index.php").write_bytes(index.replace(needle,"/dashboard/"+new,1).encode("utf-8"))
(out/"activo.txt").write_text(new+"\n")
print("Only the Marketing diagnostic was removed; the actual entry points to one versioned asset with flexible comparison controls.")
