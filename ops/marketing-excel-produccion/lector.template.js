/* Direct Marketing connection for the active production Dashboard.
   Read-only authenticated API, one request for the three Marketing datasets. */
(() => {
  if(window.__jjpMarketingExcelLiveV2)return;
  window.__jjpMarketingExcelLiveV2=true;
  const endpoint="/dashboard/datos-excel-unificado-20261211-v1.php?area=marketing&modo=datos";
  const datasets=["marketing","marketingMedios","marketingRedes"];
  const permitted=()=>window.dashboardAccess?.permissions?.marketing===true;
  const ready=()=>window.state?.datos&&typeof window.renderDashboard==="function"&&
    ["obtenerMarketingSharePoint","obtenerMarketingMediosSharePoint","obtenerMarketingRedesSharePoint","renderDetalleMarketing"].every(k=>typeof window[k]==="function");
  let snapshot=null,inFlight=null,lastAttempt=0,validUntil=0,installed=false,enhanced=false;
  function valid(d){
    return d?.ok===true&&d.fuente==="EXCEL_UNIFICADO_MARKETING"&&d.biMarketing===false&&
      datasets.every(k=>Array.isArray(d[k]))&&d.marketing.length>0&&Array.isArray(d.incidencias)&&
      d.archivos&&Object.keys(d.archivos).length>0;
  }
  function status(d,stale=false){
    const archives=Object.fromEntries(Object.entries(d.archivos||{}).map(([k,v])=>[k,stale?{...v,antigua:true}:v]));
    window.marketingExcelQA={estado:"VALIDADO",incidencias:d.incidencias,archivos:archives};
  }
  function apply(d,stale=false){
    if(!permitted()||!valid(d)||!window.state?.datos)return false;
    for(const k of datasets)window.state.datos[k]=d[k];
    status(d,stale);return true;
  }
  async function get(force=false){
    if(!permitted())return null;
    if(inFlight)return inFlight;
    const now=Date.now();
    if(!force&&snapshot&&now<validUntil)return snapshot;
    if(now-lastAttempt<20000)return snapshot;
    lastAttempt=now;
    inFlight=(async()=>{
      try{
        const r=await fetch(endpoint,{credentials:"same-origin",cache:"no-store",headers:{Accept:"application/json"}});
        if(!r.ok)throw new Error("HTTP "+r.status);
        const d=await r.json();
        if(!valid(d)||!permitted())throw new Error("Datos de Marketing no certificados");
        snapshot=d;validUntil=Date.now()+60000;status(d);
        return d;
      }catch(e){
        console.warn("Marketing: no fue posible consultar el Excel",e);
        if(snapshot&&permitted()){status(snapshot,true);return snapshot;}
        return null;
      }
    })();
    try{return await inFlight;}finally{inFlight=null;}
  }
  function enhance(){
    if(enhanced)return;
    const required=["sumarMarketingCampo","calcularMarketingCostoPorLead","calcularMarketingCostoPorVenta","calcularMarketingRoi","obtenerResumenMarketingMes","agruparMarketingMedios","agruparMarketingRedes","formatoMoneda","formatoNumero","formatoPorcentaje","formatoNumeroMarketing","formatoMultiploMarketing","renderTablaMarketingVentaMeta","renderGraficaMarketingVentaMeta","renderResumenMarketingRedes","renderDetalleMarketing","obtenerMesesDelAnioSeleccionado","renderEstatusMetaMarketing","obtenerEstatusMetaMarketing","escaparHtml","setText","renderTablaMarketingRedes"];
    if(!required.every(k=>typeof window[k]==="function"))return;
    if(document.getElementById("marketingExcelQAEstado")){enhanced=true;return;}
    const original=window.renderDetalleMarketing;
    __RENDERER__
    const patched=window.renderDetalleMarketing;
    // A renderer incompatibility must never interrupt the rest of Dashboard.
    window.renderDetalleMarketing=function(...args){
      if(!permitted()||!snapshot)return original.apply(this,args);
      apply(snapshot,Date.now()>=validUntil);
      try{return patched.apply(this,args);}catch(e){
        console.warn("Marketing: render detallado no compatible",e);
        return original.apply(this,args);
      }
    };
    enhanced=true;
  }
  function note(){
    if(enhanced||!permitted()||!snapshot)return;
    const host=document.getElementById("pageMarketing");if(!host)return;
    let el=document.getElementById("marketingExcelCorteLive");
    if(!el){el=document.createElement("p");el.id="marketingExcelCorteLive";el.style.cssText="font-size:13px;color:#52645d;margin:8px 0";host.prepend(el);}
    const times=Object.values(snapshot.archivos).map(a=>a.verificadoUTC).filter(Boolean).sort();
    el.textContent="Origen: Excel de Marketing · última caché validada"+(times.length?" · "+new Date(times[0]).toLocaleString("es-MX",{timeZone:"America/Monterrey"}):"")+". Los datos pueden estar pendientes de actualización.";
  }
  async function refresh(force=false){
    if(!installed||!permitted())return;
    const d=await get(force);if(!d||!apply(d,Date.now()>=validUntil))return;
    enhance();
    try{window.renderDashboard();note();}catch(e){console.warn("Marketing: actualización visual pendiente",e);}
  }
  function install(){
    if(installed||!ready())return false;
    installed=true;
    const readers={marketing:"obtenerMarketingSharePoint",marketingMedios:"obtenerMarketingMediosSharePoint",marketingRedes:"obtenerMarketingRedesSharePoint"};
    for(const [field,name] of Object.entries(readers)){
      const prior=window[name];
      window[name]=async function(...args){
        const d=permitted()?await get():null;
        if(d&&permitted())return d[field];
        return prior.apply(this,args);
      };
    }
    // Protect against other installed readers restoring the previous BI snapshot.
    if(typeof window.cargarDatosSharePoint==="function"){
      const prior=window.cargarDatosSharePoint;
      window.cargarDatosSharePoint=async function(...args){
        const result=await prior.apply(this,args);
        const d=permitted()?await get():null;
        if(result&&d&&permitted())for(const k of datasets)result[k]=d[k];
        return result;
      };
    }
    if(typeof window.configurarAccesoDashboardDesdeCuenta==="function"){
      const prior=window.configurarAccesoDashboardDesdeCuenta;
      window.configurarAccesoDashboardDesdeCuenta=function(...args){
        const r=prior.apply(this,args);
        if(permitted())void refresh();else{snapshot=null;validUntil=0;}
        return r;
      };
    }
    const originalRender=window.renderDashboard;
    window.renderDashboard=function(...args){
      if(snapshot&&permitted())apply(snapshot,Date.now()>=validUntil);
      const result=originalRender.apply(this,args);
      if(permitted()&&!snapshot&&!inFlight)void refresh();
      note();return result;
    };
    if(permitted())void refresh();
    return true;
  }
  function boot(){
    if(install())return;
    let attempts=0;
    const timer=setInterval(()=>{if(install()||++attempts>=40)clearInterval(timer);},250);
  }
  if(document.readyState==="loading")document.addEventListener("DOMContentLoaded",boot,{once:true});
  else boot();
  // No server-side scheduler is created here. This only reads the existing cache.
  setInterval(()=>{if(installed&&permitted()&&!document.hidden)void refresh(true);},900000);
  document.addEventListener("visibilitychange",()=>{if(installed&&permitted()&&!document.hidden&&Date.now()>=validUntil)void refresh();});
})();