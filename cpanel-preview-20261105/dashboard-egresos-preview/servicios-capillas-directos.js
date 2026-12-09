/* Servicios Capillas: fuente operativa mensual (desde 2026-12).
 * BI_Servicios permanece intacto como fuente de meses anteriores y Parque.
 * Fuente operativa: SharePoint Operaciones / Eventos Capillas (lectura solamente).
 */
(function () {
  "use strict";
  const CORTE = "2026-12";
  const TZ = "America/Monterrey";
  const acentuar = value => String(value || "").normalize("NFD")
    .replace(/[\u0300-\u036f]/g, "").trim().toUpperCase();
  const clave = value => acentuar(value).replace(/[^A-Z0-9]/g, "");
  function fecha(valor) {
    if (!valor) return null;
    const f = new Date(valor);
    return Number.isNaN(f.getTime()) || f.getFullYear() < 2020 ? null : f;
  }
  function mesLocal(f) {
    if (!f) return "";
    const partes = new Intl.DateTimeFormat("en-US", {
      timeZone: TZ, month: "2-digit", year: "numeric"
    }).formatToParts(f);
    const anio = partes.find(x => x.type === "year")?.value;
    const mes = partes.find(x => x.type === "month")?.value;
    return anio && mes ? anio + "-" + mes : "";
  }
  function fechaServicio(item) {
    const iso = item?.fechaServicio || item?.fechaCreacionOrigen || item?.fechaCreacionOriginal;
    return fecha(iso);
  }
  function mesBI(item) {
    const original = String(item?.mes || "").trim();
    if (/^\d{4}-\d{2}$/.test(original)) return original;
    return mesLocal(fechaServicio(item));
  }
  function esCapillas(item) {
    return ["origen", "tipoOrigen", "fuente"].some(k =>
      acentuar(item?.[k]).includes("CAPILLA")
    ) || ["sucursal", "ubicacionServicio"].some(k =>
      /CHURUBUSCO|APODACA|AGUA FRIA|DOMICILIO/i.test(acentuar(item?.[k]))
    );
  }
  function esSinVelacion(tipo, inicio, fin) {
    return tipo.includes("CREMACION DIRECTA") &&
      (tipo.includes("SIN VELACION") ||
       (!tipo.includes("CON VELACION") && !inicio && !fin));
  }
  // Currency fields are supplied by Graph as numbers. Do not confuse an
  // absent or invalid amount with an explicit zero.
  function importe(value) {
    if (typeof value !== "number" && typeof value !== "string") return null;
    if (typeof value === "string" && !/^-?\d+(?:\.\d{1,2})?$/.test(value.trim())) return null;
    const n = Number(value);
    return Number.isFinite(n) && n >= 0 && Number.isSafeInteger(Math.round(n * 100))
      ? Math.round(n * 100) / 100 : null;
  }
  function transformar(item, ahora = new Date()) {
    const c = item?.fields || {};
    if (c.ModoPrueba === true || acentuar(c.ModoPrueba) === "TRUE") return null;
    const inicioVelacion = fecha(c.field_36);
    const finVelacion = fecha(c.field_37);
    const tipo = String(c.field_32 || "").trim();
    const sinVelacion = esSinVelacion(acentuar(tipo), inicioVelacion, finVelacion);
    const crematorio = fecha(c.FechayHoraInicioCrematorio);
    const registro = fecha(c.Created);
    const inicio = sinVelacion ? crematorio : inicioVelacion;
    const efectiva = inicio || registro;
    const mes = mesLocal(efectiva);
    if (!efectiva || mes < CORTE) return null;
    const pendienteFecha = !inicio;
    const estado = pendienteFecha ? "sin_fecha" : inicio > ahora ? "programado"
      : (!sinVelacion && finVelacion && finVelacion <= ahora ? "concluido" : "iniciado");
    const ubicacion = sinVelacion ? "CREMATORIO" : String(c.field_39 || "").trim();
    return {
      id: "operaciones-capillas-" + item.id,
      idOrigen: String(item.id),
      fuente: "Eventos Capillas",
      origen: "Capillas", tipoOrigen: "Capillas",
      mes,
      numeroServicio: String(c.field_1 || "").trim(),
      numeroReferencia: String(c.field_1 || "").trim(),
      referenciaContrato: String(c.Referencia || c.Title || "").trim(),
      fechaServicio: efectiva.toISOString(),
      fechaFin: finVelacion && !sinVelacion ? finVelacion.toISOString() : "",
      fechaCreacionOrigen: registro ? registro.toISOString() : "",
      fechaCreacionOriginal: registro ? registro.toISOString() : "",
      fechaCrematorio: crematorio ? crematorio.toISOString() : "",
      finado: String(c.field_2 || "").trim(),
      previsionUsoInmediato: String(c.field_9 || "").trim(),
      sucursal: ubicacion,
      ubicacionServicio: ubicacion,
      sala: sinVelacion || acentuar(ubicacion).includes("DOMICILIO")
        ? "" : String(c.field_40 || "").trim(),
      tipoServicio: tipo,
      asesor: String(c.field_11 || "").trim(),
      responsable: String(c.field_11 || "").trim(),
      // Confirmed internal columns in Registro-Servicios-JJP/api/registro-servicio.php.
      precioVenta: importe(c.field_12),
      precioTotalServicio: importe(c.field_27),
      estadoDirectoMensual: estado,
      sinFechaConfirmada: pendienteFecha,
      agendaSinVelacion: sinVelacion
    };
  }
  function separar(servicios = [], ahora = new Date()) {
    const vistos = new Set();
    const iniciados = [], programados = [], pendientes = [], concluidos = [];
    for (const item of servicios) {
      if (!item || item.mes < CORTE) continue;
      const identificador = clave(item.referenciaContrato)
        ? "REF:" + clave(item.referenciaContrato)
        : "ID:" + String(item.idOrigen || item.id);
      if (vistos.has(identificador)) continue;
      vistos.add(identificador);
      const f = fecha(item.fechaServicio);
      const fin = fecha(item.fechaFin);
      const estado = item.sinFechaConfirmada || !f ? "sin_fecha"
        : f > ahora ? "programado"
        : (fin && fin <= ahora ? "concluido" : "iniciado");
      const row = { ...item, estadoDirectoMensual: estado };
      if (estado === "iniciado" || estado === "concluido") {
        iniciados.push(row);
        if (estado === "concluido") concluidos.push(row);
      }
      else if (estado === "programado") programados.push(row);
      else pendientes.push(row);
    }
    return { iniciados, programados, pendientes, concluidos };
  }
  function fusionar(bi = [], operativos = [], ahora = new Date()) {
    const sep = separar(operativos, ahora);
    const historico = bi.filter(item => !(
      esCapillas(item) && mesBI(item) >= CORTE
    ));
    const referenciasBi = new Set(bi.filter(item =>
      esCapillas(item) && mesBI(item) >= CORTE
    ).map(item => clave(item.referenciaContrato || item.numeroReferencia)).filter(Boolean));
    // El KPI mensual incluye todo servicio registrado PARA el mes,
    // independientemente de que su velacion/cremacion haya iniciado.
    // Los tres estados permanecen separados para la agenda operativa.
    const registrados = [
      ...sep.iniciados,
      ...sep.programados,
      ...sep.pendientes
    ];
    const ausentesEnBI = registrados.filter(x =>
      !referenciasBi.has(clave(x.referenciaContrato))
    ).length;
    return {
      servicios: historico.concat(registrados),
      programados: sep.programados,
      pendientes: sep.pendientes,
      concluidos: sep.concluidos,
      ausentesEnBI,
      leidos: operativos.length,
      registrados: registrados.length,
      iniciados: sep.iniciados.length
    };
  }
  function mostrarEstado(state, periodo) {
    const meses = Array.isArray(periodo) ? periodo : [periodo];
    const modernos = meses.filter(x => String(x) >= CORTE);
    let mensaje = document.getElementById("estadoConciliacionCapillas");

    // El resumen informativo no se muestra en el funcionamiento normal.
    // Solo conservar la advertencia cuando los datos recientes no estén validados.
    if (!modernos.length || state.datos.serviciosCapillasDirectosVerificados === true) {
      mensaje?.remove();
      return;
    }

    const raiz = document.querySelector("#pageServiciosCapillas .page-header");
    if (!raiz) return;
    if (!mensaje) {
      mensaje = document.createElement("div");
      mensaje.id = "estadoConciliacionCapillas";
      mensaje.setAttribute("role", "status");
      mensaje.style.cssText = "padding:10px 14px;margin:10px 0 16px;border:1px solid #cbd5e1;border-radius:8px;background:#f8fafc;color:#334155;font-size:13px;line-height:1.5";
      raiz.insertAdjacentElement("afterend", mensaje);
    }
    mensaje.textContent = "ADVERTENCIA: la lectura de Eventos Capillas no se pudo validar. Los totales recientes no están conciliados; no utilizarlos para informes hasta actualizar. " +
      String(state.datos.serviciosCapillasError || "");
  }
  // Independent monetary snapshot. The operational merge never determines
  // financial availability. One verified snapshot per month and origin.
  function origenUi(r) {
    const o = [r?.origen, r?.tipoOrigen, r?.fuente].map(acentuar);
    if (o.some(x => x.includes("CAPILLA"))) return "Capillas";
    if (o.some(x => x.includes("PARQUE"))) return "Parque";
    if (acentuar(r?.sucursal).match(/CHURUBUSCO|APODACA|AGUA FRIA/)) return "Capillas";
    if (acentuar(r?.ubicacionServicio).match(/LOTE|NICHO|SECCION/)) return "Parque";
    return "";
  }
  const esUi = r => acentuar(r?.previsionUsoInmediato) === "USO INMEDIATO";
  const mesValido = m => /^\d{4}-(0[1-9]|1[0-2])$/.test(String(m)) && String(m).slice(0,4) >= "2000";
  function mesesDelAnio(y) {
    return Array.from({length:12}, (_,i) => y+"-"+String(i+1).padStart(2,"0"));
  }
  function actualizarVentasUi(anterior, {bi=[], directos=[], meses=[], biOk=false, directosOk=false, ahora=new Date()} = {}) {
    const out = {};
    for (const [m,v] of Object.entries(anterior || {})) {
      if (mesValido(m) && v && typeof v === "object") out[m] = {...v};
    }
    const hoy = mesLocal(ahora);
    const ahoraIso = ahora.toISOString();
    const indexBi = new Map(), indexDirectos = new Map();
    for (const r of bi) {
      const m=mesBI(r);
      if (!mesValido(m)) continue;
      if (!indexBi.has(m)) indexBi.set(m,[]);
      indexBi.get(m).push(r);
    }
    const sep=separar(directos,ahora);
    for (const r of [...sep.iniciados,...sep.programados,...sep.pendientes]) {
      if (!mesValido(r.mes)) continue;
      if (!indexDirectos.has(r.mes)) indexDirectos.set(r.mes,[]);
      indexDirectos.get(r.mes).push(r);
    }
    const mesesBi=new Set(meses.filter(mesValido));
    if (!meses.length) {
      const years=new Set([hoy.slice(0,4),...Object.keys(out).map(m=>m.slice(0,4)),...Array.from(indexBi.keys(),m=>m.slice(0,4))]);
      for(const y of years) for(const m of mesesDelAnio(y)) mesesBi.add(m);
    }
    const mesesDir=new Set([...Object.keys(out),...mesesBi,...indexDirectos.keys()].filter(m=>mesValido(m)&&m>=CORTE));
    function guardar(m,origin,rows,ok,source) {
      out[m] ||= {};
      const prev=out[m][origin];
      const ui=rows.filter(esUi);
      const valores=ui.map(r=>importe(origin==="Capillas"?r.precioVenta:r.precioTotalServicio));
      const ids=ui.map(r=>String(r.id||r.idOrigen||""));
      const correcto=ok && valores.every(x=>x!==null) && ids.every(Boolean) && new Set(ids).size===ids.length;
      if (!correcto) {
        out[m][origin]=prev && Array.isArray(prev.filas)
          ? {...prev,estado:"anterior",motivo:ok?"Importe o identificador pendiente de verificar":"No se pudo actualizar la fuente"}
          : {filas:null,fecha:"",estado:"no_disponible",fuente:source,motivo:ok?"Importe o identificador pendiente de verificar":"No se pudo actualizar la fuente"};
        return;
      }
      out[m][origin]={
        filas:ui.map((r,i)=>({
          id:ids[i], mes:m, origen:origin, previsionUsoInmediato:"USO INMEDIATO",
          asesor:String(r.asesor||r.responsable||"").trim(),
          monto:valores[i]
        })),
        fecha:ahoraIso, estado:"verificado", fuente:source, motivo:""
      };
    }
    for (const m of mesesBi) {
      const rows=indexBi.get(m)||[];
      const desconocido=rows.some(r=>esUi(r)&&!origenUi(r));
      guardar(m,"Parque",rows.filter(r=>origenUi(r)==="Parque"),biOk&&!desconocido,"BI_Servicios");
      if(m<CORTE)guardar(m,"Capillas",rows.filter(r=>origenUi(r)==="Capillas"),biOk&&!desconocido,"BI_Servicios");
    }
    for(const m of mesesDir) guardar(m,"Capillas",indexDirectos.get(m)||[],directosOk,"Eventos Capillas");
    return out;
  }
  function leerVentasUi(snapshot, periodo) {
    const meses=Array.isArray(periodo)?periodo:[periodo];
    const filas=[], fuentes=[]; let completo=meses.length>0, anterior=false;
    for(const m of meses) for(const origin of ["Capillas","Parque"]) {
      const v=snapshot?.[m]?.[origin];
      if(!v||!Array.isArray(v.filas)||v.filas.some(r=>importe(r.monto)===null)){
        completo=false;fuentes.push({mes:m,origen:origin,estado:"no_disponible",fecha:""});continue;
      }
      if(v.estado!=="verificado")anterior=true;
      filas.push(...v.filas);
      fuentes.push({mes:m,origen:origin,estado:v.estado,fecha:v.fecha});
    }
    const hayDatos=fuentes.some(f=>f.estado!=="no_disponible");
    const subtotal=hayDatos?filas.reduce((n,r)=>n+Math.round(r.monto*100),0)/100:NaN;
    return {filas,fuentes,completo,anterior,subtotal,total:completo?subtotal:NaN};
  }
  function restaurarVentasUi(snapshot) {
    const out={};
    for(const [m,origenes] of Object.entries(snapshot||{})){
      if(!mesValido(m)||!origenes)continue;
      out[m]={};
      for(const origin of ["Capillas","Parque"]){
        const v=origenes[origin];
        if(v)out[m][origin]={...v,estado:Array.isArray(v.filas)?"anterior":"no_disponible"};
      }
    }
    return out;
  }
  function mostrarEstadoVentasUi(snapshot,periodo) {
    const info=leerVentasUi(snapshot,periodo);
    const kpi=document.getElementById("pageVentasUiTotal");
    if(!kpi)return;
    let aviso=document.getElementById("estadoVentasUiFinanciero");
    if(info.completo&&!info.anterior){aviso?.remove();return;}
    if(!aviso){
      aviso=document.createElement("small");aviso.id="estadoVentasUiFinanciero";
      aviso.setAttribute("role","status");aviso.style.cssText="display:block;font-size:11px;line-height:1.4;margin-top:5px;color:#92400e;overflow-wrap:anywhere";
      kpi.insertAdjacentElement("afterend",aviso);
    }
    const fmt=new Intl.NumberFormat("es-MX",{style:"currency",currency:"MXN"});
    if(!info.completo){
      const conocidos=info.filas.reduce((n,r)=>n+Math.round(r.monto*100),0)/100;
      const verificadas=info.fuentes.some(f=>f.estado!=="no_disponible");
      aviso.textContent=(verificadas?"Información parcial; subtotal conocido: "+fmt.format(conocidos)+". ":"Sin importes validados para el periodo. ")+(info.anterior?"Incluye datos de la última lectura válida. ":"")+"Falta "+[...new Set(info.fuentes.filter(f=>f.estado==="no_disponible").map(f=>f.origen))].join(" / ")+".";

    }else{
      const fechas=info.fuentes.map(f=>f.fecha).filter(Boolean).sort();
      aviso.textContent="Último dato validado"+(fechas.length?" · "+new Date(fechas[0]).toLocaleString("es-MX",{timeZone:TZ}):"")+". Actualización pendiente.";
    }
  }
  window.JJPCapillasDirecto = {
    CORTE, TZ, fecha, mesLocal, esCapillas, mesBI, transformar, separar, fusionar, mostrarEstado,
    importe, actualizarVentasUi, leerVentasUi, restaurarVentasUi, mostrarEstadoVentasUi
  };
})();
