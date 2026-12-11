/* QA: existing unified Excel cache only; all three datasets come from one response. */
(() => {
  let request = null;
  function start() {
    window.marketingExcelQA = { estado: "CARGANDO", incidencias: [], archivos: {} };
    request = (async () => {
      try {
        const r = await fetch("__MARKETING_API__?area=marketing&modo=datos", {credentials:"same-origin",cache:"no-store",headers:{Accept:"application/json"}});
        if (!r.ok) throw new Error("HTTP " + r.status);
        const d = await r.json();
        if (!d.ok || d.fuente !== "EXCEL_UNIFICADO_MARKETING" || d.biMarketing !== false ||
            !["marketing","marketingMedios","marketingRedes","incidencias"].every(k => Array.isArray(d[k])) ||
            !d.marketing.length || !d.archivos || !Object.keys(d.archivos).length) throw new Error("Respuesta no certificada");
        window.marketingExcelQA = {estado:"VALIDADO",incidencias:d.incidencias,archivos:d.archivos};
        return d;
      } catch(e) {
        console.warn("Marketing Excel QA no disponible",e);
        window.marketingExcelQA = {estado:"NO_DISPONIBLE",incidencias:[],archivos:{}};
        return {marketing:[],marketingMedios:[],marketingRedes:[]};
      }
    })();
    return request;
  }
  obtenerMarketingSharePoint = async function(){return (await start()).marketing;};
  obtenerMarketingMediosSharePoint = async function(){return (await (request || start())).marketingMedios;};
  obtenerMarketingRedesSharePoint = async function(){return (await (request || start())).marketingRedes;};
})();