/* KPI only: server role validation and cache; never retrieve the breakdown here. */
(() => {
  "use strict";
  if (window.__jjpMarketingKpiV1) return;
  window.__jjpMarketingKpiV1 = true;
  let card, value, note, lastKey="", lastAt=0, sequence=0, pending=false, snapshot=null;
  const money = new Intl.NumberFormat("es-MX",{style:"currency",currency:"MXN"});
  const date = new Intl.DateTimeFormat("es-MX",{dateStyle:"short",timeStyle:"short",timeZone:"America/Monterrey"});
  const month = m => typeof m==="string" && /^20\d{2}-(0[1-9]|1[0-2])$/.test(m);
  function period() {
    if (typeof window.obtenerMesesRangoSeleccionado !== "function") return null;
    const months=window.obtenerMesesRangoSeleccionado();
    if (!Array.isArray(months)||!months.length||!months.every(month)) return null;
    const start=months[0], end=months[months.length-1];
    if (start.slice(0,4)!==end.slice(0,4)||start>end) return null;
    return {start,end,key:start+"/"+end};
  }
  function show(data, unavailable=false) {
    value.textContent=Number.isFinite(data?.ventaTotalDigital)?money.format(data.ventaTotalDigital):"No disponible";
    const stamp=Date.parse(data?.verificadoUTC||"");
    note.textContent=Number.isFinite(stamp)
      ? "Excel · "+date.format(stamp)+(data.antigua||unavailable?" · actualización pendiente":"")
      : unavailable?"No se pudo consultar Marketing":"Excel · sin corte validado";
  }
  async function tick(force=false) {
    const role=window.dashboardAccess?.role;
    const server=window.JJP_DASHBOARD_SERVER_PROFILE;
    if (!role||role!==server?.role) {
      if(card) { card.classList.add("dashboard-role-hidden"); value.textContent="No disponible"; note.textContent=""; }
      snapshot=null;lastKey="";lastAt=0;sequence++;pending=false;return;
    }
    if (!card) {
      value=document.getElementById("kpiMarketingVentas");
      card=value?.closest("article");
      if (!card) return;
      // The existing renderers cannot overwrite the independent, authorized KPI.
      value.id="kpiMarketingVentasGeneral";
      value.textContent="Consultando…";
      note=document.createElement("small");
      note.setAttribute("role","status");
      note.style.cssText="display:block;font-size:11px;margin-top:5px;line-height:1.3";
      card.append(note);
      card.addEventListener("click",event=>{
        if(window.dashboardAccess?.permissions?.marketing!==true){event.preventDefault();event.stopImmediatePropagation();}
      },true);
      card.addEventListener("keydown",event=>{
        if(window.dashboardAccess?.permissions?.marketing!==true){event.preventDefault();event.stopImmediatePropagation();}
      },true);
    }
    if (window.dashboardAccess?.permissions?.marketing!==true) {
      card.removeAttribute("data-page");card.removeAttribute("role");card.removeAttribute("tabindex");
      card.classList.remove("kpi-card");
    }
    card.classList.remove("dashboard-role-hidden");
    const p=period();if(!p)return;
    const changed=p.key!==lastKey;
    if(changed){lastKey=p.key;snapshot=null;value.textContent="Consultando…";note.textContent="Excel de Marketing";pending=false;}
    if(pending||(!changed&&!force&&Date.now()-lastAt<60000))return;
    pending=true;lastAt=Date.now();const request=++sequence;
    try {
      const response=await fetch("marketing-kpi-produccion-v1.php?"+new URLSearchParams({inicio:p.start,fin:p.end}),
        {credentials:"same-origin",cache:"no-store",headers:{Accept:"application/json"},signal:AbortSignal.timeout(20000)});
      if(!response.ok) {
        if(request===sequence && [401,403].includes(response.status)) snapshot=null;
        throw new Error("HTTP "+response.status);
      }
      const d=await response.json();
      if (request!==sequence) return;
      if(d?.ok!==true||!(d.ventaTotalDigital===null||Number.isFinite(d.ventaTotalDigital))||typeof d.antigua!=="boolean")throw new Error("Respuesta no validada");
      snapshot=d;show(d);
    } catch(e) {
      // No cross-period fallback, never show zero when there is no data.
      if(request===sequence)show(snapshot,true);
    } finally {if(request===sequence)pending=false;}
  }
  const boot=()=>{void tick();setInterval(()=>{if(!document.hidden)void tick();},1000);
    document.addEventListener("visibilitychange",()=>{if(!document.hidden)void tick();});
    document.getElementById("refreshButton")?.addEventListener("click",()=>void tick(true));
    document.addEventListener("change",()=>{setTimeout(()=>void tick(),0);});
  };
  if(document.readyState==="loading")document.addEventListener("DOMContentLoaded",boot,{once:true});else boot();
})();
