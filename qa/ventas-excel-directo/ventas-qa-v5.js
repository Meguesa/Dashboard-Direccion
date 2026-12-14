/* QA aislada: lee exclusivamente el snapshot autenticado de los Excel de Ventas.
 * Los importes UI y metas de Direccion siguen las funciones del Dashboard vigente.
 * No hay fallback a BI_Ventas ni persistencia de filas de Ventas en el navegador. */
(function(root) {
  "use strict";
  const monthKeys=y=>Array.from({length:12},(_,i)=>String(y)+"-"+String(i+1).padStart(2,"0"));
  const yearNow=()=>Number(new Intl.DateTimeFormat("en-CA",{year:"numeric",timeZone:"America/Monterrey"}).format(new Date()));
  const validMonth=k=>/^20\d{2}-(0[1-9]|1[0-2])$/.test(String(k));
  const yearOf=k=>Number(String(k).slice(0,4));
  const ttl=y=>y===2026||y>=yearNow()-1?1800000:86400000;
  const freshStamp=(stamp,y)=>Number.isFinite(stamp)&&stamp>0&&Date.now()>=stamp&&Date.now()-stamp<=ttl(y);
  const manifests=new Map();
  const current=new Map();
  const moneyFields=["serviciosAf","serviciosCh","tsTsc","propiedades","nichos","totalUnidades"];
  const cents=v=>typeof v==="number"&&Number.isFinite(v)&&v>=0?Math.round(v*100):null;
  const state={manifest:null,months:new Set(),errors:{},stamp:0,rows:[]};
  function invalidate(error) {
    state.manifest=null;state.months=new Set();state.rows=[];state.stamp=0;state.errors={general:String(error)};
    current.clear();manifests.clear();
    return [];
  }
  function fresh(y=2026) { return freshStamp(manifests.get(y)?.stamp,y); }
  function validateManifest(m,y=2026) {
    const stamp=Date.parse(m?.verificadoUTC);
    if(!m||m.validado!==true||m.fuente!=="EXCEL_ORIGINAL_VENTAS"||m.biVentas!==false||
       m.soloLectura!==true||!m.meses||!(/^[a-f0-9]{64}$/).test(m.version||"")||
       (y!==2026&&m.anio!==y)||!freshStamp(stamp,y)||Array.isArray(m.meses)||
       Object.keys(m.meses).some(k=>!validMonth(k)||yearOf(k)!==y))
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
         r.fuente!=="Ventas "+yearOf(k)||r.fuenteOrigen!=="excel_original_ventas"||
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
  // Read each exercise independently; an unavailable 2027 must not invalidate 2026.
  async function loadYear(y) {
    const base=y===2026?"ventas-excel.php":"ejercicios-anuales-qa.php";
    const manifestUrl=base+"?modo=manifest"+(y===2026?"":"&anio="+y);
    const m=await get(manifestUrl);
    if(y>=2027&&m?.validado===false&&m.anio===y&&m.fuente==="EXCEL_ORIGINAL_VENTAS"){
      current.delete(y);
      return {manifest:null,stamp:0,rows:[],months:new Set(),errors:{[String(y)]:"Pendiente de archivo o validación"}};
    }
    const stamp=validateManifest(m,y),cached=current.get(y);
    if(cached?.version===m.version&&cached.complete){
      return {...cached,manifest:m,stamp};
    }
    const rows=[],months=new Set(),errors={};
    const eligible=monthKeys(y).filter(k=>m.meses[k]?.cacheDisponible===true&&m.meses[k]?.auditoria?.validado===true);
    for(let i=0;i<eligible.length;i+=3){
      await Promise.all(eligible.slice(i,i+3).map(async k=>{
        try{
          const d=await get(base+"?modo=detalle&mes="+encodeURIComponent(k));
          if(d.version!==m.version)throw new Error("VERSION_CAMBIO");
          rows.push(...validateDetail(d,m,k));months.add(k);
        }catch(e){errors[k]=e.message;}
      }));
    }
    const after=await get(manifestUrl),verified=validateManifest(after,y);
    if(after.version!==m.version||Object.values(errors).includes("VERSION_CAMBIO"))
      throw new Error("Version cambio durante lectura");
    // Recheck the availability set too, not merely the hash.
    if(monthKeys(y).some(k=>!!after.meses[k]?.cacheDisponible!==!!m.meses[k]?.cacheDisponible))
      throw new Error("Disponibilidad cambio durante lectura");
    const result={manifest:after,stamp:verified,rows,months,errors,version:after.version,
      complete:eligible.length===months.size};
    current.set(y,result);return result;
  }
  let loading=null;
  async function collect(){
    const years=[2026];
    const last=Math.min(2099,Math.max(2027,yearNow()));
    for(let y=2027;y<=last;y++)years.push(y);
    const next=new Map(),rows=[],months=new Set(),errors={},merged={meses:{}};
    for(const y of years){
      try{
        const r=await loadYear(y);next.set(y,r);
        Object.assign(errors,r.errors);
        if(r.manifest){
          Object.assign(merged.meses,r.manifest.meses);
          for(const k of r.months)months.add(k);
          rows.push(...r.rows);
        }
      }catch(e){current.delete(y);errors[String(y)]=e.message;}
    }
    manifests.clear();for(const [y,r] of next)manifests.set(y,r);
    state.manifest=merged;state.stamp=manifests.get(2026)?.stamp||0;
    state.months=months;state.rows=rows;state.errors=errors;status();return rows.slice();
  }
  function load(){
    if(loading)return loading;
    loading=collect().finally(()=>{loading=null;});return loading;
  }
  function available(period) {
    const keys=Array.isArray(period)?period:[period];
    return keys.length>0&&keys.every(k=>validMonth(k)&&fresh(yearOf(k))&&state.months.has(k));
  }
  function directorGoal(period,field){
    const keys=Array.isArray(period)?period:[period];
    if(!available(keys)||new Set(keys).size!==keys.length)return NaN;
    let sum=0;
    for(const k of keys){
      const value=state.manifest?.meses?.[k]?.[field];
      if(!Number.isSafeInteger(value)||value<0||!Number.isSafeInteger(sum+value))return NaN;
      sum+=value;
    }
    return sum/100;
  }
  function priorMonth(k) {
    if(!fresh()||!state.manifest||!/^2025-\d\d$/.test(k))return null;
    const st=state.manifest.meses["2026-"+k.slice(-2)];
    if(st?.referencia2025MesCompleto!==true||!Number.isSafeInteger(st.ventas2025Centavos)||
       !Number.isSafeInteger(st.uiVentas2025Centavos))return null;
    return {prevision:st.ventas2025Centavos/100,ui:st.uiVentas2025Centavos/100};
  }
  // Se conserva el mapeo de la antigua hoja auxiliar: LOTES=propiedades,
  // CHURUBUSCO y AGUA FRIA=servicios. Es valor nominal por expediente, no
  // ingreso, venta comercial adicional ni certificacion de vigencia.
  function nominalTickets(period, esComplemento) {
    const keys=Array.isArray(period)?period:[period];
    const unavailable=()=>({propiedades:{monto:NaN,unidades:0,ticketPromedio:NaN},
      servicios:{monto:NaN,unidades:0,ticketPromedio:NaN}});
    if(!available(keys)||new Set(keys).size!==keys.length||typeof esComplemento!=="function")return unavailable();
    const expected=keys.reduce((sum,k)=>sum+state.manifest.meses[k].contratosUnicosNoRepetidos,0);
    const groups={propiedades:{centavos:0,n:0,incompleto:false},servicios:{centavos:0,n:0,incompleto:false}};
    const seen=new Set();
    for(const r of state.rows){
      if(r.fuenteOrigen!=="excel_original_contratos"||!keys.includes(r.mes))continue;
      if(!r.id||seen.has(r.id)||r.aportaTotalComercial!==false)return unavailable();
      seen.add(r.id);
      const name=r.hojaOrigen==="LOTES"?"propiedades":
        ["CHURUBUSCO","AGUA FRIA"].includes(r.hojaOrigen)?"servicios":null;
      if(!name)return unavailable();
      if(name==="propiedades"&&esComplemento(r))continue;
      const g=groups[name],value=r.importeContrato;
      if(typeof value!=="number"||!Number.isFinite(value)){g.incompleto=true;continue;}
      // Igual que el indicador historico, solo importes nominales positivos.
      if(value<=0)continue;
      const n=cents(value);
      if(!Number.isSafeInteger(n)||!Number.isSafeInteger(g.centavos+n)){g.incompleto=true;continue;}
      g.centavos+=n;g.n++;
    }
    if(!Number.isSafeInteger(expected)||seen.size!==expected)return unavailable();
    const result={};
    for(const [k,g] of Object.entries(groups)){
      result[k]={monto:g.incompleto?NaN:g.centavos/100,unidades:g.n,
        ticketPromedio:g.incompleto||g.n===0?NaN:Math.round(g.centavos/g.n)/100};
    }
    return result;
  }

  // El comparativo usa exclusivamente los importes COMERCIALES de UI en
  // ambos anos; los KPI principales de UI conservan su origen operativo.
  function commercialMonth(k) {
    if(!state.manifest||!validMonth(k)||yearOf(k)<2025)return null;
    const prior=yearOf(k)===2025,st=state.manifest.meses[prior?"2026-"+k.slice(-2):k];
    if(!st||(!prior&&!available(k))||(prior&&(!fresh(2026)||st.referencia2025MesCompleto!==true)))return null;
    const p=prior?st.ventas2025Centavos:st.auditoria?.ventasCentavos;
    const u=prior?st.uiVentas2025Centavos:st.uiVentasCentavos;
    if(!Number.isSafeInteger(p)||p<0||!Number.isSafeInteger(u)||u<0||!Number.isSafeInteger(p+u))return null;
    return {previsionCentavos:p,uiCentavos:u};
  }
  function monthAtStamp() {
    const parts=new Intl.DateTimeFormat("en-CA",{year:"numeric",month:"2-digit",timeZone:"America/Monterrey"})
      .formatToParts(new Date());
    return parts.find(p=>p.type==="year").value+"-"+parts.find(p=>p.type==="month").value;
  }
  function comparison(period) {
    const keys=(Array.isArray(period)?period:[period]).slice().sort();
    const distinct=new Set(keys),year=String(keys[0]||"").slice(0,4);
    if(!keys.length||distinct.size!==keys.length||
       keys.some(k=>!validMonth(k)||yearOf(k)<2025||!k.startsWith(year+"-")))
      return {actual:null,previous:null,comparable:false,closed:false,year:"",actualLabel:"Periodo seleccionado",previousLabel:"Periodo anterior"};
    const cutoff=monthAtStamp();
    const closed=!!cutoff&&keys.every(k=>k<cutoff);
    const past=keys.map(k=>String(Number(year)-1)+k.slice(4));
    const range=k=>k.length===1?k[0]:k[0]+" a "+k[k.length-1];
    function sum(ks) {
      let p=0,u=0;
      for(const k of ks){
        const a=commercialMonth(k);if(!a)return null;
        p+=a.previsionCentavos;u+=a.uiCentavos;
        if(!Number.isSafeInteger(p)||!Number.isSafeInteger(u)||!Number.isSafeInteger(p+u))return null;
      }
      return {prevision:p/100,ui:u/100,total:(p+u)/100,tieneDatos:true};
    }
    const actual=keys.some(k=>k>cutoff)?null:sum(keys);
    const previous=Number(year)>=2026?sum(past):null;
    return {actual,previous,comparable:closed&&!!actual&&!!previous,closed,year,
      actualLabel:range(keys)+(closed?" (meses cerrados)":" (acumulado)"),
      previousLabel:range(past)+" (meses completos)"};
  }

  function status() {
    if(typeof document==="undefined")return;
    const el=document.getElementById("ventasQaV5Estado");
    if(!el)return;
    const years=[...new Set([2026,2027,...manifests.keys()])].sort((a,b)=>a-b);
    el.textContent="Excel directo: "+years.map(y=>{
      const n=monthKeys(y).filter(k=>available(k)).length;
      return y+": "+n+"/12 meses validados"+(n===0?" (pendiente o no disponible)":"");
    }).join(" · ")+". UI: Operaciones. Metas 2027+ requieren presupuesto validado. Sin sustitución por BI_Ventas.";
  }
  async function revalidate() {
    const button=document.getElementById("ventasQaV5Revalidar");
    if(button)button.disabled=true;
    try{
      const r=await fetch("ventas-excel.php?modo=revalidar",{method:"POST",credentials:"same-origin",cache:"no-store",
        body:new URLSearchParams({csrf:root.VENTAS_QA_CSRF})});
      if(!r.ok)throw new Error("Revalidacion HTTP "+r.status);
      const d=await r.json();
      if(!["auditado","sin_cambios"].includes(d.estado))throw new Error("No se verifico el Excel");
      current.delete(2026);
      await root.actualizarDatosDashboard({modoCarga:"completa"});
    } catch(e) { state.errors.manual=e.message;status(); if(typeof root.renderDashboard==="function")root.renderDashboard(); }
    finally {if(button)button.disabled=false;}
  }
  root.JJPVentasQaV5={load,available,directorGoal,priorMonth,nominalTickets,commercialMonth,comparison,status,revalidate,validateDetail,validateManifest,
    get state(){return state;}};
  if(typeof document!=="undefined")document.addEventListener("DOMContentLoaded",()=>{
    document.getElementById("ventasQaV5Revalidar")?.addEventListener("click",revalidate);status();
  });
})(typeof window!=="undefined"?window:globalThis);
