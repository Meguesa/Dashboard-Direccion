/* QA: activate verified 2026 Prevision, Direction goals and registered contract detail. UI operations remain independent. */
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
  const legacy={
    sumarVentas,sumarVentasPrevision,sumarMetaPrevisionMensual,sumarMetaUiMensual,
    obtenerVentasPorAsesorBase,obtenerUnidadesVenta,contarContratos,
    renderTablaVentasContratos,calcularTicketsPromedioVentasPorTipo
  };
  const scope2026=p=>{const m=keys(p);return m.length>0&&m.every(k=>k.startsWith("2026-"));};
  const monthly=()=>snapshot?.ventas?.["2026"]?.meses||{};
  const control=(p,f)=>{const v=total(monthly(),keys(p),f,100);return known(v)?v:NaN;};
  const legacyPrev=p=>{
    const rows=obtenerVentasMensuales(p), base=rows.length?rows:legacy.obtenerVentasPorAsesorBase(p);
    return base.length?base.reduce((a,r)=>a+obtenerMontoVenta(r),0):legacy.sumarVentasPrevision(p);
  };
  const legacyMetaPrev=p=>obtenerMetasVentasMes(p).length?legacy.sumarMetaPrevisionMensual(p):null;
  sumarVentas=p=>scope2026(p)?control(p,"ventasCentavos"):legacy.sumarVentas(p);
  sumarVentasPrevision=p=>scope2026(p)?control(p,"ventasCentavos"):legacy.sumarVentasPrevision(p);
  sumarMetaPrevisionMensual=p=>scope2026(p)?control(p,"metaDireccionCentavos"):legacy.sumarMetaPrevisionMensual(p);
  sumarMetaUiMensual=p=>scope2026(p)?control(p,"metaUiDireccionCentavos"):legacy.sumarMetaUiMensual(p);
  obtenerVentasPorAsesorBase=p=>{
    if(!scope2026(p))return legacy.obtenerVentasPorAsesorBase(p);
    const rows=snapshot?.ventas?.["2026"]?.registros;
    if(!Array.isArray(rows))return [];
    const selected=new Set(keys(p));
    return rows.filter(r=>selected.has(r.mes)&&(r.montoVenta!==0||r.totalUnidades>0||r.metaMensual>0));
  };
  obtenerUnidadesVenta=r=>{
    if(r?.fuenteOrigen!=="excel_unificado_comercial")return legacy.obtenerUnidadesVenta(r);
    const n=Number(r.totalUnidades)||["serviciosAf","serviciosCh","propiedades","nichos","tsTsc"].reduce((a,f)=>a+Number(r[f]||0),0);
    // Positive money with an empty unit breakdown is unknown, not one unit.
    return n>0?n:r.montoVenta>0?NaN:0;
  };
  function contractRows(p){
    const d=snapshot?.contratos, ms=keys(p);
    if(!d||!Array.isArray(d.registros2026)||!ms.every(m=>Object.hasOwn(d.meses||{},m)))return null;
    const selection=new Set(ms);
    const rows=d.registros2026.filter(r=>selection.has(r.mes));
    const expected=total(d.meses,ms,"contratosUnicosNoRepetidos");
    return known(expected)&&rows.length===expected?rows:null;
  }
  contarContratos=p=>scope2026(p)?(contractRows(p)?.length??NaN):legacy.contarContratos(p);
  calcularTicketsPromedioVentasPorTipo=p=>scope2026(p)?
    {propiedades:{ticketPromedio:NaN},servicios:{ticketPromedio:NaN}}:legacy.calcularTicketsPromedioVentasPorTipo(p);
  renderTablaVentasContratos=function(p){
    if(!scope2026(p))return legacy.renderTablaVentasContratos(p);
    const body=document.getElementById("tablaVentasContratosBody");if(!body)return;
    const rows=contractRows(p);
    if(!rows){body.innerHTML='<tr><td colspan="5">Información contractual no disponible.</td></tr>';return;}
    if(!rows.length){body.innerHTML='<tr><td colspan="5">Sin expedientes registrados en el periodo.</td></tr>';return;}
    const index=typeof crearIndiceModalidadesContratoDashboard==="function"?crearIndiceModalidadesContratoDashboard(state.datos.servicios||[]):null;
    body.replaceChildren();
    rows.slice().sort((a,b)=>String(b.fechaContrato).localeCompare(String(a.fechaContrato))).forEach(r=>{
      const tr=elm("tr");
      const modality=index&&typeof obtenerModalidadContratoDashboard==="function"?obtenerModalidadContratoDashboard(r,index):"Sin clasificar";
      for(const v of [r.numeroContrato,r.cliente||"Sin cliente",(r.tipoServicio||"Sin tipo")+" · "+r.hojaOrigen,modality,currency(r.importeContrato)])tr.append(elm("td",v));
      tr.title="Expediente registrado; vigencia no certificada. "+(r.estadoFuente||"")+". "+(r.integridad||"");
      body.append(tr);
    });
  };
  function setChanged(id,value){const el=document.getElementById(id);if(el&&el.textContent!==String(value))el.textContent=String(value);}
  window.qaPintarComparativoComercial=function(periodo){
    const m="2026-"+String(periodo.mes).padStart(2,"0"),r=monthly()[m];
    const curPrev=cents(r?.ventasCentavos),curUi=cents(r?.uiVentasCentavos),prevPrev=cents(r?.ventas2025Centavos),prevUi=cents(r?.uiVentas2025Centavos);
    const a=known(curPrev)&&known(curUi)?curPrev+curUi:null,b=known(prevPrev)&&known(prevUi)?prevPrev+prevUi:null;
    const closed=!periodo.esMesActual&&m<"2026-"+String(new Date().getMonth()+1).padStart(2,"0");
    const comparable=closed&&known(a)&&known(b)&&b!==0&&r?.referencia2025MesCompleto===true;
    setChanged("yoyVentasSubtitle",closed?"Comparación comercial de meses completos, desde el Excel original.":"Venta comercial acumulada 2026 frente al mes completo de 2025. Sin comparación porcentual de cortes distintos.");
    setChanged("yoyVentasActualLabel",periodo.nombreMes+" 2026"+(closed?"":" · corte del Excel"));
    setChanged("yoyVentasAnteriorLabel",periodo.nombreMes+" 2025 · mes completo");
    setChanged("yoyVentasActual",currency(a));setChanged("yoyVentasAnterior",currency(b));
    setChanged("yoyVentasActualDetail",known(a)?"Previsión "+currency(curPrev)+" + UI comercial "+currency(curUi):"Excel no disponible");
    setChanged("yoyVentasAnteriorDetail",known(b)?"Previsión "+currency(prevPrev)+" + UI comercial "+currency(prevUi):"Referencia no disponible");
    const pct=comparable?(a-b)/Math.abs(b):null;
    setChanged("yoyVentasVariacion",pct===null?"—":new Intl.NumberFormat("es-MX",{style:"percent",maximumFractionDigits:1,signDisplay:"exceptZero"}).format(pct));
    setChanged("yoyVentasVariacionDetail",comparable?currency(a-b)+" vs 2025":"No hay cortes equivalentes");
    const card=document.getElementById("yoyVentasVariacionCard"),cls=comparable?(a>b?"is-positive":a<b?"is-negative":"is-neutral"):"is-neutral";
    if(card&&!card.classList.contains(cls)){card.classList.remove("is-positive","is-negative","is-neutral");card.classList.add(cls);}
  };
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
    const note=elm("p","QA 2026: Previsión y metas Dirección desde Excel; contratos registrados desde las tres hojas originales. UI del indicador y desglose por responsable conservan la fuente operativa. La referencia comercial UI se muestra por separado. Los importes de contratos no se suman a la venta comercial. — = información no disponible.");
    section.append(note);
    const refresh=elm("button","Actualizar comparación");refresh.type="button";refresh.disabled=!!inFlight;
    refresh.onclick=()=>load(true);section.append(refresh);
    if(!snapshot){section.append(elm("p",inFlight?"Consultando caché comercial…":"Información comercial no disponible. Puedes actualizar la comparación."));return;}
    const allSales=Object.assign({},...Object.values(snapshot.ventas||{}).map(v=>v.meses||{}));
    const c=snapshot.contratos?.meses||{};
    const originals=[
      ["Previsión",total(allSales,p,"ventasCentavos",100),safeCalc(legacyPrev,p),currency],
      ["UI · total comercial / operativo",total(allSales,p,"uiVentasCentavos",100),safeCalc(sumarVentasUiPeriodo,p),currency],
      ["Meta Dirección · Previsión",total(allSales,p,"metaDireccionCentavos",100),safeCalc(legacyMetaPrev,p),currency],
      ["Meta Dirección · UI",total(allSales,p,"metaUiDireccionCentavos",100),safeCalc(legacy.sumarMetaUiMensual,p),currency],
      ["Contratos · claves no repetidas / conteo actual",total(c,p,"contratosUnicosNoRepetidos"),safeCalc(legacy.contarContratos,p),number]
    ];
    section.append(elm("p","Periodo: "+(p.join(", ")||"sin selección")+". Los cortes de las fuentes pueden diferir."));
    addTable(section,["Control","Excel unificado","Fuente anterior / Operaciones","Diferencia (anterior − Excel)"],originals.map(([name,a,b,fmt])=>[name,fmt(a),fmt(b),fmt(delta(b,a))]));
    if(scope2026(p)){
      const prev=total(allSales,p,"ventasCentavos",100),ui=total(allSales,p,"uiVentasCentavos",100);
      section.append(elm("p","Total comercial (Excel): "+currency(known(prev)&&known(ui)?prev+ui:null)+". Total de la portada QA: Previsión Excel más UI operativa; diferencia de alcance pendiente."));
      const rr=contractRows(p);
      if(rr){
        const groups=["LOTES","CHURUBUSCO","AGUA FRIA"];
        addTable(section,["Expedientes registrados sin claves repetidas","Cantidad"],groups.map(g=>[g,number(rr.filter(r=>r.hojaOrigen===g).length)]));
      }
    }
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
    section.append(elm("p","Pendiente de certificar vigencia contractual y coincidencia de alcances UI. Las cifras de 2025 corresponden al mes completo, no al comparativo diario. Las metas Dirección son independientes de las metas individuales. Previsión, metas y expedientes 2026 ya se muestran desde Excel en QA. Tickets no calculables con el desglose contractual disponible. Unidades sin captura no equivalen a una unidad por asesor. Para otros ejercicios se mantienen las fuentes anteriores."));
  }
  async function load(force=false){
    if(inFlight)return inFlight;
    if(!force&&snapshot&&Date.now()-refreshed<60000){draw();return;}
    inFlight=(async()=>{
      try{
        const r=await fetch("__COMERCIAL_API__?area=comercial&modo=integracion",{credentials:"same-origin",cache:"no-store",headers:{Accept:"application/json"}});
        if(!r.ok)throw Error("HTTP "+r.status);
        const d=await r.json();
        if(!d.ok||d.fuente!=="EXCEL_UNIFICADO_CONCILIACION_COMERCIAL"||!d.ventas||!d.archivos)throw Error("Respuesta comercial no certificada");
        if(!Array.isArray(d.ventas?.["2026"]?.registros)||!Array.isArray(d.contratos?.registros2026))throw Error("Detalle comercial no certificado");
        snapshot=d;
      }catch(e){snapshot=null;console.warn("Conciliación comercial no disponible",e);}
    })();
    draw();
    try{await inFlight;}finally{inFlight=null;refreshed=Date.now();if(typeof window.renderDashboard==="function")window.renderDashboard();draw();}
  }
  const original=renderDetalleVentas;
  renderDetalleVentas=function(p,...rest){
    original.call(this,p,...rest);
    lastPeriod=keys(p);
    if(scope2026(p)){
      const contractCard=document.getElementById("pageVentasContratos");
      if(contractCard)contractCard.title="Expedientes registrados con clave no repetida; no equivale a vigencia confirmada.";
      const uiCard=document.getElementById("pageVentasUiTotal");
      if(uiCard)uiCard.title="UI operativa, independiente del total comercial de la hoja UI.";
    }
    // Avoid a new read for each filter action while the cache response is fresh.
    if(snapshot)draw();
    if(!inFlight&&Date.now()-refreshed>=60000)load();
  };
})();