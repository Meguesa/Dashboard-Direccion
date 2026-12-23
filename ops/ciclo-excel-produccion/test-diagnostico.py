"""Exercise real PHP against synthetic states (no production files or network)."""
import datetime, hashlib, hmac, json, subprocess, tempfile
from pathlib import Path

src=Path(__file__).with_name("diagnostico.template.php").read_text()
proof="a"*64
now=datetime.datetime.now(datetime.timezone.utc)
# Use PHP's exact timezone and current period to avoid midnight drift.
month=subprocess.check_output(["php","-r","echo (new DateTimeImmutable('now',new DateTimeZone('America/Monterrey')))->format('Y-m');"],text=True)
year=month[:4]
stamp=now.isoformat(timespec="seconds")
with tempfile.TemporaryDirectory() as tmp:
    root=Path(tmp).resolve()
    m=root/"excel-unificado-qa";m.mkdir()
    def write(path,d):path.write_text(json.dumps(d),encoding="utf-8")
    active={"estado":"validado","cacheDisponible":True,"auditoria":{"validado":True},"verificadoUTC":stamp}
    write(root/"historico_estado.json",{"meses":{month:active}})
    write(root/"egresos_estado.json",{"meses":{month:active}})
    write(m/"unificado_estado.json",{"fuentes":{"marketing-"+year:{"estado":"SIN_CAMBIOS"}},"catalogos":{"marketing":{"estado":"VALIDADO"}}})
    # Intentionally oversized cache: only the metadata prefix should be read.
    with (m/("xu_marketing-"+year+".json")).open("w") as f:
        f.write('{"verificadoUTC":'+json.dumps(stamp)+',"data":"')
        for _ in range(24):f.write("x"*1048576)
        f.write('"}')
    write(root/"cron_ventas_qa.log",{"fechaUTC":stamp,"resultados":{"2026":{"estado":"sin_cambios"},"anuales":{"estado":"SIN_CAMBIOS"}}})
    probe=root/"probe.php"
    probe.write_text(src.replace("/home/juanpab1/bi-ingresos-privado",str(root)).replace("__TAG__","test").replace("__EXPIRES__",str(int(now.timestamp())+600)).replace("__PROOF_HASH__",hashlib.sha256(proof.encode()).hexdigest()))
    def invoke(init):
        return subprocess.check_output(["php","-d","memory_limit=16M","-r",init+";require "+json.dumps(str(probe))+";"],text=True)
    denied=json.loads(invoke('$_SERVER["REQUEST_METHOD"]="GET"'))
    assert denied=={"ok":False}
    # Form proof fallback, matching the successful Marketing release transport.
    envelope=json.loads(invoke('$_SERVER["REQUEST_METHOD"]="POST";$_POST["proof"]="'+proof+'"'))
    assert hmac.compare_digest(envelope["firma"],hmac.new(proof.encode(),envelope["payload"].encode(),hashlib.sha256).hexdigest())
    data=json.loads(envelope["payload"])
    assert data["ok"] is True and data["periodo"]==month
    assert data["ingresos"]["estado"]=="validado"
    assert data["egresos"]["verificadoUTC"]==stamp
    assert data["marketing"]["cacheVerificadaUTC"]==stamp
    assert data["ventas"]["estado2026"]=="sin_cambios"
    print("Diagnóstico: prueba de autenticación, firma, estados y caché grande OK")
