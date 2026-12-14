#!/usr/bin/env python3
"""Build an admin-only QA copy from exact current live assets; no financial data."""
import re
import sys
from pathlib import Path

MARKER = "/* JJP · Comparativas flexibles."
ROOT = Path("ops/comparativas-produccion")
BEFORE = Path("antes")
OUT = Path("qa-release")
ACTIVE_RE = r"dashboard-marketing-comparativas-[0-9]+-[0-9]+\.js"

def read(p):
    return p.read_bytes().decode("utf-8")

def active_name(index):
    matches = re.findall(r"/dashboard/(" + ACTIVE_RE + r")", index)
    if len(matches) != 1 or "JJP_MARKETING_EXCEL_LIVE" not in index:
        raise RuntimeError("Current production comparison asset not uniquely identified")
    return matches[0]

def guarded_page(index, old, new):
    # Reuse the exact existing administrator identity check; no new identities or permissions.
    auth = read(ROOT / "contratos-diarios.php")
    admin = re.findall(r"^\$admin=strtolower\(trim\(\(string\)\(portal_user\(\)\['email'\]\?\?''\)\)\)==='[^'\r\n]+';$", auth, re.M)
    if len(admin) != 1:
        raise RuntimeError("Existing administrator authorization not recognized")
    if index.count("/dashboard/" + old) != 1:
        raise RuntimeError("Unexpected index")
    result = index.replace("/dashboard/" + old, "/dashboard/" + new, 1)
    header = re.match(r"\A(?:\ufeff)?\s*<\?php\b\s*(?:declare\s*\(\s*strict_types\s*=\s*1\s*\)\s*;)?", result)
    if not header or re.search(r"\bnamespace\s+[\w\\]+|\b__halt_compiler\s*\(", result[:600]):
        raise RuntimeError("Unsupported production PHP entry")
    if "strict_types" in result[:200] and "strict_types" not in header[0]:
        raise RuntimeError("Unrecognized strict_types")
    guard = r"""
/* QA visual. Existing Portal authentication and administrator authorization. */
require_once dirname(__DIR__).'/includes/bootstrap.php';
require_once dirname(__DIR__).'/includes/portal-access.php';
portal_require_authentication();
$qaChartsContext=portal_authorization_context();
""" + admin[0].replace("$admin=", "$qaChartsAdmin=", 1) + r"""
if(!$qaChartsAdmin||empty($qaChartsContext['resolved'])||!portal_user_can_tool('dashboard',$qaChartsContext)){
    http_response_code(403);exit('Vista de pruebas restringida.');
}
if(!in_array($_SERVER['REQUEST_METHOD']??'', ['GET','HEAD'], true)){
    http_response_code(405);exit('Solo lectura.');
}
header('Cache-Control: private, no-store, max-age=0');
header('X-Robots-Tag: noindex, nofollow');
ob_start(static function(string $html):string{
    if(stripos($html,'pageMarketing')===false)return $html;
    $banner='<div role="status" style="padding:10px 20px;background:#fff3cd;color:#664d03;border-bottom:1px solid #dec991;font:14px system-ui"><strong>QA · Gráficas de comparativas</strong> — Mismas fuentes del Dashboard vigente. Vista de pruebas; no es producción.</div>';
    return preg_replace('~(<body\b[^>]*>)~i','$1'.$banner,$html,1)??$html;
});
"""
    return result[:header.end()] + "\n" + guard + "\n" + result[header.end():]

def build(tag):
    if not re.fullmatch(r"[0-9]+-[0-9]+", tag):
        raise RuntimeError("Invalid run tag")
    index = read(BEFORE / "index.php")
    old = active_name(index)
    live = read(BEFORE / old)
    if live.count(MARKER) != 1 or "__jjpMarketingExcelLiveV2" not in live:
        raise RuntimeError("Current combined Marketing asset not recognized")
    prefix, comparison = live.split(MARKER, 1)
    comparison = MARKER + comparison
    apis = re.findall(r'const contractEndpoint="/dashboard/(comparativa-contratos-[0-9]+-[0-9]+\.php)";', comparison)
    if len(apis) != 1:
        raise RuntimeError("Current authenticated contracts API not uniquely identified")
    api = apis[0]
    baseline = read(BEFORE / "comparativas-base.js")
    if baseline.count("__CONTRATOS_API__") != 1:
        raise RuntimeError("Baseline template not recognized")
    if comparison.strip() != baseline.replace("__CONTRATOS_API__", api).strip():
        raise RuntimeError("Live comparison code differs from tested baseline; stop to reconcile")
    candidate = read(ROOT / "comparativas.js")
    if candidate.count("__CONTRATOS_API__") != 1 or candidate.count(MARKER) != 1 or "function comparisonSeries(" not in candidate:
        raise RuntimeError("QA chart candidate not recognized")
    new = "dashboard-graficas-comparativas-qa-" + tag + ".js"
    page = "dashboard-comparativas-qa-" + tag + ".php"
    OUT.mkdir(exist_ok=True)
    # Keep the Marketing part byte-for-byte and use the existing API, not a second endpoint.
    (OUT / new).write_bytes((prefix + candidate.replace("__CONTRATOS_API__", api).rstrip() + "\n").encode("utf-8"))
    (OUT / page).write_bytes(guarded_page(index, old, new).encode("utf-8"))
    (OUT / "asset.txt").write_text(new + "\n")
    (OUT / "page.txt").write_text(page + "\n")
    print("QA built from verified live entry and exact comparison baseline. Existing API and Marketing unchanged.")

if __name__ == "__main__":
    if sys.argv[1] == "inventory":
        print(active_name(read(BEFORE / "index.php")))
    elif sys.argv[1] == "build":
        build(sys.argv[2])
    else:
        raise SystemExit(1)
