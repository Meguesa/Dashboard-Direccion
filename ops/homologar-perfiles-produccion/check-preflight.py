#!/usr/bin/env python3
"""Return 0 only for the exact authenticated positive preflight.
1: signed, real negative result. 2: transport/response is not a valid proof.
Never print raw response, login redirect URLs, proof or Graph errors.
"""
import hashlib
import hmac
import json
import os
import re
import sys
from pathlib import Path
EXPECTED_ROLES={"Direccion","FinanzasCobranza","Comercial","Marketing","Operaciones"}
EXPECTED_LISTS={"BI_Servicios","BI_Alertas","BI_Metas_Ventas","BI_Parque_Propiedades","Eventos Capillas","Eventos Parque"}
SAFE_ERROR=re.compile(r"(?:GRAPH_HTTP_\d{3}|SERVICIO_HTTP_\d{3}|DASHBOARD_[A-Z_]+|ROLE_MISMATCH|PERFILES_INCOMPLETOS|NO_VALIDADO|RESPUESTA_NO_VALIDADA)\Z")
def check(meta,body,proof,tag,report=print):
    # curl write-out fields are not trusted as JSON or shown raw.
    status,_,content_type=meta.strip().partition(" ")
    mime=content_type.split(";",1)[0].strip().lower()
    mime_label=mime if mime in {"application/json","text/html","text/plain"} else "otra/no indicada"
    report(f"Comprobación HTTP: {status if re.fullmatch('[0-9]{3}',status) else '000'}; tipo {mime_label}; {len(body)} bytes.")
    if status!="200" or mime!="application/json" or not 0<len(body)<=32768: return 2
    try:
        outer=json.loads(body)
        payload=outer["payload"];signature=outer["firma"]
        if not isinstance(payload,str) or not isinstance(signature,str):return 2
        expected=hmac.new(proof.encode(),payload.encode(),hashlib.sha256).hexdigest()
        if not hmac.compare_digest(expected,signature):return 2
        r=json.loads(payload)
    except (ValueError,TypeError,KeyError,UnicodeError):return 2
    if not isinstance(r,dict) or r.get("schema")!="JJP_DASHBOARD_PREFLIGHT_V3" or r.get("tag")!=tag:
        return 2
    if type(r.get("ok")) is not bool or type(r.get("roles")) is not bool or not isinstance(r.get("listas"),dict):return 2
    report("Entra cinco perfiles: "+("OK" if r["roles"] else "NO VALIDADO"))
    lists=r["listas"]
    for name in sorted(EXPECTED_LISTS):
        report(f"{name}: {'OK' if lists.get(name) is True else 'NO DISPONIBLE'}")
    errors=r.get("errores")
    if isinstance(errors,dict):
        for name,label in errors.items():
            if name in EXPECTED_LISTS|{"roles"} and isinstance(label,str) and SAFE_ERROR.fullmatch(label):
                report(f"Diagnóstico {name}: {label}")
    counts=r.get("perfiles")
    if not (r["ok"] is True and r["roles"] is True and isinstance(counts,dict) and set(counts)==EXPECTED_ROLES and all(type(i) is int and i>0 for i in counts.values()) and set(lists)==EXPECTED_LISTS and all(v is True for v in lists.values())):
        return 1
    return 0
def self_test():
    tag="123-1";proof="a"*64;valid={"schema":"JJP_DASHBOARD_PREFLIGHT_V3","tag":tag,"ok":True,"roles":True,"listas":{x:True for x in EXPECTED_LISTS},"perfiles":{x:1 for x in EXPECTED_ROLES}}
    def signed(r,key=proof):
        payload=json.dumps(r)
        return json.dumps({"payload":payload,"firma":hmac.new(key.encode(),payload.encode(),hashlib.sha256).hexdigest()}).encode()
    def call(body,meta="200 application/json"):return check(meta,body,proof,tag,lambda _x:None)
    assert call(signed(valid))==0
    assert call(b"","302 text/html")==2
    assert call(b"<html>login</html>","200 text/html")==2
    assert call(b"<html>login</html>")==2
    assert call(signed(valid,"b"*64))==2
    assert call(signed({**valid,"tag":"other"}))==2
    assert call(signed({**valid,"ok":False,"roles":False}))==1
    assert call(signed({**valid,"listas":{**valid["listas"],"Eventos Parque":False}}))==1
    assert call(signed({**valid,"perfiles":{**valid["perfiles"],"Comercial":0}}))==1
    print("OK: HTTP, HTML, firma, versión y seis fuentes; negativa autenticada nunca activa.")
if __name__=="__main__":
    if sys.argv[1:]==["--test"]: self_test();sys.exit(0)
    if len(sys.argv)!=4:sys.exit(2)
    try:sys.exit(check(Path(sys.argv[1]).read_text(),Path(sys.argv[2]).read_bytes(),os.environ["JJP_RELEASE_PROOF"],sys.argv[3]))
    except (OSError,KeyError,ValueError):print("Respuesta de validación no disponible.");sys.exit(2)
