"""Test the real report with a synthetic isolated private directory."""
import datetime,json,subprocess,tempfile
from pathlib import Path
root=Path(__file__).resolve().parent
now=datetime.datetime.now(datetime.timezone.utc)
start=int(now.timestamp())-2
stamp=now.isoformat(timespec="seconds")
period=subprocess.check_output(["php","-r","echo (new DateTimeImmutable('now',new DateTimeZone('America/Monterrey')))->format('Y-m');"],text=True)
year=period[:4]
with tempfile.TemporaryDirectory() as tmp:
    base=Path(tmp).resolve()
    m=base/"excel-unificado-qa";m.mkdir()
    run=base/"ciclo-run-TEST1";run.mkdir()
    report=base/"report.php"
    report.write_text((root/"cycle-report.php").read_text().replace("/home/juanpab1/bi-ingresos-privado",str(base)))
    def write(p,d):p.write_text(json.dumps(d))
    for area in ["ingresos","egresos"]:
        write(run/(area+".json"),{"area":area,"ok":True,"verificadoUTC":stamp,"incidencia":None})
    write(m/"unificado_estado.json",{"catalogos":{"marketing":{"estado":"VALIDADO"}},"fuentes":{"marketing-"+year:{"estado":"SIN_CAMBIOS"}}})
    cache=m/("xu_marketing-"+year+".json")
    write(cache,{"verificadoUTC":stamp,"data":[]})
    write(run/"ventas.json",{"build":"20261210-ejercicios-2027-1","fechaUTC":stamp,"resultados":{"2026":{"estado":"auditado"},"anuales":{"estado":"AUDITADO"}}})
    def report_run():
        p=subprocess.run(["php",str(report),str(start),str(run)],capture_output=True,text=True)
        return p.returncode,json.loads(p.stdout)
    code,d=report_run()
    assert code==0 and d["completo"] is True and len(d["fuentes"])==4
    assert (base/"cron_ventas_qa.log").exists()
    write(cache,{"verificadoUTC":"2020-01-01T00:00:00Z","data":[]})
    code,d=report_run()
    assert code==1 and d["completo"] is False and d["fuentes"]["marketing"]["ok"] is False
    assert d["fuentes"]["marketing"]["verificadoUTC"] is None
    print("Ciclo unificado: cuatro cortes acreditados; fuente atrasada no certifica el ciclo.")
