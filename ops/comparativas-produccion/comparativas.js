/* JJP · Comparativas flexibles. Solo datos ya autorizados y cargados por el Dashboard. */
(() => {
  "use strict";
  const tz="America/Monterrey", pad=n=>String(n).padStart(2,"0");
  const fin=v=>typeof v==="number"&&Number.isFinite(v);
  const numeric=v=>(typeof v==="number"||typeof v==="string"&&v.trim()!=="")&&Number.isFinite(Number(v))?Number(v):null;
  const cal=(y,m,d)=>{
    const a=new Date(Date.UTC(y,m-1,d));
    return a.getUTCFullYear()===y&&a.getUTCMonth()+1===m&&a.getUTCDate()===d?String(y)+"-"+pad(m)+"-"+pad(d):null;
  };
  const today=()=>localDay(new Date());
  function localDay(v){
    if(v===null||v===undefined||v==="")return null;
    if(typeof v==="number"&&fin(v)){
      const d=new Date(Date.UTC(1899,11,30)+Math.floor(v)*86400000);
      return cal(d.getUTCFullYear(),d.getUTCMonth()+1,d.getUTCDate());
    }
    if(typeof v==="string"){
      const s=v.trim();
      if(!/(?:T|\s)\d{2}:\d{2}.*(?:Z|[+-]\d{2}:?\d{2})$/i.test(s)){
        let m=s.match(/^(\d{4})[-/](\d{1,2})[-/](\d{1,2})(?:$|[T\s])/);
        if(m)return cal(+m[1],+m[2],+m[3]);
        m=s.match(/^(\d{1,2})[-/](\d{1,2})[-/](\d{4})(?:$|\s)/);
        if(m)return cal(+m[3],+m[2],+m[1]);
        return null;
      }
    }
    const d=v instanceof Date?v:new Date(v);
    if(!fin(d.getTime()))return null;
    const p=Object.fromEntries(new Intl.DateTimeFormat("en-CA",{timeZone:tz,year:"numeric",month:"2-digit",day:"2-digit"}).formatToParts(d).map(x=>[x.type,x.value]));
    return cal(+p.year,+p.month,+p.day);
  }
  const dateField=(r,names)=>names.map(n=>localDay(r?.[n])).find(Boolean)||null;
  const monthKey=v=>typeof v==="string"&&/^20\d{2}-(0[1-9]|1[0-2])$/.test(v)?v:null;
  const yearKey=v=>/^20\d{2}$/.test(String(v))?String(v):null;
  const months=(y,n=12)=>Array.from({length:n},(_,i)=>y+"-"+pad(i+1));
  const sum=values=>values.length&&values.every(fin)?values.reduce((a,b)=>a+b,0):null;
  const total=(rows,field)=>{const v=rows.map(r=>numeric(r[field]));return v.every(fin)?v.reduce((a,b)=>a+b,0):null;};
  const fmtMonth=m=>new Intl.DateTimeFormat("es-MX",{month:"long",year:"numeric",timeZone:"UTC"}).format(new Date(m+"-01T12:00:00Z"));
  const fmtDay=d=>d.slice(8,10)+"/"+d.slice(5,7)+"/"+d.slice(0,4);
  function plan(mode,a,b,now=today()){
    const currentMonth=now.slice(0,7),cy=now.slice(0,4);
    if(mode==="daily"){
      if(localDay(a)!==a||localDay(b)!==b||a>now||b>now)return null;
      const partial=a===now||b===now;
      return {a:{day:a,months:[a.slice(0,7)],label:fmtDay(a)+(a===now?" · parcial":"")},b:{day:b,months:[b.slice(0,7)],label:fmtDay(b)+(b===now?" · parcial":"")},comparable:true,partial,note:partial?"Importes disponibles hasta el último corte guardado. El día actual está abierto; la variación es provisional.":"Días individuales seleccionados · hora de Monterrey."};
    }
    if(mode==="monthly"){
      if(!monthKey(a)||!monthKey(b)||a>currentMonth||b>currentMonth)return null;
      return {a:{months:[a],label:fmtMonth(a)+(a===currentMonth?" · parcial":"")},b:{months:[b],label:fmtMonth(b)+(b===currentMonth?" · parcial":"")},comparable:a<currentMonth&&b<currentMonth,note:a===currentMonth||b===currentMonth?"El mes actual es parcial; no se compara su variación con un mes cerrado.":"Meses completos seleccionados."};
    }
    if(mode==="annual"){
      if(!yearKey(a)||!yearKey(b)||a>cy||b>cy)return null;
      const n=a===cy||b===cy?Number(currentMonth.slice(5))-1:12;
      const suffix=n===12?" · año completo":n===0?" · sin meses cerrados":" · enero–"+fmtMonth(cy+"-"+pad(n)).split(" de ")[0].split(" ")[0];
      return {a:{months:months(a,n),label:a+suffix},b:{months:months(b,n),label:b+suffix},comparable:n>0,note:n<12?"Mismo número de meses cerrados en ambos años; se excluye el mes en curso.":"Ejercicios completos."};
    }
    return null;
  }
  const specs={
    ingresos:{page:"pageIngresos",permission:"ingresos",old:["yoyIngresosBlock"],metrics:[["importe","Ingresos cobrados","money"],["movimientos","Movimientos","count"]]},
    egresos:{page:"pageEgresos",permission:"egresos",old:["yoyEgresosBlock"],metrics:[["pagado","Importe pagado (fecha de registro)","money"],["fechaPago","Pagado asociado a fecha de pago","money"],["movimientos","Registros de egresos","count"]]},
    ventas:{page:"pageVentas",permission:"ventas",old:["yoyVentasBlock"],metrics:[["comercial","Total comercial (Previsión + UI comercial)","money"],["prevision","Previsión","money"],["ui","UI comercial","money"],["contratos","Contratos registrados","count"],["nominal","Valor nominal de contratos","money"]]},
    marketing:{page:"pageMarketing",permission:"marketing",old:["yoyMarketingBlock"],metrics:[["ventaTotalDigital","Venta digital","money"],["inversionTotalDigital","Inversión","money"],["leadsGenerados","Leads generados","count"],["leadsEfectivos","Leads efectivos","count"],["numeroVentas","Número de ventas","count"],["roi","ROI","ratio"]]},
    capillas:{page:"pageServiciosCapillas",permission:"servicios",old:["yoyServiciosBlock"],metrics:[["total","Total de servicios","count"],["prevision","Previsión","count"],["ui","Uso Inmediato","count"]]},
    parque:{page:"pageServiciosParque",permission:"servicios",old:["yoyServiciosParqueBlock"],metrics:[["total","Servicios de Parque","count"]]}
  };
  const unavailable=(reason="Información no disponible para el periodo.")=>({value:null,reason});
  const data=()=>window.state?.datos||{};
  const allowed=k=>window.dashboardAccess?.permissions?.[specs[k].permission]===true;
  const asArray=x=>Array.isArray(x)?x:[];
  // Use the exact cent/micro-unit fields supplied by the validated Excel readers.
  function exactAmount(rows,income){
    const scale=income?100:1000000,field=income?"centavos":"pagadoMicros",fallback=income?"importe":"pagado";
    let value=0;
    for(const r of rows){
      const raw=r[field];
      const amount=numeric(r[fallback]);
      const n=Number.isSafeInteger(raw)?raw:fin(amount)?Math.round(amount*scale):null;
      if(!Number.isSafeInteger(n)||!Number.isSafeInteger(value+n))return null;
      value+=n;
    }
    return value/scale;
  }
  // Memoization scoped to one synchronous chart calculation only.
  let chartFinanceCache=null;
  function financeRows(k,m){
    if(!chartFinanceCache)return financeRowsUncached(k,m);
    const key=k+"|"+m;
    if(!chartFinanceCache.has(key))chartFinanceCache.set(key,financeRowsUncached(k,m));
    return chartFinanceCache.get(key);
  }
  function financeRowsUncached(k,m){
    const income=k==="ingresos",state=window[income?"ingresosExcelEstado":"egresosExcelEstado"],mkey=income?"mes":"mesHoja";
    const a=state?.meses?.[m];
    if(a?.cacheDisponible!==true)return null;
    const rows=asArray(data()[k]).filter(r=>r[mkey]===m||(!income&&!r[mkey]&&r.mes===m));
    const expected=numeric(a.auditoria?.registros??a.registros);
    if(expected!==null&&expected!==rows.length||expected===null&&!rows.length)return null;
    return {rows,stale:!!(a.antigua||a.nuevaVersionPendiente||String(a.estado||"").startsWith("ultima_validada"))};
  }
  function byPaymentDate(p){
    if(!p.day)return unavailable("Selecciona Diaria para consultar la fecha de pago.");
    // A payment may have been registered in a different sheet/month. Search all
    // currently loaded validated expense sheets, not only the selected month.
    const target=financeRows("egresos",p.day.slice(0,7));
    if(!target)return unavailable("Falta detalle validado del mes seleccionado.");
    const catalog=Object.keys(window.egresosExcelEstado?.meses||{}).filter(monthKey);
    const byMonth=catalog.map(m=>financeRows("egresos",m));
    const loaded=byMonth.filter(Boolean);
    const rows=loaded.flatMap(x=>x.rows);
    const paid=rows.filter(r=>{const v=numeric(r.pagado);return fin(v)&&v!==0;});
    const date=r=>dateField(r,["fechaPago"]);
    const missing=paid.filter(r=>!date(r)).length;
    const unknown=rows.some(r=>numeric(r.pagado)===null&&!Number.isSafeInteger(r.pagadoMicros));
    const selected=rows.filter(r=>date(r)===p.day);
    const amount=exactAmount(selected,false);
    if(!fin(amount))return unavailable("Importes de pago incompletos.");
    const incomplete=missing>0||unknown||loaded.length!==catalog.length;
    const stale=loaded.some(x=>x.stale);
    const reason="PAGADO asociado a FECHA PAGO en "+loaded.length+" meses cargados (incluye otras hojas); no es un extracto bancario."+
      (missing?" "+missing+" registros con pago no tienen fecha de pago y no se asignan a ningún día.":"")+
      (unknown?" Existen importes no disponibles.":"")+
      (loaded.length!==catalog.length?" No está cargado todo el histórico disponible.":"")+
      (stale?" Se usa la última versión validada.":"");
    if(amount===0&&incomplete)return unavailable("No hay pagos identificados para ese día, pero existen fechas o meses pendientes; no se puede certificar un cero.");
    return {value:amount,reason,incomplete,stale};
  }
  function finance(k,metric,p){
    const income=k==="ingresos";
    if(!income&&metric==="fechaPago")return byPaymentDate(p);
    if(!p.months.length)return unavailable("No hay meses cerrados.");
    const result=[];let missing=0,stale=false;
    for(const m of p.months){
      const month=financeRows(k,m);
      if(!month)return unavailable("Falta el detalle Excel validado de "+m+".");
      stale=stale||month.stale;
      let chosen=month.rows;
      if(p.day){
        const date=r=>dateField(r,["fecha","Fecha","FECHA"]);
        missing+=chosen.filter(r=>!date(r)&&(metric==="movimientos"||numeric(r[income?"importe":"pagado"])!==0)).length;
        chosen=chosen.filter(r=>date(r)===p.day);
      }
      const v=metric==="movimientos"?chosen.length:exactAmount(chosen,income);
      if(!fin(v))return unavailable("Importes incompletos.");
      result.push(v);
    }
    const value=sum(result);
    if(value===0&&missing)return unavailable("No se puede certificar un cero: hay registros sin fecha de origen.");
    const reasons=[];
    if(p.day)reasons.push(income?"Ingreso registrado con FECHA igual al día seleccionado.":"Pagado de registros con FECHA del día; para FECHA PAGO selecciona el otro indicador.");
    if(missing)reasons.push(missing+" registros sin fecha no se incluyen en el subtotal.");
    if(stale)reasons.push("Última versión validada; puede haber cambios pendientes.");
    return {value,reason:reasons.join(" "),incomplete:missing>0,stale};
  }
  let contractSnapshot=null,contractRequest=null,contractAttempt=0;
  const contractEndpoint="/dashboard/__CONTRATOS_API__";
  function contractDataValid(d){
    return d?.ok===true&&d.fuente==="CONTRATOS_ORIGINALES_AGREGADOS"&&d.soloLectura===true&&
      d.aportaTotalComercial===false&&d.vigenciaCertificada===false&&d.meses&&d.dias&&
      Number.isFinite(Date.parse(d.verificadoUTC))&&
      Object.entries(d.meses).every(([m,r])=>monthKey(m)&&validBucket(r))&&
      Object.entries(d.dias).every(([k,r])=>localDay(k)===k&&validBucket(r)&&Object.hasOwn(d.meses,k.slice(0,7)));
  }
  function validBucket(r){
    return r&&Number.isSafeInteger(r.contratos)&&r.contratos>=0&&Number.isSafeInteger(r.nominalCentavos)&&Number.isSafeInteger(r.sinImporte)&&r.sinImporte>=0&&r.sinImporte<=r.contratos;
  }
  function loadContractAggregates(){
    if(!allowed("ventas")||contractRequest||Date.now()-contractAttempt<120000)return;
    contractAttempt=Date.now();
    contractRequest=(async()=>{
      try{
        const r=await fetch(contractEndpoint,{credentials:"same-origin",cache:"no-store",headers:{Accept:"application/json"}});
        if(!r.ok)throw Error("HTTP "+r.status);
        const d=await r.json();
        if(!contractDataValid(d)||!allowed("ventas"))throw Error("Agregados no certificados");
        contractSnapshot=d;
      }catch(e){
        if(contractSnapshot)contractSnapshot={...contractSnapshot,antigua:true};
        console.warn("Comparativa contractual: fuente no disponible",e);
      }finally{contractRequest=null;schedule();}
    })();
  }
  function contracts(metric,p,snapshot=contractSnapshot){
    if(!snapshot)return unavailable("Consultando histórico contractual validado o fuente no disponible.");
    if(!p.months.length)return unavailable("No hay meses cerrados.");
    if(p.months.some(m=>!Object.hasOwn(snapshot.meses,m)))return unavailable("Falta cobertura contractual validada de uno o más meses.");
    const rows=p.day?[snapshot.dias[p.day]||{contratos:0,nominalCentavos:0,sinImporte:0}]:p.months.map(m=>snapshot.meses[m]);
    if(rows.some(r=>!validBucket(r)))return unavailable("Control contractual inválido.");
    if(metric==="nominal"&&rows.some(r=>r.sinImporte>0))return unavailable("Hay expedientes con importe nominal sin capturar.");
    const total=sum(rows.map(r=>metric==="nominal"?r.nominalCentavos:r.contratos));
    if(!Number.isSafeInteger(total))return unavailable();
    const stamp=new Date(snapshot.verificadoUTC).toLocaleString("es-MX",{timeZone:tz});
    return {value:metric==="nominal"?total/100:total,stale:snapshot.antigua===true,
      reason:"Expedientes con fecha y clave no repetida. "+(metric==="nominal"?"Importe nominal, no venta comercial ni ingreso. ":"No acredita vigencia. ")+"Corte contractual: "+stamp+"."};
  }
  function sales(metric,p){
    if(metric==="contratos"||metric==="nominal")return contracts(metric,p);
    if(!p.months.length)return unavailable("No hay meses cerrados.");
    if(p.day)return unavailable("Los importes comerciales solo están disponibles por mes.");
    const reader=window.JJPVentasQaV5;
    if(typeof reader?.commercialMonth!=="function")return unavailable("El lector comercial no tiene esta referencia.");
    const r=p.months.map(m=>reader.commercialMonth(m));
    if(r.some(x=>!x||!Number.isSafeInteger(x.previsionCentavos)||!Number.isSafeInteger(x.uiCentavos)))return unavailable("Falta referencia comercial validada de uno o más meses.");
    const v=sum(r.map(x=>metric==="prevision"?x.previsionCentavos:metric==="ui"?x.uiCentavos:x.previsionCentavos+x.uiCentavos));
    if(!Number.isSafeInteger(v))return unavailable("Importe fuera de rango.");
    return {value:v/100,reason:"Totales comerciales del Excel, UI comercial independiente de UI operativa."};
  }
  function marketing(metric,p){
    if(p.day)return unavailable("Marketing dispone de cifras mensuales, no de ventas ni leads por día.");
    if(!p.months.length)return unavailable("No hay meses cerrados.");
    const rows=asArray(data().marketing),selected=p.months.map(m=>rows.filter(r=>r.mes===m));
    if(selected.some(r=>r.length!==1))return unavailable("Falta un registro mensual único para el periodo.");
    const r=selected.map(x=>x[0]);
    const stale=p.months.some(m=>window.marketingExcelQA?.archivos?.[m.slice(0,4)]?.antigua===true);
    if(metric==="roi"){
      const v=total(r,"ventaTotalDigital"),i=total(r,"inversionTotalDigital");
      return fin(v)&&fin(i)&&i>0?{value:v/i,stale}:unavailable("Inversión o venta no disponible.");
    }
    const v=total(r,metric);
    return fin(v)?{value:v,stale}:unavailable("El indicador no está disponible en todos los meses.");
  }
  const origin=r=>typeof window.obtenerOrigenServicio==="function"?window.obtenerOrigenServicio(r):String(r.origen||r.tipoOrigen||"");
  const normal=v=>String(v||"").normalize("NFD").replace(/[\u0300-\u036f]/g,"").toUpperCase().trim();
  function service(k,metric,p){
    if(!p.months.length)return unavailable("No hay meses cerrados.");
    const cap=k==="capillas",all=asArray(data().servicios).filter(r=>normal(origin(r)).includes(cap?"CAPILLA":"PARQUE"));
    const date=r=>dateField(r,["fechaServicio","Fecha_Servicio","FechaServicio"]);
    const result=[];let missing=0;
    for(const m of p.months){
      const direct=cap&&m>="2026-12"&&!!window.JJPCapillasDirecto;
      if(direct&&data().serviciosCapillasDirectosVerificados!==true)return unavailable("Capillas sin validación del origen directo.");
      const rows=all.filter(r=>{
        if(typeof window.coincidePeriodoServicio==="function")return window.coincidePeriodoServicio(r,m);
        const d=date(r);return d?d.slice(0,7)===m:r.mes===m;
      });
      // Preserve the same monthly grouping as the existing Dashboard KPIs.
      if(!rows.length&&!(direct&&m===today().slice(0,7)))return unavailable("Sin cobertura de servicios en "+m+".");
      const modality=r=>typeof window.obtenerTipoContratoServicioCapillas==="function"?window.obtenerTipoContratoServicioCapillas(r):normal(r.previsionUsoInmediato||r.prevision_uso_inmediato||r.Prevision_Uso_Inmediato);
      const matches=r=>metric==="total"||(metric==="prevision"?normal(modality(r)).includes("PREVISION"):normal(modality(r)).includes("USO INMEDIATO"));
      const eligible=rows.filter(matches);
      if(p.day){
        missing+=eligible.filter(r=>!date(r)).length;
        result.push(eligible.filter(r=>date(r)===p.day).length);
      }else result.push(eligible.length);
    }
    const value=sum(result);
    if(value===0&&missing)return unavailable("Existen servicios sin fecha efectiva; no se certifica un cero diario.");
    return {value,incomplete:missing>0,reason:(cap?"Servicios registrados y programados según corte operativo.":"Servicios registrados de Parque.")+
      (p.day?" Fecha efectiva del servicio.":" Misma agrupación mensual del Dashboard.")+(missing?" "+missing+" servicios sin fecha efectiva no se incluyen.":"")};
  }
  function evaluate(k,metric,p){
    try{
      if(!allowed(k))return unavailable("No autorizado para este módulo.");
      if(k==="ingresos"||k==="egresos")return finance(k,metric,p);
      if(k==="ventas")return sales(metric,p);
      if(k==="marketing")return marketing(metric,p);
      return service(k,metric,p);
    }catch(e){return unavailable("No se pudo calcular con los datos cargados.");}
  }
  const chartModules=new Set(["ingresos","egresos","ventas","marketing"]);
  const monthDays=m=>new Date(Date.UTC(+m.slice(0,4),+m.slice(5,7),0)).getUTCDate();
  const monthNames=["Ene","Feb","Mar","Abr","May","Jun","Jul","Ago","Sep","Oct","Nov","Dic"];
  function comparisonSeries(k,metric,mode,range,now=today(),read=evaluate){
    if(!chartModules.has(k)||!range||!metricSupported(k,metric,mode))return null;
    const dailyTrend=mode==="monthly"&&(k==="ingresos"||k==="egresos"||k==="ventas"&&["contratos","nominal"].includes(metric));
    const type=mode==="annual"||dailyTrend?"line":"bar";
    const previous=chartFinanceCache;chartFinanceCache=new Map();
    try{
      const point=(p,label,partial=false)=>{
        if(!p)return {value:null,label,reason:"Fuera del periodo o fecha futura.",outside:true};
        const item=read(k,metric,p)||unavailable();
        return {value:fin(item.value)?item.value:null,label,reason:item.reason||(!fin(item.value)?"Información no disponible.":""),
          provisional:!!(partial||item.incomplete||item.stale),stale:!!item.stale};
      };
      if(type==="bar"){
        const pointFor=p=>point(p,p.label,mode==="daily"?p.day===now:p.months[0]===now.slice(0,7));
        return {type,labels:["A","B"],a:[pointFor(range.a)],b:[pointFor(range.b)],periodA:range.a.label,periodB:range.b.label,
          note:mode==="monthly"?"El indicador solo dispone de valores mensuales; no se reparten entre días.":"Dos fechas independientes."};
      }
      if(mode==="annual"){
        const labels=monthNames.slice(0,range.a.months.length);
        const readMonths=p=>p.months.map(m=>point({months:[m],label:fmtMonth(m)},fmtMonth(m)));
        return {type,labels,a:readMonths(range.a),b:readMonths(range.b),periodA:range.a.label,periodB:range.b.label,note:range.note};
      }
      const ma=range.a.months[0],mb=range.b.months[0],n=Math.max(monthDays(ma),monthDays(mb));
      const labels=Array.from({length:n},(_,i)=>String(i+1));
      const readDays=m=>labels.map((_,i)=>{
        const day=m+"-"+pad(i+1),valid=i+1<=monthDays(m)&&day<=now;
        return point(valid?{day,months:[m],label:fmtDay(day)}:null,valid?fmtDay(day):m+" · día "+(i+1),day===now);
      });
      return {type,labels,a:readDays(ma),b:readDays(mb),periodA:range.a.label,periodB:range.b.label,note:range.note};
    }finally{chartFinanceCache=previous;}
  }
  // Break the line whenever coverage is missing. A confirmed zero is a real point.
  function lineSegments(points){
    const out=[];let run=[];
    points.forEach((p,i)=>{
      if(fin(p.value))run.push(i);
      else if(run.length){out.push(run);run=[];}
    });
    if(run.length)out.push(run);
    return out;
  }
  if(typeof module==="object"&&module.exports){module.exports={localDay,plan,months,sum,numeric,exactAmount,finance,contracts,contractDataValid,marketing,service,metricSupported,variance,restaurarTipografiaIngresos,comparisonSeries,lineSegments};return;}
  if(window.__JJPComparativasFlexibles)return;
  window.__JJPComparativasFlexibles=true;
  const format=(v,t)=>!fin(v)?"—":t==="money"?new Intl.NumberFormat("es-MX",{style:"currency",currency:"MXN"}).format(v):t==="ratio"?v.toFixed(2)+"x":new Intl.NumberFormat("es-MX",{maximumFractionDigits:0}).format(v);
  const pct=v=>new Intl.NumberFormat("es-MX",{style:"percent",maximumFractionDigits:1,signDisplay:"exceptZero"}).format(v);
  const el=(t,cls="",txt)=>{const n=document.createElement(t);if(cls)n.className=cls;if(txt!==undefined)n.textContent=txt;return n;};
  const set=(n,v)=>{if(n.textContent!==String(v))n.textContent=String(v);};
  const panels=new Map();
  function addStyles(){
    if(document.getElementById("jjpComparativasStyles"))return;
    const s=el("style");s.id="jjpComparativasStyles";
    s.textContent="#marketingExcelQAEstado,#marketingExcelCorteLive{display:none!important}.jjp-cmp-replaced{display:none!important}.jjp-cmp{box-sizing:border-box;width:100%;max-width:100%;background:#fff;border:1px solid #dfe4e9;border-radius:14px;margin:16px 0;padding:16px 20px;color:#172d41;box-shadow:0 2px 7px #243a4810}.jjp-cmp-head{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;flex-wrap:wrap}.jjp-cmp h3{font-size:1rem;margin:0 0 3px;font-weight:750}.jjp-cmp-caption{font-size:12px;color:#657487;margin:0;line-height:1.4}.jjp-cmp .jjp-cmp-controls{display:flex;align-items:flex-end;justify-content:flex-start;flex-wrap:wrap;gap:10px;margin:12px 0 14px;width:auto;max-width:100%;text-align:left}\n.jjp-cmp .jjp-cmp-controls label{box-sizing:border-box;display:flex;flex-direction:column;flex:0 1 148px;width:148px;min-width:0;max-width:100%;margin:0;font-size:11px;text-transform:uppercase;letter-spacing:.025em;font-weight:700;color:#526375;gap:5px;text-align:left}\n.jjp-cmp .jjp-cmp-controls label:first-child{flex:0 1 250px;width:250px;min-width:0}\n.jjp-cmp .jjp-cmp-controls label:nth-child(2){flex:0 1 116px;width:116px}\n.jjp-cmp .jjp-cmp-controls select,.jjp-cmp .jjp-cmp-controls input{box-sizing:border-box;display:block;flex:none;width:100%;min-width:0;max-width:100%;height:36px;min-height:36px;margin:0;padding:7px 10px;border:1px solid #d2dae2;border-radius:7px;background:#fff;color:#172d41;font-family:inherit;font-size:13px;line-height:20px;letter-spacing:normal;text-transform:none;font-weight:500;text-align:left;outline:none;box-shadow:0 1px 2px #182c4007;transition:border-color .15s,box-shadow .15s}\n.jjp-cmp .jjp-cmp-controls select{cursor:pointer;padding-right:25px;white-space:nowrap;text-overflow:ellipsis}\n.jjp-cmp .jjp-cmp-controls input[type=date],.jjp-cmp .jjp-cmp-controls input[type=month]{color-scheme:light}\n.jjp-cmp .jjp-cmp-controls select:hover,.jjp-cmp .jjp-cmp-controls input:hover{border-color:#aebbc9}\n.jjp-cmp .jjp-cmp-controls select:focus,.jjp-cmp .jjp-cmp-controls input:focus{border-color:#b38a42;box-shadow:0 0 0 3px #b38a4222}\n.jjp-cmp-grid{display:grid;grid-template-columns:1fr 1fr 1fr;gap:10px}.jjp-cmp-card{background:#f5f7f9;border:1px solid #e0e5e9;border-radius:10px;padding:12px 15px;min-width:0}.jjp-cmp-label{display:block;color:#526375;font-size:12px;font-weight:600;text-transform:capitalize}.jjp-cmp-value{display:block;font-size:clamp(18px,1.5vw,24px);line-height:1.3;font-weight:750;margin-top:5px;overflow-wrap:anywhere;font-variant-numeric:tabular-nums}.jjp-cmp-small{display:block;color:#64748b;font-size:11px;margin-top:4px;line-height:1.35}.jjp-cmp-note{font-size:12px;color:#64748b;margin:9px 0 0;line-height:1.4}.jjp-cmp .jjp-cmp-up{color:#167445}.jjp-cmp .jjp-cmp-down{color:#a43a31}@media(max-width:700px){.jjp-cmp{padding:13px}.jjp-cmp-grid{grid-template-columns:1fr}}\n@media(max-width:510px){.jjp-cmp .jjp-cmp-controls label,.jjp-cmp .jjp-cmp-controls label:nth-child(2){flex:0 1 calc(50% - 5px);width:calc(50% - 5px)}.jjp-cmp .jjp-cmp-controls label:first-child{flex:0 1 100%;width:100%}}";
    s.textContent+="\n.jjp-cmp-chart{margin-top:15px;border-top:1px solid #e0e5e9;padding-top:14px}.jjp-cmp-chart[hidden]{display:none!important}.jjp-cmp-chart h4{margin:0 0 8px;font-size:14px;font-weight:700}.jjp-cmp-chart-legend{display:flex;gap:10px 20px;flex-wrap:wrap;font-size:12px;color:#526375}.jjp-cmp-chart-key{display:inline-flex;align-items:center;gap:6px}.jjp-cmp-chart-swatch{width:21px;border-top:3px solid;border-radius:1px}.jjp-cmp-chart-b{border-top-style:dashed}.jjp-cmp-chart-canvas{max-width:100%;overflow-x:auto;margin-top:7px}.jjp-cmp-chart-canvas svg{display:block;width:100%;min-width:430px;height:auto}.jjp-cmp-chart-tick{font-size:11px;fill:#526375;font-family:inherit}.jjp-cmp-chart-empty{margin:18px 0;color:#657487;font-size:13px}.jjp-cmp-chart-details{margin-top:8px;font-size:12px;color:#526375}.jjp-cmp-chart-details summary{cursor:pointer}.jjp-cmp-chart-table{overflow:auto;max-height:280px}.jjp-cmp-chart-table table{border-collapse:collapse;width:100%;font-size:12px}.jjp-cmp-chart-table th,.jjp-cmp-chart-table td{padding:6px 8px;border-bottom:1px solid #e2e8f0;text-align:left;white-space:normal}";
    document.head.append(s);
  }
  const SVG_NS="http://www.w3.org/2000/svg";
  const chartColors=["#2563eb","#c5537b"];
  function svgNode(tag,attrs={},label){
    const n=document.createElementNS(SVG_NS,tag);
    for(const [k,v] of Object.entries(attrs))n.setAttribute(k,String(v));
    if(label!==undefined)n.textContent=label;
    return n;
  }
  function chartAxis(v,kind){
    const n=new Intl.NumberFormat("es-MX",{notation:"compact",maximumFractionDigits:1}).format(v);
    return kind==="money"?"$"+n:kind==="ratio"?n+"x":n;
  }
  function chartRoot(){
    const root=el("div","jjp-cmp-chart");
    const title=el("h4","",""),legend=el("div","jjp-cmp-chart-legend"),canvas=el("div","jjp-cmp-chart-canvas"),note=el("p","jjp-cmp-note","");
    const details=el("details","jjp-cmp-chart-details"),summary=el("summary","","Consultar valores de la gráfica"),table=el("div","jjp-cmp-chart-table");
    details.append(summary,table);root.append(title,legend,canvas,note,details);
    return {root,title,legend,canvas,note,details,table,signature:""};
  }
  function clearChart(p,message){
    if(!p.chart)return;
    const c=p.chart;c.signature="";c.root.hidden=true;c.canvas.replaceChildren();c.legend.replaceChildren();c.table.replaceChildren();set(c.note,message||"");
  }
  function renderComparisonChart(p,range,a,b,kind){
    if(!p.chart)return;
    const c=p.chart,metric=p.metric.value,metricLabel=specs[p.k].metrics.find(x=>x[0]===metric)?.[1]||metric;
    const model=comparisonSeries(p.k,metric,p.mode.value,range,today(),(k,m,period)=>period===range.a?a:period===range.b?b:evaluate(k,m,period));
    if(!model){clearChart(p);return;}
    c.root.hidden=false;
    const signature=JSON.stringify([metricLabel,kind,model]);
    if(c.signature===signature)return;
    c.signature=signature;
    const modeLabel=p.mode.value==="annual"?"anual":p.mode.value==="monthly"?"mensual":"diario";
    set(c.title,metricLabel+" · comparativo "+modeLabel);
    c.legend.replaceChildren(...[model.periodA,model.periodB].map((period,i)=>{
      const key=el("span","jjp-cmp-chart-key"),swatch=el("span","jjp-cmp-chart-swatch"+(i?" jjp-cmp-chart-b":""));
      swatch.style.borderColor=chartColors[i];key.append(swatch,el("span","",(i?"B · ":"A · ")+period));return key;
    }));
    const points=[...model.a,...model.b],known=points.map(x=>x.value).filter(fin),isLine=model.type==="line";
    const gaps=points.some(x=>x.value===null&&!x.outside),provisional=points.some(x=>x.provisional&&fin(x.value));
    set(c.note,[model.note,gaps?"Los huecos representan datos no disponibles y no se unen.":"",provisional?"Marcador sin relleno o barra tramada: dato provisional o última versión validada.":"",kind==="ratio"&&p.mode.value==="annual"?"Cada punto es el ROI del mes; el ROI anual de la tarjeta se calcula sobre los importes acumulados.":""].filter(Boolean).join(" "));
    const tb=el("table"),thead=el("thead"),hr=el("tr");
    for(const h of ["Periodo / eje","A","B"])hr.append(el("th","",h));
    thead.append(hr);tb.append(thead);const tbody=el("tbody");
    const describe=x=>!x||!fin(x.value)?"— · "+(x?.reason||"Información no disponible"):format(x.value,kind)+(x.provisional?" · provisional":"");
    const count=isLine?model.labels.length:1;
    for(let i=0;i<count;i++){
      const tr=el("tr"),pa=model.a[i],pb=model.b[i];
      tr.append(el("th","",isLine?model.labels[i]:"Selección"),el("td","",(pa?.label||"")+" · "+describe(pa)),el("td","",(pb?.label||"")+" · "+describe(pb)));tbody.append(tr);
    }
    tb.append(tbody);c.table.replaceChildren(tb);
    if(!known.length){
      c.canvas.replaceChildren(el("p","jjp-cmp-chart-empty","Información no disponible para graficar los periodos seleccionados."));
      return;
    }
    const width=760,height=250,left=88,right=24,top=20,bottom=38,pw=width-left-right,ph=height-top-bottom;
    let low=Math.min(0,...known),high=Math.max(0,...known);
    if(low===high)high=low+1;
    if(kind==="count"&&high-low<4)high=low+4;
    const y=v=>top+(high-v)/(high-low)*ph;
    const x=i=>left+(count===1?pw/2:i*pw/(count-1));
    const svg=svgNode("svg",{viewBox:"0 0 "+width+" "+height,role:"img","aria-label":metricLabel+"; "+model.periodA+" contra "+model.periodB+". Consulte la tabla para valores exactos."});
    const patternId="jjp-cmp-pattern-"+p.k;
    const defs=svgNode("defs"),pat=svgNode("pattern",{id:patternId,patternUnits:"userSpaceOnUse",width:7,height:7,patternTransform:"rotate(45)"});
    pat.append(svgNode("path",{d:"M0 0 V7",stroke:"#fff","stroke-width":2,"stroke-opacity":.75}));defs.append(pat);svg.append(defs);
    for(let i=0;i<=4;i++){
      const v=low+(high-low)*i/4,yy=y(v);
      svg.append(svgNode("line",{x1:left,y1:yy,x2:width-right,y2:yy,stroke:"#e2e8f0","stroke-width":1}),
        svgNode("text",{x:left-8,y:yy+4,"text-anchor":"end",class:"jjp-cmp-chart-tick"},chartAxis(v,kind)));
    }
    if(low<0&&high>0)svg.append(svgNode("line",{x1:left,y1:y(0),x2:width-right,y2:y(0),stroke:"#94a3b8","stroke-width":1.2}));
    const tip=(point,period)=>period+" · "+point.label+": "+describe(point)+(point.reason?" · "+point.reason:"");
    if(isLine){
      [model.a,model.b].forEach((series,idx)=>{
        const color=chartColors[idx],period=idx?"B":"A";
        for(const run of lineSegments(series)){
          if(run.length>1)svg.append(svgNode("polyline",{points:run.map(i=>x(i)+","+y(series[i].value)).join(" "),fill:"none",stroke:color,"stroke-width":2.5,"stroke-linejoin":"round","stroke-linecap":"round",...(idx?{"stroke-dasharray":"7 4"}:{})}));
        }
        series.forEach((point,i)=>{
          if(!fin(point.value))return;
          const marker=svgNode("circle",{cx:x(i),cy:y(point.value),r:point.provisional?4.5:3.1,fill:point.provisional?"#fff":color,stroke:color,"stroke-width":1.6});
          marker.append(svgNode("title",{},tip(point,period)));svg.append(marker);
        });
      });
      model.labels.forEach((l,i)=>{
        if(count>14&&i!==0&&i!==count-1&&(i+1)%5!==0)return;
        svg.append(svgNode("text",{x:x(i),y:height-13,"text-anchor":"middle",class:"jjp-cmp-chart-tick"},l));
      });
    }else{
      [model.a[0],model.b[0]].forEach((point,i)=>{
        const center=left+pw*(i?0.72:0.28),bw=Math.min(94,pw*.2),zero=y(0),color=chartColors[i],period=i?"B":"A";
        if(fin(point.value)){
          const yy=y(point.value),bar=svgNode("rect",{x:center-bw/2,y:Math.min(yy,zero),width:bw,height:Math.max(1,Math.abs(zero-yy)),fill:color,rx:3});
          bar.append(svgNode("title",{},tip(point,period)));svg.append(bar);
          if(point.provisional&&point.value!==0)svg.append(svgNode("rect",{x:center-bw/2,y:Math.min(yy,zero),width:bw,height:Math.max(1,Math.abs(zero-yy)),fill:"url(#"+patternId+")","pointer-events":"none",rx:3}));
          if(point.provisional&&point.value===0)svg.append(svgNode("circle",{cx:center,cy:zero,r:4,fill:"#fff",stroke:color,"stroke-width":2}));
          svg.append(svgNode("text",{x:center,y:point.value<0?Math.min(height-bottom+15,yy+15):Math.max(13,yy-6),"text-anchor":"middle",class:"jjp-cmp-chart-tick"},format(point.value,kind)));
        }else svg.append(svgNode("text",{x:center,y:Math.max(14,zero-7),"text-anchor":"middle",class:"jjp-cmp-chart-tick"},"—"));
        svg.append(svgNode("text",{x:center,y:height-13,"text-anchor":"middle",class:"jjp-cmp-chart-tick"},"Periodo "+period));
      });
    }
    c.canvas.replaceChildren(svg);
  }
  function select(options){
    const n=el("select");
    for(const [v,label] of options){const o=el("option","",label);o.value=v;n.append(o);}
    return n;
  }
  function labeled(label,n){const l=el("label");l.append(el("span","",label),n);return l;}
  function defaultValues(mode){
    const now=today(),m=monthKey(window.state?.mesFinSeleccionado)||monthKey(window.state?.mesSeleccionado)||now.slice(0,7);
    const key=m>now.slice(0,7)?now.slice(0,7):m;
    const y=Number(key.slice(0,4)),mo=Number(key.slice(5));
    if(mode==="annual")return [String(y),String(y-1)];
    if(mode==="monthly")return [key,String(y-1)+key.slice(4)];
    const d=key===now.slice(0,7)?Number(now.slice(8)):new Date(Date.UTC(y,mo,0)).getUTCDate();
    return [cal(y,mo,d),cal(y-1,mo,Math.min(d,new Date(Date.UTC(y-1,mo,0)).getUTCDate()))];
  }
  function metricSupported(k,metric,mode){
    if(k==="ventas"&&mode==="daily")return ["contratos","nominal"].includes(metric);
    if(k==="egresos"&&metric==="fechaPago")return mode==="daily";
    if(k==="marketing"&&mode==="daily")return false;
    return true;
  }
  function configureMetrics(p){
    const previous=p.metric.value,mode=p.mode.value;
    if(p.k==="marketing"){
      for(const opt of p.mode.options)if(opt.value==="daily"){opt.disabled=true;opt.textContent="Diaria (sin detalle)";}
      if(mode==="daily"){p.mode.value="monthly";return configureInputs(p);}
    }
    const items=specs[p.k].metrics.filter(([v])=>metricSupported(p.k,v,mode));
    p.metric.replaceChildren(...items.map(([v,label])=>{const o=el("option","",label);o.value=v;return o;}));
    if(items.some(([v])=>v===previous))p.metric.value=previous;
    else if(items.length)p.metric.value=items[0][0];
  }
  function configureInputs(p){
    const mode=p.mode.value,now=today();
    let values=p.selections[mode]||defaultValues(mode);
    for(const [i,n] of [[0,p.a],[1,p.b]]){
      n.type=mode==="daily"?"date":mode==="monthly"?"month":"number";
      n.min=mode==="daily"?"2000-01-01":mode==="monthly"?"2000-01":"2000";
      n.max=mode==="daily"?now:mode==="monthly"?now.slice(0,7):now.slice(0,4);
      n.step="1";n.value=values[i];
    }
    p.selections[mode]=[p.a.value,p.b.value];
    p.a.parentElement.querySelector("span").textContent=mode==="daily"?"Fecha A":mode==="monthly"?"Mes A":"Año A";
    p.b.parentElement.querySelector("span").textContent=mode==="daily"?"Fecha B":mode==="monthly"?"Mes B":"Año B";
    p.a.setAttribute("aria-label",mode==="daily"?"Primera fecha a comparar":"Primer periodo a comparar");
    p.b.setAttribute("aria-label",mode==="daily"?"Segunda fecha a comparar":"Segundo periodo a comparar");
    configureMetrics(p);
  }
  function makeCard(label){
    const root=el("article","jjp-cmp-card"),title=el("span","jjp-cmp-label",label),value=el("strong","jjp-cmp-value","—"),detail=el("small","jjp-cmp-small","");
    root.append(title,value,detail);return {root,title,value,detail};
  }
  function create(k){
    const spec=specs[k],host=document.getElementById(spec.page),grid=host?.querySelector(".detail-kpi-grid");
    if(!host||!allowed(k))return null;
    const section=el("section","jjp-cmp");section.id="jjp-comparativa-"+k;
    const head=el("div","jjp-cmp-head"),heading=el("div");
    heading.append(el("h3","","Comparativa"),el("p","jjp-cmp-caption","Selecciona el indicador y los dos periodos a comparar."));head.append(heading);section.append(head);
    const controls=el("div","jjp-cmp-controls"),metric=select(spec.metrics.map(([v,l])=>[v,l])),mode=select([["daily","Diaria"],["monthly","Mensual"],["annual","Anual"]]),a=el("input"),b=el("input");
    mode.value="monthly";
    controls.append(labeled("Indicador",metric),labeled("Comparar por",mode),labeled("Periodo A",a),labeled("Periodo B",b));
    section.append(controls);
    const cards=el("div","jjp-cmp-grid"),left=makeCard("Periodo A"),right=makeCard("Periodo B"),difference=makeCard("Variación A vs B");
    cards.append(left.root,right.root,difference.root);section.append(cards);
    const chart=chartModules.has(k)?chartRoot():null;
    if(chart)section.append(chart.root);
    const note=el("p","jjp-cmp-note","");note.setAttribute("role","status");section.append(note);
    if(grid)grid.insertAdjacentElement("afterend",section);
    else{
      const header=host.querySelector(".detail-header,.detail-page-header");
      if(header)header.insertAdjacentElement("afterend",section);else host.prepend(section);
    }
    const p={k,section,mode,metric,a,b,left,right,difference,note,chart,selections:{},custom:false};
    configureInputs(p);
    mode.addEventListener("change",()=>{
      p.custom=true;
      const preferPayment=k==="egresos"&&mode.value==="daily"&&metric.value==="pagado";
      configureInputs(p);
      if(preferPayment)metric.value="fechaPago";
      paint(p);
    });
    for(const n of [a,b,metric])n.addEventListener("change",()=>{p.custom=true;p.selections[mode.value]=[a.value,b.value];paint(p);});
    panels.set(k,p);
    return p;
  }
  function variance(a,b,comparable){
    if(!comparable||!fin(a)||!fin(b))return {delta:null,percent:null};
    const delta=a-b;
    return {delta,percent:b===0?null:delta/Math.abs(b)};
  }
  function paint(p){
    if(!allowed(p.k)){p.section.hidden=true;return;}
    p.section.hidden=false;
    const spec=specs[p.k],kind=spec.metrics.find(m=>m[0]===p.metric.value)?.[2]||"money";
    const range=plan(p.mode.value,p.a.value,p.b.value);
    const {left,right,difference}=p;
    if(!range){for(const x of [left,right,difference]){set(x.value,"—");set(x.detail,"");}set(p.note,"Selecciona dos periodos válidos.");clearChart(p);return;}
    if(p.k==="ventas"&&["contratos","nominal"].includes(p.metric.value))loadContractAggregates();
    const a=evaluate(p.k,p.metric.value,range.a),b=evaluate(p.k,p.metric.value,range.b);
    for(const [card,item,r] of [[left,a,range.a],[right,b,range.b]]){
      set(card.title,r.label);set(card.value,format(item.value,kind));set(card.detail,fin(item.value)?(item.incomplete?"Subtotal identificado":item.stale?"Última versión validada":""):item.reason||"Información no disponible");
    }
    const compare=range.comparable&&fin(a.value)&&fin(b.value);
    const {delta,percent:v}=variance(a.value,b.value,range.comparable);
    const provisional=range.partial||a.incomplete||b.incomplete||a.stale||b.stale;
    const zeroBase=compare&&b.value===0;
    set(difference.title,(zeroBase?"Diferencia": "Variación")+(provisional?" provisional":"")+" A vs B");
    set(difference.value,fin(v)?pct(v):zeroBase?(delta>0?"+":"")+format(delta,kind):"—");
    set(difference.detail,compare?(zeroBase?"Porcentaje no calculable: periodo B = 0.":"Diferencia: "+(delta>0?"+":"")+format(delta,kind)):"Sin periodos equivalentes o datos suficientes.");
    const direction=fin(v)?v:delta;
    difference.value.classList.toggle("jjp-cmp-up",fin(direction)&&direction>0);
    difference.value.classList.toggle("jjp-cmp-down",fin(direction)&&direction<0);
    let extras=[...new Set([a.reason,b.reason].filter(Boolean))].filter(s=>fin(a.value)&&s===a.reason||fin(b.value)&&s===b.reason);
    if(p.k==="marketing"&&window.marketingExcelQA?.archivos&&Object.values(window.marketingExcelQA.archivos).some(x=>x.antigua))extras.push("Último corte validado disponible.");
    set(p.note,[range.note,...extras].join(" "));
    renderComparisonChart(p,range,a,b,kind);
  }
  let scheduled=false,filterKey="";
  // The historical reader sets a smaller inline font for "Información no
  // disponible". Restore the ordinary KPI CSS as soon as real values return.
  function restaurarTipografiaIngresos(doc){
    const ids=["pageIngresosTotal","pageIngresosReal","pageIngresosMeta","pageIngresosCumplimiento","pageIngresosRegistros","pageIngresosPromedio"];
    for(const id of ids){
      const n=doc.getElementById(id);
      if(!n||!/^[\s$+\-−]*\d[\d,.\s]*%?$/.test(n.textContent.trim()))continue;
      if(n.style.fontSize==="1rem")n.style.removeProperty("font-size");
      if(n.style.whiteSpace==="normal"&&n.style.overflowWrap==="anywhere"){
        n.style.removeProperty("white-space");
        n.style.removeProperty("overflow-wrap");
      }
    }
  }
  function sync(){
    scheduled=false;
    restaurarTipografiaIngresos(document);
    addStyles();
    const key=String(window.state?.anioSeleccionado)+"|"+String(window.state?.mesFinSeleccionado);
    const changed=key!==filterKey;filterKey=key;
    for(const k of Object.keys(specs)){
      if(!allowed(k)){const p=panels.get(k);if(p)p.section.hidden=true;continue;}
      let p=panels.get(k);
      if(p&&!p.section.isConnected){panels.delete(k);p=null;}
      if(!p)p=create(k);
      if(!p)continue;
      for(const id of specs[k].old)document.getElementById(id)?.classList.add("jjp-cmp-replaced");
      document.getElementById(specs[k].page)?.querySelectorAll(".yoy-comparison").forEach(el=>el.classList.add("jjp-cmp-replaced"));
      if(changed&&!p.custom){p.selections={};configureInputs(p);}
      // Only calculate the active, visible area. Switching areas triggers sync.
      const page=document.getElementById(specs[k].page);
      if(page&&!page.classList.contains("dashboard-role-hidden")&&page.getClientRects().length)paint(p);
    }
  }
  function schedule(){if(!scheduled){scheduled=true;requestAnimationFrame(sync);}}
  function boot(){
    addStyles();
    const original=window.renderDashboard;
    if(typeof original==="function")window.renderDashboard=function(...args){try{return original.apply(this,args);}finally{schedule();}};
    document.addEventListener("change",e=>{if(["yearSelector","monthStartSelector","monthEndSelector"].includes(e.target?.id))schedule();});
    document.addEventListener("click",e=>{if(e.target?.closest?.("[data-page],.back-to-summary,button,a"))schedule();});
    // Catch asynchronous insertion of existing comparison blocks and role/page changes.
    const observer=new MutationObserver(records=>{
      if(records.some(r=>r.type==="attributes"&&r.target.id?.startsWith("page")||r.type==="childList"&&Array.from(r.addedNodes).some(n=>n.nodeType===1&&(n.id?.startsWith("yoy")||n.classList?.contains("yoy-comparison")||n.id==="marketingExcelQAEstado"||n.id==="marketingExcelCorteLive"))))schedule();
    });
    observer.observe(document.body,{childList:true,subtree:true,attributes:true,attributeFilter:["class","style","hidden"]});
    schedule();
    setInterval(()=>{if(!document.hidden)schedule();},5000);
  }
  if(document.readyState==="loading")document.addEventListener("DOMContentLoaded",boot,{once:true});else boot();
})();