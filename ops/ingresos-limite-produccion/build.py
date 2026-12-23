import os,sys,time,re,base64
from pathlib import Path
root=Path(__file__).resolve().parent
tag=os.environ["TAG"]
proof=os.environ["PROOF_HASH"]
assert re.fullmatch(r"\d+-\d+",tag) and re.fullmatch(r"[a-f0-9]{64}",proof)
src=(root/"install.template.php").read_text()
tokens={"TAG":tag,"BACKUP_TAG":tag,"EXPIRES":str(int(time.time())+600),"PROOF_HASH":proof}
for name in ["before","after"]:
    tokens[name.upper()+"_B64"]=base64.b64encode((root/("snapshot-"+name+".php.txt")).read_bytes()).decode()
for k,v in tokens.items():
    marker="__"+k+"__"
    assert src.count(marker)==1
    src=src.replace(marker,v)
Path(sys.argv[1]).write_text(src)
