import base64, json, os, re, sys, time
from pathlib import Path
root=Path(__file__).resolve().parent
proof=os.environ["PROOF_HASH"]
tag=os.environ["TAG"]
assert re.fullmatch(r"[a-f0-9]{64}",proof) and re.fullmatch(r"\d+-\d+",tag)
files={"dashboard_excel_cycle_worker_v1.php":"cycle-worker.php",
       "dashboard_excel_cycle_report_v1.php":"cycle-report.php",
       "dashboard_excel_cycle_v1.sh":"cycle.sh"}
payload=base64.b64encode(json.dumps({name:base64.b64encode((root/src).read_bytes()).decode() for name,src in files.items()}).encode()).decode()
source=(root/"install-cycle.template.php").read_text()
for k,v in {"PACKAGE_B64":payload,"PROOF_HASH":proof,"TAG":tag,"EXPIRES":str(int(time.time())+600)}.items():
    token="__"+k+"__"
    assert source.count(token)==1
    source=source.replace(token,v)
Path(sys.argv[1]).write_text(source)
