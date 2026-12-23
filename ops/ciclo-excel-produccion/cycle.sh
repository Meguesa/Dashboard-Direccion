#!/usr/bin/env bash
# Coordinator from GitHub. Cron is configured once by the account owner.
set -uo pipefail
umask 077
base=/home/juanpab1/bi-ingresos-privado
php=/usr/local/bin/ea-php82
sales='__SALES_RUNNER__'
[[ -d "$base" && -x "$php" && -f "$sales" ]] || exit 2
for c in flock timeout mktemp date;do command -v "$c" >/dev/null || exit 2;done
exec 9>"$base/ciclo_excel.lock"
flock -n 9 || { echo '{"ciclo":"OCUPADO"}'; exit 0; }
start="$(date +%s)"
run="$(mktemp -d "$base/ciclo-run-XXXXXXXX")" || exit 2
trap 'rm -rf -- "$run"' EXIT
# Sequential within one cycle to avoid four heavy simultaneous XLSX parsers.
# A failure or timeout does not prevent later sources from being attempted.
run_source(){
 local area="$1" seconds="$2";shift 2
 local rc=0
 timeout --kill-after=5s "${seconds}s" "$php" "$@" > "$run/$area.json" 2> "$run/$area.err" || rc=$?
 printf '%s=%s\n' "$area" "$rc"
}
run_source ingresos 180 "$base/dashboard_excel_cycle_worker_v1.php" ingresos
run_source egresos 165 "$base/dashboard_excel_cycle_worker_v1.php" egresos
run_source marketing 260 "$base/excel-unificado-qa/marketing-cron.php"
run_source ventas 220 "$sales"
"$php" "$base/dashboard_excel_cycle_report_v1.php" "$start" "$run"
