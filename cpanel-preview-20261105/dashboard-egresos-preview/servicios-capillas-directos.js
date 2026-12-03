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
    const raiz = document.querySelector("#pageServiciosCapillas .page-header");
    if (!raiz) return;
    let mensaje = document.getElementById("estadoConciliacionCapillas");
    if (!mensaje) {
      mensaje = document.createElement("div");
      mensaje.id = "estadoConciliacionCapillas";
      mensaje.setAttribute("role", "status");
      mensaje.style.cssText = "padding:10px 14px;margin:10px 0 16px;border:1px solid #cbd5e1;border-radius:8px;background:#f8fafc;color:#334155;font-size:13px;line-height:1.5";
      raiz.insertAdjacentElement("afterend", mensaje);
    }
    const meses = Array.isArray(periodo) ? periodo : [periodo];
    const modernos = meses.filter(x => String(x) >= CORTE);
    const antiguos = meses.filter(x => String(x) < CORTE);
    if (!modernos.length) {
      mensaje.textContent = "Fuente histórica: BI_Servicios. Los meses anteriores a diciembre de 2026 aún requieren conciliación con Operaciones.";
      return;
    }
    if (!state.datos.serviciosCapillasDirectosVerificados) {
      mensaje.textContent = "ADVERTENCIA: la lectura de Eventos Capillas no se pudo validar. Los totales recientes no están conciliados; no utilizarlos para informes hasta actualizar. " +
        String(state.datos.serviciosCapillasError || "");
      return;
    }
    const p = state.datos.serviciosCapillasProgramados || [];
    const q = state.datos.serviciosCapillasPendientes || [];
    const registrados = (state.datos.servicios || []).filter(x =>
      x.fuente === "Eventos Capillas" && modernos.includes(x.mes));
    const iniciados = registrados.filter(x =>
      x.estadoDirectoMensual === "iniciado" || x.estadoDirectoMensual === "concluido"
    );
    const previstos = p.filter(x => modernos.includes(x.mes));
    const sinHorario = q.filter(x => modernos.includes(x.mes));
    const ultima = state.datos.serviciosCapillasDirectosActualizados
      ? new Date(state.datos.serviciosCapillasDirectosActualizados).toLocaleString("es-MX", {timeZone:TZ})
      : "sin fecha";
    mensaje.textContent = "Eventos Capillas (Operaciones) · Total registrado para el periodo: " + registrados.length +
      " · Iniciados: " + iniciados.length +
      " · Programados: " + previstos.length +
      " · Sin inicio/crematorio confirmado: " + sinHorario.length +
      " · Velaciones finalizadas: " + iniciados.filter(x => {
        const fin = fecha(x.fechaFin);
        return fin && fin <= new Date();
      }).length +
      " · Última validación: " + ultima +
      (antiguos.length ? " · Meses anteriores: BI_Servicios (sin nueva conciliación)." : "") +
      ". El total incluye los servicios programados aunque aún no comiencen; se agrupan por mes previsto de servicio.";
  }
  window.JJPCapillasDirecto = {
    CORTE, TZ, fecha, mesLocal, esCapillas, mesBI, transformar, separar, fusionar, mostrarEstado
  };
})();
