/* QA commercial reconciliation only. Preserve all existing sales calculations and loaders. */
(() => {
  let snapshot=null, inFlight=null, refreshed=0, lastPeriod=[];
  const known=v=>typeof v==="number"&&Number.isFinite(v);
  const cents=v=>known(v)?v/100:null;
  const currency=v=>known(v)?new Intl.NumberFormat("es-MX",{style:"currency",currency:"MXN"}).format(v):"—";
  const number=v=>known(v)?new Intl.NumberFormat("es-MX").format(v):"—";
  const delta=(a,b)=>known(a)&&known(b)?a-b:null;
  const keys=p=>[...new Set((Array.isArray(p)?p:[p]).filter(m=>typeof m==="string"&&/^20\d\d-(0[1-9]|1[0-2])$/.test(m)))];
  function total(data,ms,field,scale=1){
    if(!ms.length)return null;
    const values=ms.map(m=>data?.[m]?.[field]);
    return values.every(known)?values.reduce((a,b)=>a+b,0)/scale:null;
  }
  function elm(tag,text){
    const n=document.createElement(tag);
    if(text!==undefined)n.textContent=String(text);
    return n;
  }
  function addTable(host,headers,rows){
    const wrap=elm("div");wrap.style.overflowX="auto";
    const table=elm("table");table.style.width="100%";
    const head=elm("thead"),tr=elm("tr");
    headers.forEach(v=>tr.append(elm("th",v)));head.append(tr);table.append(head);
    const body=elm("tbody");
    rows.forEach(row=>{
      const tr=elm("tr");
      row.forEach(v=>{const td=elm("td",v);td.style.padding="7px 9px";tr.append(td);});
      body.append(tr);
    });
    table.append(body);wrap.append(table);host.append(wrap);
  }
  function safeCalc(fn,ms){
    try{const v=fn(ms);return known(v)?v:null;}catch(e){return null;}
  }
  function draw(){
    const host=document.getElementById("pageVentas");
    if(!host)return;
    let section=document.getElementById("qaConciliacionComercial");
    if(!section){
      section=elm("section");section.id="qaConciliacionComercial";
      section.style.cssText="margin:16px 0;padding:16px;border:1px solid #cbd5e1;border-radius:8px;background:var(--card-bg,#fff);color:var(--text,#213547)";
      host.prepend(section);
    }
    const p=keys(lastPeriod);
    const years=[...new Set(p.map(m=>m.slice(0,4)))];
    section.replaceChildren(elm("h2","Conciliación comercial · motor Excel unificado (QA)"));
    const note=elm("p","Comparación de fuentes, no sustitución de las cifras actuales. Los importes de contratos no se suman a la venta comercial. — = información no disponible.");
    section.append(note);
    const refresh=elm("button","Actualizar comparación");refresh.type="button";refresh.disabled=!!inFlight;
    refresh.onclick=()=>load(true);section.append(refresh);
    if(!snapshot){section.append(elm("p",inFlight?"Consultando caché comercial…":"Información comercial no disponible. Puedes actualizar la comparación."));return;}
    const allSales=Object.assign({},...Object.values(snapshot.ventas||{}).map(v=>v.meses||{}));
    const c=snapshot.contratos?.meses||{};
    const originals=[
      ["Previsión",total(allSales,p,"ventasCentavos",100),safeCalc(sumarVentasPrevision,p),currency],
      ["UI · total comercial / operativo",total(allSales,p,"uiVentasCentavos",100),safeCalc(sumarVentasUiPeriodo,p),currency],
      ["Meta Dirección · Previsión",total(allSales,p,"metaDireccionCentavos",100),safeCalc(sumarMetaPrevisionMensual,p),currency],
      ["Meta Dirección · UI",total(allSales,p,"metaUiDireccionCentavos",100),safeCalc(sumarMetaUiMensual,p),currency],
      ["Contratos · claves no repetidas / conteo actual",total(c,p,"contratosUnicosNoRepetidos"),safeCalc(contarContratos,p),number]
    ];
    section.append(elm("p","Periodo: "+(p.join(", ")||"sin selección")+". Los cortes de las fuentes pueden diferir."));
    addTable(section,["Control","Excel unificado","Dashboard cargado","Diferencia (Dashboard − Excel)"],originals.map(([name,a,b,fmt])=>[name,fmt(a),fmt(b),fmt(delta(b,a))]));
    for(const y of years){
      const v=snapshot.ventas?.[y], stamp=snapshot.archivos?.["ventas-"+y];
      if(!v){section.append(elm("p","Sin Excel comercial validado para "+y+"."));continue;}
      const st=stamp?.verificadoUTC?new Date(stamp.verificadoUTC).toLocaleString("es-MX",{timeZone:"America/Monterrey"}):"no disponible";
      section.append(elm("p","Ventas "+y+" · verificado: "+st+(stamp?.antigua?" (actualización pendiente).":".")+" "+(v.detalleUiDisponible?"El archivo contiene UI_DETALLE; verificar su conciliación.":"El Excel no contiene UI_DETALLE; el total UI no puede sustituir el desglose operativo.")));
      section.append(elm("h3","Controles mensuales del Excel "+y));
      const rows=Object.entries(v.meses||{}).sort(([a],[b])=>a.localeCompare(b)).map(([m,x])=>[
        m,currency(cents(x.ventasCentavos)),currency(cents(x.uiVentasCentavos)),
        currency(cents(x.metaDireccionCentavos)),currency(cents(x.metaUiDireccionCentavos)),
        currency(cents(x.metaCentavos)),currency(cents(x.ventas2025Centavos)),currency(cents(x.uiVentas2025Centavos)),
        currency(cents(x.diferenciaCentavos))
      ]);
      addTable(section,["Mes","Previsión","UI","Meta Prev.","Meta UI","Metas asesores","Prev. 2025 (mes completo)","UI 2025 (mes completo)","Diferencia mensual-semanal"],rows);
    }
    const ca=snapshot.archivos?.["contratos-todo"];
    section.append(elm("h3","Contratos · control estructural"));
    if(ca?.verificadoUTC)section.append(elm("p","Verificación: "+new Date(ca.verificadoUTC).toLocaleString("es-MX",{timeZone:"America/Monterrey"})+(ca.antigua?" (actualización pendiente).":".")));
    addTable(section,["Mes","Candidatos","Claves sin repetición","Filas de grupos repetidos","Marcas de cancelación","Importes sin valor"],p.map(m=>[m,number(c[m]?.candidatos),number(c[m]?.contratosUnicosNoRepetidos),number(c[m]?.filasRepetidasIgnoradas),number(c[m]?.marcasCancelacion),number(c[m]?.importesSinValor)]));
    section.append(elm("p","Pendiente de certificar vigencia contractual y coincidencia de alcances UI. Las cifras de 2025 corresponden al mes completo, no al comparativo diario. Las metas Dirección son independientes de las metas individuales. No se ha cambiado ningún indicador de Ventas existente."));
  }
  async function load(force=false){
    if(inFlight)return inFlight;
    if(!force&&snapshot&&Date.now()-refreshed<60000){draw();return;}
    inFlight=(async()=>{
      try{
        const r=await fetch("__COMERCIAL_API__?area=comercial&modo=conciliacion",{credentials:"same-origin",cache:"no-store",headers:{Accept:"application/json"}});
        if(!r.ok)throw Error("HTTP "+r.status);
        const d=await r.json();
        if(!d.ok||d.fuente!=="EXCEL_UNIFICADO_CONCILIACION_COMERCIAL"||!d.ventas||!d.archivos)throw Error("Respuesta comercial no certificada");
        snapshot=d;refreshed=Date.now();
      }catch(e){snapshot=null;console.warn("Conciliación comercial no disponible",e);}
    })();
    draw();
    try{await inFlight;}finally{inFlight=null;draw();}
  }
  const original=renderDetalleVentas;
  renderDetalleVentas=function(p,...rest){
    original.call(this,p,...rest);
    lastPeriod=keys(p);
    // Avoid a new read for each filter action while the cache response is fresh.
    if(snapshot)draw();
    if(!inFlight&&(!snapshot||Date.now()-refreshed>=60000))load();
  };
})();