/* Static release adapter. Server authorization is required before activation. */
(() => {
  const endpoint="__API__";
  const active={marketing:false,comercial:false}, pending={}, retryAfter={};
  const canUse=area=>window.dashboardAccess?.permissions?.[area==="comercial"?"ventas":"marketing"]===true;
  const validMarketing=d=>d?.ok===true&&d.fuente==="EXCEL_UNIFICADO_MARKETING"&&d.biMarketing===false&&
    ["marketing","marketingMedios","marketingRedes","incidencias"].every(k=>Array.isArray(d[k]))&&d.marketing.length>0&&Object.keys(d.archivos||{}).length>0;
  const validCommercial=d=>d?.ok===true&&d.fuente==="EXCEL_UNIFICADO_CONCILIACION_COMERCIAL"&&
    Array.isArray(d.ventas?.["2026"]?.registros)&&Array.isArray(d.contratos?.registros2026)&&!!d.archivos;
  function installMarketing(initial){
    window.marketingExcelQA={estado:"VALIDADO",incidencias:initial.incidencias,archivos:initial.archivos};
    Object.assign(state.datos,{marketing:initial.marketing,marketingMedios:initial.marketingMedios,marketingRedes:initial.marketingRedes});
    __MARKETING_READER__
    __MARKETING_RENDERER__
  }
  function installCommercial(initial){
    __COMMERCIAL__
  }
  function load(area){
    if(active[area]||pending[area]||Date.now()<(retryAfter[area]||0)||!canUse(area)||!state?.datos)return;
    pending[area]=(async()=>{
      try{
        const mode=area==="marketing"?"datos":"integracion";
        const r=await fetch(endpoint+"?area="+area+"&modo="+mode,{credentials:"same-origin",cache:"no-store",headers:{Accept:"application/json"}});
        if(!r.ok){retryAfter[area]=Date.now()+300000;return;}
        const d=await r.json();
        if(!canUse(area)||!(area==="marketing"?validMarketing(d):validCommercial(d)))return;
        active[area]=true;
        if(area==="marketing")installMarketing(d);else installCommercial(d);
        if(typeof window.renderDashboard==="function")window.renderDashboard();
      }catch(e){
        console.warn("Dashboard Excel: fuente no activada",area);
        retryAfter[area]=Date.now()+300000;
      }finally{delete pending[area];}
    })();
  }
  const previousMarketing=renderDetalleMarketing,previousSales=renderDetalleVentas;
  renderDetalleMarketing=function(...args){const r=previousMarketing.apply(this,args);load("marketing");return r;};
  renderDetalleVentas=function(...args){const r=previousSales.apply(this,args);load("comercial");return r;};
})();