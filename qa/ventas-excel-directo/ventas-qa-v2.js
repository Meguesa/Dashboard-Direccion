/* QA aislada: lee exclusivamente el snapshot autenticado de los Excel de Ventas.
 * Los importes UI y metas de Direccion siguen las funciones del Dashboard vigente.
 * No hay fallback a BI_Ventas ni persistencia de filas de Ventas en el navegador. */
(function(root) {
  "use strict";
  const MONTHS=Array.from({length:12},(_,i)=>"2026-"+String(i+1).padStart(2,"0"));
  const moneyFields=["serviciosAf","serviciosCh","tsTsc","propiedades","nichos","totalUnidades"];
  const cents=v=>typeof v==="number"&&Number.isFinite(v)&&v>=0?Math.round(v*100):null;
  const state={manifest:null,months:new Set(),errors:{},stamp:0,rows:[]};
  let current=null;
  function invalidate(error) {
    state.manifest=null;state.months=new Set();state.rows=[];state.stamp=0;state.errors={general:String(error)};
    current=null;
    return [];
  }
  function fresh() {
    return state.stamp>0 && Date.now()>=state.stamp && Date.now()-state.stamp<=1800000;
  }
  function validateManifest(m) {
    const stamp=Date.parse(m?.verificadoUTC);
    if(!m||m.validado!==true||m.fuente!=="EXCEL_ORIGINAL_VENTAS"||m.biVentas!==false||
       m.soloLectura!==true||!m.meses||!(/^[a-f0-9]{64}$/).test(m.version||"")||
       !Number.isFinite(stamp)||stamp>Date.now()||Date.now()-stamp>1800000)
      throw new Error("Manifiesto Excel ausente, invalido o vencido.");
    return stamp;
  }
  function validateDetail(d,m,k) {
    const st=m.meses[k];
    if(!st?.cacheDisponible||st.auditoria?.validado!==true||
       d?.validado!==true||d.version!==m.version||d.mes!==k||
       d.fuente!=="EXCEL_ORIGINAL_VENTAS"||d.noSumarContratos!==true||
       !d.auditoria?.validado||!Array.isArray(d.ventas)||!Array.isArray(d.contratos))
      throw new Error("Detalle no conciliado "+k);
    const keys=new Set(),advisors=new Set();let total=0;
    for(const r of d.ventas){
      const key=String(r.id||""),a=String(r.asesor||"").normalize("NFD").replace(/[\u0300-\u036f]/g,"").trim().toUpperCase().replace(/\s+/g," ");
      if(!key||keys.has(key)||!a||advisors.has(a)||r.mes!==k||
         r.fuente!=="Ventas 2026"||r.fuenteOrigen!=="excel_original_ventas"||
         r.tipoRegistro!=="Mensual"||cents(r.montoVenta)===null||
         moneyFields.some(f=>typeof r[f]!=="number"||!Number.isFinite(r[f])||r[f]<0)||
         (r.metaMensual!==null&&cents(r.metaMensual)===null))
        throw new Error("Fila comercial invalida o duplicada "+k);
      keys.add(key);advisors.add(a);total+=cents(r.montoVenta);
    }
    if(d.ventas.length!==st.auditoria.registros||d.ventas.length!==d.auditoria.registros||
       total!==st.auditoria.ventasCentavos||total!==d.auditoria.ventasCentavos)
      throw new Error("Total comercial no coincide con columna G "+k);
    for(const r of d.contratos) {
      const key=String(r.id||"");
      if(!key||keys.has(key)||r.mes!==k||r.fuente!=="CONTRATOS"||
         r.fuenteOrigen!=="excel_original_contratos"||r.aportaTotalComercial!==false||
         r.montoVenta!==null||r.total!==null||!r.numeroContrato||
         !["LOTES","CHURUBUSCO","AGUA FRIA"].includes(r.hojaOrigen)||
         typeof r.fechaContrato!=="string"||!r.fechaContrato.startsWith(k+"-")||
         !/^\d{4}-\d{2}-\d{2}$/.test(r.fechaContrato))
        throw new Error("Contrato invalido o aditivo "+k);
      keys.add(key);
    }
    if(d.contratos.length!==st.contratosUnicosNoRepetidos||
       d.contratos.length!==d.contratosUnicosNoRepetidos)
      throw new Error("Conteo contractual no conciliado "+k);
    return d.ventas.concat(d.contratos);
  }
  async function get(url) {
    const r=await fetch(url,{credentials:"same-origin",cache:"no-store",headers:{Accept:"application/json"}});
    if(!r.ok)throw new Error("HTTP "+r.status);
    return await r.json();
  }
  async function load() {
    try {
      const m=await get("ventas-excel.php?modo=manifest"),stamp=validateManifest(m);
      if(current?.version===m.version&&current.complete){
        state.manifest=m;state.stamp=stamp;return state.rows.slice();
      }
      const rows=[],months=new Set(),errors={};
      for(let i=0;i<MONTHS.length;i+=3) {
        await Promise.all(MONTHS.slice(i,i+3).map(async k=>{
          try {
            if(!m.meses[k]?.cacheDisponible)throw new Error("Mes sin validacion");
            const d=await get("ventas-excel.php?modo=detalle&mes="+encodeURIComponent(k));
            if(d.version!==m.version)throw new Error("VERSION_CAMBIO");
            const valid=validateDetail(d,m,k);
            rows.push(...valid);months.add(k);
          } catch(e){errors[k]=e.message;}
        }));
      }
      const after=await get("ventas-excel.php?modo=manifest");
      const verified=validateManifest(after);
      if(after.version!==m.version||Object.values(errors).includes("VERSION_CAMBIO"))
        throw new Error("Version cambio durante lectura");
      state.manifest=after;state.stamp=verified;state.months=months;
      state.rows=rows;state.errors=errors;
      current={version:after.version,complete:months.size===12};
      return rows.slice();
    } catch(e) {return invalidate(e.message);}
    finally {status();}
  }
  function available(period) {
    const keys=Array.isArray(period)?period:[period];
    return fresh()&&keys.length>0&&keys.every(k=>state.months.has(k));
  }
  function priorMonth(k) {
    if(!fresh()||!state.manifest||!/^2025-\d\d$/.test(k))return null;
    const st=state.manifest.meses["2026-"+k.slice(-2)];
    if(st?.referencia2025MesCompleto!==true||!Number.isSafeInteger(st.ventas2025Centavos)||
       !Number.isSafeInteger(st.uiVentas2025Centavos))return null;
    return {prevision:st.ventas2025Centavos/100,ui:st.uiVentas2025Centavos/100};
  }
  function status() {
    if(typeof document==="undefined")return;
    const el=document.getElementById("ventasQaV2Estado");
    if(!el)return;
    el.textContent=fresh()?
      "Excel directo: "+state.months.size+"/12 meses validados. UI: Operaciones. Metas Dirección: fuente vigente. "+
      (state.months.size!==12?"Meses pendientes: "+Object.keys(state.errors).join(", "):"Version verificada.") :
      "Ventas Excel no disponible o vencido. Revalida Graph. Sin sustitucion por BI_Ventas.";
  }
  async function revalidate() {
    const button=document.getElementById("ventasQaV2Revalidar");
    if(button)button.disabled=true;
    try{
      const r=await fetch("ventas-excel.php?modo=revalidar",{method:"POST",credentials:"same-origin",cache:"no-store",
        body:new URLSearchParams({csrf:root.VENTAS_QA_CSRF})});
      if(!r.ok)throw new Error("Revalidacion HTTP "+r.status);
      const d=await r.json();
      if(!["auditado","sin_cambios"].includes(d.estado))throw new Error("No se verifico el Excel");
      current=null;
      await root.actualizarDatosDashboard({modoCarga:"completa"});
    } catch(e) { invalidate(e.message);status(); if(typeof root.renderDashboard==="function")root.renderDashboard(); }
    finally {if(button)button.disabled=false;}
  }
  root.JJPVentasQaV2={load,available,priorMonth,status,revalidate,validateDetail,validateManifest,
    get state(){return state;}};
  if(typeof document!=="undefined")document.addEventListener("DOMContentLoaded",()=>{
    document.getElementById("ventasQaV2Revalidar")?.addEventListener("click",revalidate);status();
  });
})(typeof window!=="undefined"?window:globalThis);
