"""Append a versioned display-only asset to the current authenticated router."""
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parent
sys.path.insert(0, str(ROOT.parent / "marketing-kpi-produccion"))
import build as marketing
ASSET = "kpi-fechas-produccion-v1.js"
MARKER = "JJP_KPI_FECHAS_V1"
INSERT = """
/* JJP_KPI_FECHAS_V1: presentation-only tooltip script. */
ob_start(static function(string $html): string {
    if (strpos($html, 'kpiIngresos') === false || strpos($html, 'kpiEgresos') === false || strpos($html, 'kpiVentas') === false) return $html;
    $position = strripos($html, '</body>');
    if ($position === false || strpos($html, 'kpi-fechas-produccion-v1.js') !== false) return $html;
    return substr($html,0,$position).'\n<script src="/dashboard/kpi-fechas-produccion-v1.js" defer></script>\n'.substr($html,$position);
});
"""

def router(source):
    if marketing.MARKER not in source or source.count(marketing.INSERT.strip()) != 1:
        raise ValueError("Entrada Marketing v2 no reconocida; no sobrescribir el router")
    if MARKER in source:
        if source.count(MARKER) != 1 or source.count(INSERT.strip()) != 1:
            raise ValueError("Marcador de fechas no reconocido")
        return source
    # Outer buffer preserves the inner Marketing callback and its original bytes.
    return source.replace(marketing.INSERT.strip(), INSERT.strip()+"\n"+marketing.INSERT.strip(), 1)

if __name__ == "__main__":
    if sys.argv[1] == "test":
        old=marketing.router("<?php\ndeclare(strict_types=1);\nrequire 'dashboard.php';")
        changed=router(old)
        assert changed.replace(INSERT.strip()+"\n","",1)==old
        assert router(changed)==changed and marketing.router(changed)==changed
        assert changed.index("strict_types") < changed.index(MARKER) < changed.index(marketing.MARKER)
        print("Router: conserva Marketing v2 e idempotencia")
    else:
        output=Path(sys.argv[2]);output.mkdir(parents=True,exist_ok=True)
        (output/"index.php").write_text(router(Path(sys.argv[1]).read_text()))
        (output/ASSET).write_bytes((ROOT/"kpi-fechas.js").read_bytes())
