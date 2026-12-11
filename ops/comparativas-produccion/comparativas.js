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
    egresos:{page:"pageEgresos",permission:"egresos",old:["yoyEgresosBlock"],metrics:[["pagado","Importe pagado (por fecha de registro)","money"],["fechaPago","Pagos por fecha de pago","money"],["movimientos","Registros de egresos","count"]]},
    ventas:{page:"pageVentas",permission:"ventas",old:["yoyVentasBlock"],metrics:[["comercial","Total comercial (Previsión + UI comercial)","money"],["prevision","Previsión","money"],["ui","UI comercial","money"],["contratos","Contratos registrados","count"]]},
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
  function financeRows(k,m){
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
    const reason="Pagos identificados por FECHA PAGO en "+loaded.length+" meses cargados (incluye otras hojas)."+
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
    if(p.day)reasons.push(income?"Ingreso registrado con FECHA igual al día seleccionado.":"Pagado de registros con FECHA del día; para dispersión selecciona Pagos por fecha de pago.");
    if(missing)reasons.push(missing+" registros sin fecha no se incluyen en el subtotal.");
    if(stale)reasons.push("Última versión validada; puede haber cambios pendientes.");
    return {value,reason:reasons.join(" "),incomplete:missing>0,stale};
  }
  function sales(metric,p){
    if(!p.months.length)return unavailable("No hay meses cerrados.");
    const reader=window.JJPVentasQaV5;
    if(metric!=="contratos"){
      if(p.day)return unavailable("Previsión y UI comercial están capturadas por mes; no existe importe diario conciliado.");
      if(typeof reader?.commercialMonth!=="function")return unavailable("El lector comercial no tiene esta referencia.");
      const r=p.months.map(m=>reader.commercialMonth(m));
      if(r.some(x=>!x||!Number.isSafeInteger(x.previsionCentavos)||!Number.isSafeInteger(x.uiCentavos)))return unavailable("Falta referencia comercial validada de uno o más meses.");
      const v=r.map(x=>metric==="prevision"?x.previsionCentavos:metric==="ui"?x.uiCentavos:x.previsionCentavos+x.uiCentavos);
      return {value:sum(v)/100};
    }
    const counts=[];
    for(const m of p.months){
      if(typeof reader?.available!=="function"||!reader.available(m))return unavailable("Sin detalle contractual validado de "+m+".");
      if(p.day){
        if(typeof window.obtenerContratosVentas!=="function")return unavailable();
        const rows=window.obtenerContratosVentas(m);
        if(!Array.isArray(rows))return unavailable();
        const date=r=>dateField(r,["fechaContrato","fecha","Fecha"]);
        if(rows.some(r=>!date(r)))return unavailable("Hay contratos sin fecha verificable.");
        counts.push(rows.filter(r=>date(r)===p.day).length);
      }else{
        if(typeof window.contarContratos!=="function")return unavailable();
        const n=window.contarContratos(m);if(!fin(n))return unavailable();
        counts.push(n);
      }
    }
    return {value:sum(counts),reason:"Expedientes registrados, no vigencia contractual."};
  }
  function marketing(metric,p){
    if(p.day)return unavailable("Marketing dispone de cifras mensuales, no de ventas ni leads por día.");
    if(!p.months.length)return unavailable("No hay meses cerrados.");
    const rows=asArray(data().marketing),selected=p.months.map(m=>rows.filter(r=>r.mes===m));
    if(selected.some(r=>r.length!==1))return unavailable("Falta un registro mensual único para el periodo.");
    const r=selected.map(x=>x[0]);
    if(metric==="roi"){
      const v=total(r,"ventaTotalDigital"),i=total(r,"inversionTotalDigital");
      return fin(v)&&fin(i)&&i>0?{value:v/i}:unavailable("Inversión o venta no disponible.");
    }
    const v=total(r,metric);
    return fin(v)?{value:v}:unavailable("El indicador no está disponible en todos los meses.");
  }
  const origin=r=>typeof window.obtenerOrigenServicio==="function"?window.obtenerOrigenServicio(r):String(r.origen||r.tipoOrigen||"");
  const normal=v=>String(v||"").normalize("NFD").replace(/[\u0300-\u036f]/g,"").toUpperCase().trim();
  function service(k,metric,p){
    if(!p.months.length)return unavailable("No hay meses cerrados.");
    const cap=k==="capillas",all=asArray(data().servicios).filter(r=>normal(origin(r))===(cap?"CAPILLAS":"PARQUE"));
    const date=r=>dateField(r,["fechaServicio","Fecha_Servicio","FechaServicio","fechaCreacionOrigen","fechaCreacionOriginal"]);
    const result=[];
    for(const m of p.months){
      const direct=cap&&m>="2026-12"&&!!window.JJPCapillasDirecto;
      if(direct&&data().serviciosCapillasDirectosVerificados!==true)return unavailable("Capillas sin validación del origen directo.");
      const rows=all.filter(r=>!direct||r.fuente==="Eventos Capillas").filter(r=>{
        const d=date(r);return d?d.slice(0,7)===m:r.mes===m;
      });
      // An empty historical list does not certify zero activity.
      if(!rows.length&&!(direct&&m===today().slice(0,7)))return unavailable("Sin cobertura de servicios en "+m+".");
      if(p.day&&rows.some(r=>!date(r)))return unavailable("Hay servicios sin fecha confirmada.");
      const selected=p.day?rows.filter(r=>date(r)===p.day):rows;
      const modality=r=>normal(r.previsionUsoInmediato||r.prevision_uso_inmediato||r.Prevision_Uso_Inmediato);
      const match=r=>metric==="total"||(
        metric==="prevision"?(typeof window.esServicioCapillasPrevision==="function"?window.esServicioCapillasPrevision(r):modality(r).includes("PREVISION")):
        (typeof window.esServicioCapillasUsoInmediato==="function"?window.esServicioCapillasUsoInmediato(r):modality(r)==="UI"||modality(r).includes("USO INMEDIATO"))
      );
      result.push(selected.filter(match).length);
    }
    return {value:sum(result),reason:cap?"Servicios registrados y programados según el corte operativo.":undefined};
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
  if(typeof module==="object"&&module.exports){module.exports={localDay,plan,months,sum,numeric,exactAmount,finance,restaurarTipografiaIngresos};return;}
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
    document.head.append(s);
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
    if(p.k==="egresos"){
      const option=Array.from(p.metric.options).find(o=>o.value==="fechaPago");
      if(option){option.disabled=mode!=="daily";option.hidden=mode!=="daily";}
      if(mode!=="daily"&&p.metric.value==="fechaPago")p.metric.value="pagado";
    }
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
    const note=el("p","jjp-cmp-note","");note.setAttribute("role","status");section.append(note);
    if(grid)grid.insertAdjacentElement("afterend",section);
    else{
      const header=host.querySelector(".detail-header,.detail-page-header");
      if(header)header.insertAdjacentElement("afterend",section);else host.prepend(section);
    }
    const p={k,section,mode,metric,a,b,left,right,difference,note,selections:{},custom:false};
    configureInputs(p);
    mode.addEventListener("change",()=>{
      p.custom=true;
      // Contratos son el único indicador comercial con detalle diario certificado.
      if(k==="ventas"&&mode.value==="daily")metric.value="contratos";
      if(k==="egresos"&&mode.value==="daily"&&metric.value==="pagado")metric.value="fechaPago";
      configureInputs(p);paint(p);
    });
    for(const n of [a,b,metric])n.addEventListener("change",()=>{p.custom=true;p.selections[mode.value]=[a.value,b.value];paint(p);});
    panels.set(k,p);
    return p;
  }
  function paint(p){
    if(!allowed(p.k)){p.section.hidden=true;return;}
    p.section.hidden=false;
    const spec=specs[p.k],kind=spec.metrics.find(m=>m[0]===p.metric.value)?.[2]||"money";
    const range=plan(p.mode.value,p.a.value,p.b.value);
    const {left,right,difference}=p;
    if(!range){for(const x of [left,right,difference]){set(x.value,"—");set(x.detail,"");}set(p.note,"Selecciona dos periodos válidos.");return;}
    const a=evaluate(p.k,p.metric.value,range.a),b=evaluate(p.k,p.metric.value,range.b);
    for(const [card,item,r] of [[left,a,range.a],[right,b,range.b]]){
      set(card.title,r.label);set(card.value,format(item.value,kind));set(card.detail,fin(item.value)?(item.incomplete?"Subtotal identificado":item.stale?"Última versión validada":""):item.reason||"Información no disponible");
    }
    const compare=range.comparable&&fin(a.value)&&fin(b.value);
    set(difference.title,range.partial||a.incomplete||b.incomplete||a.stale||b.stale?"Variación provisional A vs B":"Variación A vs B");
    const delta=compare?a.value-b.value:null;
    const v=compare&&b.value!==0?delta/Math.abs(b.value):null;
    set(difference.value,fin(v)?pct(v):"—");
    set(difference.detail,compare?(b.value===0?"Base de comparación cero · diferencia "+format(delta,kind):"Diferencia: "+(delta>0?"+":"")+format(delta,kind)):"Sin periodos equivalentes o datos suficientes.");
    difference.value.classList.toggle("jjp-cmp-up",fin(v)&&v>0);
    difference.value.classList.toggle("jjp-cmp-down",fin(v)&&v<0);
    let extras=[...new Set([a.reason,b.reason].filter(Boolean))].filter(s=>fin(a.value)&&s===a.reason||fin(b.value)&&s===b.reason);
    if(p.k==="marketing"&&window.marketingExcelQA?.archivos&&Object.values(window.marketingExcelQA.archivos).some(x=>x.antigua))extras.push("Último corte validado disponible.");
    set(p.note,[range.note,...extras].join(" "));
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