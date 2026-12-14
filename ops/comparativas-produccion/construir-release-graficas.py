#!/usr/bin/env python3
"""Promote the exact tested QA asset; preserve the current live entry and API."""
from pathlib import Path
import re, sys

BEFORE=Path("antes")
OUT=Path("release")
QA_ASSET="dashboard-graficas-comparativas-qa-49327707179-1.js"
MARKER="/* JJP · Comparativas flexibles."
BASELINE=BEFORE/"comparativas-base.js"
CANDIDATE=Path("ops/comparativas-produccion/comparativas.js")

def read(p):
    return p.read_bytes().decode("utf-8")

def active_name(index):
    matches=re.findall(r"/dashboard/(dashboard-marketing-comparativas-[0-9]+-[0-9]+\.js)",index)
    if len(matches)!=1 or "JJP_MARKETING_EXCEL_LIVE" not in index:
        raise RuntimeError("Current production asset not uniquely identified")
    return matches[0]

def build(tag):
    if not re.fullmatch(r"[0-9]+-[0-9]+",tag):
        raise RuntimeError("Invalid release tag")
    index=read(BEFORE/"index.php")
    old=active_name(index)
    live=read(BEFORE/old)
    if live.count(MARKER)!=1 or "__jjpMarketingExcelLiveV2" not in live:
        raise RuntimeError("Live combined asset not recognized")
    prefix,previous=live.split(MARKER,1)
    previous=MARKER+previous
    api=re.findall(r'const contractEndpoint="/dashboard/(comparativa-contratos-[0-9]+-[0-9]+\.php)";',previous)
    if len(api)!=1:
        raise RuntimeError("Existing authenticated contracts API not identified")
    baseline=read(BASELINE)
    candidate=read(CANDIDATE)
    if baseline.count("__CONTRATOS_API__")!=1 or candidate.count("__CONTRATOS_API__")!=1:
        raise RuntimeError("Contract endpoint marker mismatch")
    if previous.strip()!=baseline.replace("__CONTRATOS_API__",api[0]).strip():
        raise RuntimeError("Live comparison differs from the approved base. Do not overwrite.")
    if candidate.count(MARKER)!=1 or "function comparisonChartModel(" not in candidate:
        raise RuntimeError("Candidate is not the approved chart version")
    built=(prefix+candidate.replace("__CONTRATOS_API__",api[0]).rstrip()+"\n").encode("utf-8")
    tested=(BEFORE/QA_ASSET).read_bytes()
    if built!=tested:
        raise RuntimeError("Candidate does not match the exact QA asset. Do not publish.")
    new="dashboard-marketing-comparativas-"+tag+".js"
    needle="/dashboard/"+old
    if index.count(needle)!=1:
        raise RuntimeError("Unexpected index reference count")
    OUT.mkdir(exist_ok=True)
    (OUT/new).write_bytes(tested)
    (OUT/"index.php").write_bytes(index.replace(needle,"/dashboard/"+new,1).encode("utf-8"))
    (OUT/"asset.txt").write_text(new+"\n")
    (OUT/"previous.txt").write_text(old+"\n")
    print("Exact QA asset confirmed. Existing Marketing prefix and contracts API preserved; only one index reference changes.")

if __name__=="__main__":
    if sys.argv[1]=="inventory":
        print(active_name(read(BEFORE/"index.php")))
    elif sys.argv[1]=="build":
        build(sys.argv[2])
    else:
        raise SystemExit(1)
