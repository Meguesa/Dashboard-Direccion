// Compare actual reviewed helper scripts with the consolidated output in a
// loading-DOM environment. This does not claim authenticated UI equivalence.
const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const vm = require("node:vm");
const [sourceDir, outputDir] = process.argv.slice(2);
const originals = [
  "dashboard-table-tools.js",
  "dashboard-history-refresh.js",
  "dashboard-current-time.js",
  "dashboard-annual-history.js"
];
const consolidated = ["dashboard-tablas-refresco.js", "dashboard-tiempo-historico.js"];
function snapshot(dir, names) {
  const trace = [];
  const window = { reportError(error) { throw error; } };
  const document = {
    readyState: "loading",
    addEventListener(event, callback, options) {
      trace.push([event, callback.name, Boolean(options?.once)]);
    }
  };
  const ctx = vm.createContext({ window, document, console });
  for (const name of names) new vm.Script(fs.readFileSync(path.join(dir, name), "utf8"), { filename: name }).runInContext(ctx, { timeout: 1000 });
  return { trace, keys: Object.keys(window).sort() };
}
assert.deepEqual(snapshot(sourceDir, originals), snapshot(outputDir, consolidated));
console.log("PASS: los modulos reales conservan registro de eventos y estado inicial.");
