/* Presentación únicamente. Reutiliza las lecturas autorizadas del dashboard. */
(() => {
  "use strict";
  if(window.__jjpKpiFechasV1)return;
  window.__jjpKpiFechasV1=true;
  const date=new Intl.DateTimeFormat("es-MX",{dateStyle:"short",timeStyle:"short",timeZone:"America/Monterrey"});
  const parse=v=>typeof v==="number"?v:typeof v==="string"?Date.parse(v):NaN;
  const stamp=v=>Number.isFinite(v)&&v>0&&v<=Date.now()+60000;
  const unavailable="Excel · sin corte validado";
  const label=(times,pending=false)=>"Excel · "+date.format(Math.min(...times))+(pending?" · actualización pendiente":"");
  function finance(source,months,kind,memory){
    if(!source||source.cargando||
       source.fuente!==(kind==="ingresos"?"EXCEL_ORIGINAL":"EXCEL_ORIGINAL_EGRESOS")||
       source[kind==="ingresos"?"biIngresos":"biEgresos"]!==false)return unavailable;
    const times=[];let pending=!!source.error;
    for(const k of months){
      const m=source.meses?.[k];
      if(m?.cacheDisponible!==true||m.auditoria?.validado!==true)return unavailable;
      const stale=!!(m.antigua||m.error||m.nuevaVersionPendiente||String(m.estado||"").startsWith("ultima_validada"));
      pending||=stale;
      // A failed detail load can leave the manifest ahead of the displayed rows.
      // Use the actual in-memory snapshot when available, never a failed attempt.
      const cached=memory?.get(k);
      const failed=!!(m.error||m.nuevaVersionPendiente||String(m.estado||"").startsWith("ultima_validada"));
      const t=parse(failed
        ? (cached?.verificadoUTC||cached?.generadoUTC)
        : m.verificadoUTC||m.datosVerificadosUTC||m.generadoUTC);
      if(!stamp(t))return "Excel · actualización pendiente";
      times.push(t);
    }
    return label(times,pending);
  }
  function sales(reader,months){
    const s=reader?.state;
    if(months.some(k=>Number(k.slice(0,4))<2026))return "Ventas · sin corte Excel validado para el periodo";
    if(!s||!months.every(k=>s.months?.has(k)&&s.manifest?.meses?.[k]?.auditoria?.validado===true))return unavailable;
    const times=months.map(k=>k.startsWith("2026-")?parse(s.stamp):parse(s.manifest.meses[k].verificadoUTC));
    if(!times.every(stamp))return "Excel · fecha de verificación no disponible";
    return label(times,!reader.available(months))+" · Previsión; UI: Operaciones";
  }
  const cards={ingresos:"kpiIngresos",egresos:"kpiEgresos",ventas:"kpiVentas"};
  function update(){
    const role=window.dashboardAccess?.role;
    const authorized=!!role&&role===window.JJP_DASHBOARD_SERVER_PROFILE?.role;
    const selected=typeof window.obtenerMesesRangoSeleccionado==="function"?window.obtenerMesesRangoSeleccionado():null;
    const months=Array.isArray(selected)&&selected.length&&selected.every(k=>typeof k==="string"&&/^20\d{2}-(0[1-9]|1[0-2])$/.test(k))?selected:null;
    for(const [kind,id] of Object.entries(cards)){
      const card=document.getElementById(id)?.closest("article");
      if(!card)continue;
      if(!authorized||window.dashboardAccess?.permissions?.[kind]!==true){card.removeAttribute("title");continue;}
      let title=unavailable;
      if(months){
        if(kind==="ventas")title=sales(window.JJPVentasQaV5,months);
        else if(kind==="ingresos")title=finance(window.ingresosExcelEstado,months,kind,
          typeof ingresosExcelMemoria!=="undefined"?ingresosExcelMemoria:null);
        else title=finance(window.egresosExcelEstado,months,kind,
          typeof egresosExcelMemoria!=="undefined"?egresosExcelMemoria:null);
      }
      if(card.title!==title)card.title=title;
    }
  }
  const boot=()=>{
    update();
    // UI-only: no fetch, Excel/Graph reads, or independent data refresh.
    setInterval(()=>{if(!document.hidden)update();},1000);
    document.addEventListener("visibilitychange",()=>{if(!document.hidden)update();});
    document.addEventListener("change",()=>setTimeout(update,0));
    document.addEventListener("pointerover",e=>{
      if(e.target?.closest?.("article"))update();
    });
  };
  if(document.readyState==="loading")document.addEventListener("DOMContentLoaded",boot,{once:true});
  else boot();
})();
