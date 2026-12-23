"""Build a fixed one-time cron installer and append a versioned KPI script to the router."""
import base64, hashlib, os, re, sys, time
from pathlib import Path

ROOT = Path(__file__).resolve().parent
BASE_CRON = Path("cpanel-preview-20261105/private-code/dashboard_excel_cron.php")
BASE_SHA = "b689620c971e40befc289e795ca0ee6c2bbe6046a2ab1be4d71fd5e2be30d7ab"
HASHES = {
    "MOTOR_SHA": "4108e6e9bee28e7eb60cbf4d815e206255c6cf50ad62a22d47c5cd19fe43a459",
    "EXEC_SHA": "abd27eea07a6a4c85ed52c376777d8c292f7c4dee42a439af13310ad0627e2b5",
    "SOURCES_SHA": "7374b346124b46f583da598db5b5be369a2628282f95875d18fbfcf3d80ba6b7",
    "AUTH_SHA": "35db789c029d2ad7c846d4f7bb06ad9e4e8c3cac19f271e2464261b0b6e16b4d",
}
OLD_MARKER = "JJP_MARKETING_KPI_V1"
OLD_ASSET = "marketing-kpi-produccion-v1.js"
MARKER = "JJP_MARKETING_KPI_V2"
ASSET = "marketing-kpi-produccion-v2.js"
TAG_HTML = '<script src="/dashboard/'+ASSET+'" defer></script>'
INSERT = """
/* JJP_MARKETING_KPI_V2: append only to rendered dashboard HTML. */
ob_start(static function(string $html): string {
    if (strpos($html, 'kpiMarketingVentas') === false) return $html;
    $position = strripos($html, '</body>');
    if ($position === false || strpos($html, 'marketing-kpi-produccion-v2.js') !== false) return $html;
    return substr($html,0,$position).'\n__TAG_HTML__\n'.substr($html,$position);
});
""".replace("__TAG_HTML__", TAG_HTML)

OLD_INSERT=INSERT.replace(MARKER,OLD_MARKER).replace(ASSET,OLD_ASSET)

def router(source: str) -> str:
    if OLD_MARKER in source:
        if source.count(OLD_MARKER)!=1 or source.count(OLD_INSERT.strip())!=1 or MARKER in source:
            raise ValueError("Marcador anterior no reconocido")
        return source.replace(OLD_INSERT.strip(),INSERT.strip(),1)
    if MARKER in source:
        if source.count(MARKER)!=1 or INSERT.strip() not in source:
            raise ValueError("Marcador preexistente no reconocido")
        return source
    if not source.lstrip("\ufeff \t\r\n").startswith("<?php") or len(source)<30:
        raise ValueError("Entrada PHP no reconocida")
    start=source.index("<?php")+5
    end=source.find("?>",start)
    head=source[start:end if end!=-1 else len(source)]
    if re.search(r"\bnamespace\b|\b__halt_compiler\b",head):
        raise ValueError("Entrada requiere integración específica")
    strict=re.match(r"\s*declare\s*\(\s*strict_types\s*=\s*1\s*\)\s*;",head)
    if "strict_types" in head and not strict: raise ValueError("strict_types no reconocido")
    p=start+(strict.end() if strict else 0)
    return source[:p]+INSERT+source[p:]

def main(tag: str, before: Path, out: Path):
    proof=os.environ["PROOF_HASH"]
    if not re.fullmatch(r"[0-9a-f]{64}",proof) or not re.fullmatch(r"\d+-\d+",tag):
        raise ValueError("Identificador inválido")
    out.mkdir(parents=True,exist_ok=True)
    old=BASE_CRON.read_bytes()
    if hashlib.sha256(old).hexdigest()!=BASE_SHA: raise ValueError("Cron base no coincide con GitHub certificado")
    guard=b"if(PHP_SAPI!=='cli'){http_response_code(404);exit;}\n"
    if old.count(guard)!=1: raise ValueError("Guardia CLI no reconocida")
    new=old.replace(guard,guard+(ROOT/"cron-hook.php.txt").read_bytes()+b"\n",1)
    runner=(ROOT/"marketing-cron.php").read_bytes()
    fields={**HASHES,"PROOF_HASH":proof,"TAG":tag,"EXPIRES":str(int(time.time())+900),
        **{k:base64.b64encode(v).decode() for k,v in {"OLD_B64":old,"NEW_B64":new,"RUNNER_B64":runner}.items()}}
    template=(ROOT/"install-cron.template.php").read_text()
    for k,v in fields.items():
        token="__"+k+"__"
        if template.count(token)!=1: raise ValueError("Campo no reconocido "+k)
        template=template.replace(token,v)
    (out/"installer.php").write_text(template)
    (out/"dashboard_excel_cron.php").write_bytes(new)
    (out/"index.php").write_text(router(before.read_text()))
    (out/ASSET).write_bytes((ROOT/"marketing-kpi.js").read_bytes())
    (out/"marketing-kpi-produccion-v1.php").write_bytes((ROOT/"marketing-kpi.php").read_bytes())

if __name__=="__main__":
    if len(sys.argv)==2 and sys.argv[1]=="test":
        source="<?php\ndeclare(strict_types=1);\nrequire 'dashboard.php';"
        patched=router(source)
        assert patched.index("strict_types=1")<patched.index(MARKER)<patched.index("require 'dashboard.php'")
        assert router(patched)==patched
        prior=patched.replace(INSERT.strip(),OLD_INSERT.strip())
        assert router(prior)==patched
        assert OLD_ASSET not in router(prior)
        assert source==patched.replace(INSERT,"")
        print("Router: insertion after strict_types, idempotence and preservation OK")
    else:
        main(sys.argv[1],Path(sys.argv[2]),Path(sys.argv[3]))
