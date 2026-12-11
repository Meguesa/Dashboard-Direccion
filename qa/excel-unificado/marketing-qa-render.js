/* QA: preserve unavailable metrics as null, never a synthetic zero. Only Marketing. */
(() => {
  const core = ["leadsGenerados","leadsEfectivos","numeroVentas","ventaTotalDigital","inversionTotalDigital"];
  const redes = ["alcanceTotal","interacciones","seguidoresGanados","visualizaciones"];
  const medios = ["GOOGLE","FACEBOOK/INSTAGRAM","TIKTOK","YOUTUBE/VIDEO"];
  const nombresRed = ["FACEBOOK/INSTAGRAM","TIKTOK"];
  const ok = v => typeof v === "number" && Number.isFinite(v);
  const ratio = (n,d) => ok(n)&&ok(d)&&d>0?n/d:null;
  const keys = p => [...new Set((Array.isArray(p)?p:[p]).filter(m=>typeof m==="string"&&/^20\d\d-(0[1-9]|1[0-2])$/.test(m)))];
  const all = (rows,field) => rows.length && rows.every(r=>ok(r[field]))?rows.reduce((a,r)=>a+r[field],0):null;
  function sum(rows,p,field) {
    const ms=keys(p);
    if (!ms.length) return null;
    const selected=ms.map(m=>rows.filter(r=>r.mes===m));
    return selected.every(a=>a.length===1)?all(selected.map(a=>a[0]),field):null;
  }
  function summary(rows,p) {
    const s=Object.fromEntries(core.map(f=>[f,sum(rows,p,f)]));
    return {...s,conversionLeads:ratio(s.leadsEfectivos,s.leadsGenerados),
      costoPorLead:ratio(s.inversionTotalDigital,s.leadsGenerados),
      costoPorVenta:ratio(s.inversionTotalDigital,s.numeroVentas),
      roi:ratio(s.ventaTotalDigital,s.inversionTotalDigital),tieneDatos:core.some(f=>ok(s[f]))};
  }
  const main = () => state.datos.marketing || [];
  sumarMarketingCampo = (p,f) => sum(main(),p,f);
  calcularMarketingCostoPorLead = p => summary(main(),p).costoPorLead;
  calcularMarketingCostoPorVenta = p => summary(main(),p).costoPorVenta;
  calcularMarketingRoi = p => summary(main(),p).roi;
  obtenerResumenMarketingMes = p => summary(main(),p);
  agruparMarketingMedios = p => medios.filter(m=>(state.datos.marketingMedios||[]).some(r=>r.medio===m&&keys(p).includes(r.mes))).map(m=>{
    const r=(state.datos.marketingMedios||[]).filter(x=>x.medio===m);
    return {medio:m,...summary(r,p)};
  });
  agruparMarketingRedes = p => nombresRed.filter(m=>(state.datos.marketingRedes||[]).some(r=>r.red===m&&keys(p).includes(r.mes))).map(m=>{
    const rows=(state.datos.marketingRedes||[]).filter(r=>r.red===m);
    const s=Object.fromEntries(redes.map(f=>[f,sum(rows,p,f)]));
    return {red:m,...s,tasaEngagement:ratio(s.interacciones,s.alcanceTotal)};
  });
  // Keep original formatting everywhere else, including Finanzas and Ventas.
  const fmt = (fn,v,...args) => ok(v)?fn(v,...args):"—";
  const originalFormats={formatoMoneda,formatoNumero,formatoPorcentaje,formatoNumeroMarketing,formatoMultiploMarketing};
  const money=v=>fmt(originalFormats.formatoMoneda,v), number=(v,...a)=>fmt(originalFormats.formatoNumero,v,...a);
  const percent=v=>fmt(originalFormats.formatoPorcentaje,v), multiple=v=>fmt(originalFormats.formatoMultiploMarketing,v);
  const meta=m=>({metaMinima:sum(main(),m,"metaMinima"),metaMaxima:sum(main(),m,"metaMaxima")});
  renderTablaMarketingVentaMeta=function(){
    const body=document.getElementById("tablaMarketingVentaMetaBody");if(!body)return;
    body.innerHTML=obtenerMesesDelAnioSeleccionado().map(m=>{
      const r=summary(main(),m.clave),t=meta(m.clave);
      const complete=ok(r.ventaTotalDigital)&&ok(t.metaMinima)&&ok(t.metaMaxima)&&t.metaMinima>0;
      const status=complete?renderEstatusMetaMarketing(obtenerEstatusMetaMarketing(r.ventaTotalDigital,true,t)):"—";
      return "<tr><td>"+escaparHtml(m.nombre)+"</td><td>"+money(r.ventaTotalDigital)+"</td><td>"+money(t.metaMinima)+"</td><td>"+money(t.metaMaxima)+"</td><td>"+percent(ratio(r.ventaTotalDigital,t.metaMinima))+"</td><td>"+status+"</td></tr>";
    }).join("");
  };
  const oldGraph=renderGraficaMarketingVentaMeta;
  renderGraficaMarketingVentaMeta=function(){
    oldGraph();
    const chart=dashboardCharts.marketingVentaMeta;
    if(!chart)return;
    const ms=obtenerMesesDelAnioSeleccionado();
    chart.data.datasets[1].data=ms.map(m=>meta(m.clave).metaMinima);
    chart.data.datasets[2].data=ms.map(m=>meta(m.clave).metaMaxima);
    chart.update("none");
  };
  renderResumenMarketingRedes=function(p){
    const rows=agruparMarketingRedes(p);
    const totals=Object.fromEntries(redes.map(f=>[f,rows.length===nombresRed.length?all(rows,f):null]));
    for(const [id,f] of [["pageMarketingAlcanceTotal","alcanceTotal"],["pageMarketingInteracciones","interacciones"],["pageMarketingSeguidores","seguidoresGanados"],["pageMarketingVisualizaciones","visualizaciones"]]){
      setText(id,fmt(originalFormats.formatoNumeroMarketing,totals[f],0));
    }
    setText("pageMarketingEngagement",percent(ratio(totals.interacciones,totals.alcanceTotal)));
    renderTablaMarketingRedes(rows);
  };
  const previous=renderDetalleMarketing;
  renderDetalleMarketing=function(p){
    // Original synchronous table renderers use these formatters. Restore immediately.
    for(const [name,fn] of Object.entries(originalFormats))window[name]=(v,...a)=>fmt(fn,v,...a);
    try { previous(p); } finally {
      for(const [name,fn] of Object.entries(originalFormats))window[name]=fn;
    }
    const s=summary(main(),p);
    for(const [id,value,formatter] of [
      ["kpiMarketingVentas",s.ventaTotalDigital,money],["pageMarketingLeadsGenerados",s.leadsGenerados,number],
      ["pageMarketingLeadsEfectivos",s.leadsEfectivos,number],["pageMarketingCostoLead",s.costoPorLead,money],
      ["pageMarketingCostoVenta",s.costoPorVenta,money],["pageMarketingRoi",s.roi,multiple],["pageMarketingNumeroVentas",s.numeroVentas,number]
    ])setText(id,ok(value)?formatter(value):"Información no disponible");
    const host=document.getElementById("pageMarketing");
    if(!host)return;
    let note=document.getElementById("marketingExcelQAEstado");
    if(!note){note=document.createElement("div");note.id="marketingExcelQAEstado";note.setAttribute("role","status");note.style.cssText="padding:12px 16px;margin:12px 0;background:#fff3cd;color:#664d03;border-radius:8px;font-size:14px";host.prepend(note);}
    const current=window.marketingExcelQA||{}, selected=keys(p);
    const issues=(current.incidencias||[]).filter(i=>selected.includes(i.mes));
    const years=[...new Set(selected.map(m=>m.slice(0,4)))];
    const snapshots=years.map(y=>current.archivos?.[y]);
    const date=snapshots.map(x=>x?.verificadoUTC).filter(Boolean).sort()[0];
    const stale=snapshots.some(x=>!x||x.antigua);
    const partial=main().some(r=>selected.includes(r.mes)&&r.estado==="PARCIAL");
    note.textContent="Origen: Excel de Marketing, caché del motor unificado; sin listas BI. "+
      (current.estado==="VALIDADO"?"Corte verificado"+(date?" "+new Date(date).toLocaleString("es-MX",{timeZone:"America/Monterrey"}):"")+(stale?" (pendiente de actualización).":"."):"No se ha confirmado la consulta de la caché en esta sesión. ")+
      (partial?"Mes en curso: datos parciales. ":"")+
      "— = dato no disponible o no conciliado. Los indicadores por medio pueden ser estimaciones del Excel o del criterio de atribución; los totales de redes requieren cobertura completa."+
      (issues.length?" Incidencias del periodo: "+[...new Set(issues.map(i=>i.codigo.replaceAll("_"," ")))].join("; ")+".":"");
  };
})();