# Homologación de agenda: los KPI mensuales mantienen sus fuentes actuales.
import re
from homologar_perfiles import once

def patch_agenda_helper(s):
    s=once(s,"function transformarParque(item, ahora = new Date()) {",
        "function transformarParque(item, ahora = new Date(), soloMensual = true) {")
    return once(s,"if (!efectiva || mes < CORTE || !item.id) return null;",
        "if (!efectiva || (soloMensual && mes < CORTE) || !item.id) return null;")

def patch_agenda_graph(s):
    s=once(s,'return { servicios: items.map(item => api.transformarParque(item, ahora)).filter(Boolean), error: "" };','''const agenda = [...new Map(items.map(item => api.transformarParque(item, ahora, false))
      .filter(Boolean).map(item => [item.idOrigen, item])).values()];
    return { servicios: items.map(item => api.transformarParque(item, ahora)).filter(Boolean), agenda, error: "" };''')
    s=once(s,"if (!tocaHoy(crematorio) && !tocaHoy(registro)) continue;",
        "if (!crematorio && !registro) continue;")
    s=once(s,"""if (!inicioVelacion || !finVelacion || finVelacion <= inicioVelacion ||
            finVelacion <= inicioDia || inicioVelacion >= finDia) continue;""",
        "if (!inicioVelacion || !finVelacion || finVelacion <= inicioVelacion) continue;")
    s=s.replace('console.info("Agenda Capillas desde Operaciones:", servicios.length, "servicio(s) vigentes o registrados hoy.");','console.info("Agenda completa Capillas desde Operaciones:", servicios.length, "servicio(s) con fecha.");')
    s=once(s,'return { servicios, serviciosMensuales, error: "" };','''const agenda = [...new Map(servicios.map(item => [item.idOrigen, item])).values()];
    const serviciosHoy = agenda.filter(item => item.agendaSinVelacion
      ? tocaHoy(fechaValida(item.fechaCrematorio)) || tocaHoy(fechaValida(item.fechaRegistro))
      : fechaValida(item.fechaFin) > inicioDia && fechaValida(item.fechaServicio) < finDia);
    return { servicios: serviciosHoy, agenda, serviciosMensuales, error: "" };''')
    s=once(s,"agendaCapillasOperaciones: agendaCapillasOperaciones.servicios,",
        """agendaCapillasOperaciones: agendaCapillasOperaciones.servicios,
      agendaCapillasCompleta: agendaCapillasOperaciones.agenda || null,
      agendaParqueCompleta: eventosParque.agenda || null,""")
    return s

def patch_agenda_app(s):
    pattern=r"(?ms)^window\.obtenerServiciosAgendaDia = function \(\) \{.*?^};"
    matches=re.findall(pattern,s)
    if len(matches)!=1:
        raise ValueError("Agenda original ausente o ambigua")
    s=once(s,matches[0],'''window.estadoAgendaOperativa = function () {
  const datos = state.datos.agendaOperacionesCompleta;
  const acceso = window.dashboardAccess;
  const ok = acceso?.permissions?.servicios === true &&
    !acceso.sourceError && !acceso.graphError;
  return {
    capillas: Boolean(ok && Array.isArray(datos?.capillas)),
    parque: Boolean(ok && Array.isArray(datos?.parque))
  };
};
window.obtenerServiciosAgendaDia = function () {
  const v = window.estadoAgendaOperativa();
  const d = state.datos;
  return (v.capillas ? d.agendaCapillasOperaciones || [] : [])
    .concat(v.parque ? d.agendaOperacionesCompleta.parque : []);
};
window.obtenerServiciosCalendario = function () {
  const v = window.estadoAgendaOperativa();
  const d = state.datos.agendaOperacionesCompleta;
  return (v.capillas ? d.capillas : []).concat(v.parque ? d.parque : []);
};''')
    s=once(s,"state.datos.agendaCapillasOperaciones = datosSharePoint.agendaCapillasOperaciones || [];",
        """state.datos.agendaCapillasOperaciones = datosSharePoint.agendaCapillasOperaciones || [];
    state.datos.agendaOperacionesCompleta = {
      capillas: !datosSharePoint.agendaCapillasError &&
        Array.isArray(datosSharePoint.agendaCapillasCompleta) ? datosSharePoint.agendaCapillasCompleta : null,
      parque: !datosSharePoint.serviciosParqueMensualesError &&
        Array.isArray(datosSharePoint.agendaParqueCompleta) ? datosSharePoint.agendaParqueCompleta : null
    };""")
    for origen in ("Capillas","Parque"):
        for estado in ("Activos","Programados"):
            old='setText("serviciosDia'+origen+estado+'Total", formatoNumero(servicios'+origen+estado+'.length));'
            new='setText("serviciosDia'+origen+estado+'Total", window.estadoAgendaOperativa().'+origen.lower()+' ? formatoNumero(servicios'+origen+estado+'.length) : "—");'
            s=once(s,old,new)
    for mensaje in ("Sin servicios activos de Capillas actualmente.","Sin servicios programados de Capillas para hoy."):
        s=once(s,'"'+mensaje+'"','window.estadoAgendaOperativa().capillas ? "'+mensaje+'" : "Agenda de Capillas sin verificar."')
    for mensaje in ("Sin servicios activos de Parque actualmente.","Sin servicios programados de Parque para hoy."):
        s=once(s,'state.datos.serviciosParqueDirectosVerificados ? "'+mensaje+'"','window.estadoAgendaOperativa().parque ? "'+mensaje+'"')
    return s

def patch_calendario(s):
    s=once(s,"let renderPendiente = false;",'''let renderPendiente = false;
  let fechaSeleccionada = null;

  function moverDia(delta) {
    const dia = new Date(fechaSeleccionada || new Date());
    dia.setHours(12, 0, 0, 0);
    dia.setDate(dia.getDate() + delta);
    fechaSeleccionada = dia;
    programarRender();
  }''')
    s=once(s,'<h2>Calendario diario de servicios</h2>','''<h2>Calendario diario de servicios</h2>
            <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin:8px 0">
              <button type="button" id="agendaAnterior" aria-label="Día anterior">← Anterior</button>
              <input type="date" id="agendaFecha" aria-label="Fecha del calendario">
              <button type="button" id="agendaSiguiente" aria-label="Día siguiente">Siguiente →</button>
              <button type="button" id="agendaHoy">Hoy</button>
            </div>''')
    s=once(s,"detalle.parentNode.insertBefore(section, detalle);",'''detalle.parentNode.insertBefore(section, detalle);
    section.querySelector("#agendaAnterior").addEventListener("click", () => moverDia(-1));
    section.querySelector("#agendaSiguiente").addEventListener("click", () => moverDia(1));
    section.querySelector("#agendaHoy").addEventListener("click", () => {
      fechaSeleccionada = null;
      programarRender();
    });
    section.querySelector("#agendaFecha").addEventListener("change", (e) => {
      const valor = e.target.value;
      const fecha = valor ? new Date(valor + "T12:00:00") : null;
      if (fecha && Number.isNaN(fecha.getTime())) return;
      fechaSeleccionada = fecha;
      programarRender();
    });''')
    s=once(s,"const ahora = new Date();\n    const inicioDia = new Date(",
        "const ahora = new Date();\n    const dia = fechaSeleccionada || ahora;\n    const inicioDia = new Date(")
    # Cambiar solamente los límites del calendario, no el reloj de estados.
    start=s.index("function renderCalendario()")
    end=s.index("function crearCabeceraHoras()",start)
    block=s[start:end]
    for name in ("getFullYear","getMonth","getDate"):
        if block.count("ahora."+name+"()")!=2:
            raise ValueError("Límites del calendario distintos")
        block=block.replace("ahora."+name+"()","dia."+name+"()")
    block=once(block,"}).format(ahora);","}).format(dia);")
    line=re.findall(r"(?m)^\s*subtitulo\.textContent\s*=.*?;$",block)
    if len(line)!=1: raise ValueError("Subtítulo del calendario ambiguo")
    block=once(block,line[0],'''      const v = window.estadoAgendaOperativa?.() || {};
      const faltan = [!v.capillas && "Capillas", !v.parque && "Parque"].filter(Boolean);
      subtitulo.textContent = fecha + " · " + (faltan.length === 2
        ? "Información no disponible" : servicios.length + " servicio(s) entre 7:00 AM y 10:00 PM")
        + (faltan.length ? " · Sin verificar: " + faltan.join(", ") : "");''')
    block=once(block,'const subtitulo = document.getElementById("serviciosCalendarioSubtitulo");','''const selector = document.getElementById("agendaFecha");
    if (selector) selector.value = [dia.getFullYear(), String(dia.getMonth()+1).padStart(2,"0"), String(dia.getDate()).padStart(2,"0")].join("-");
    const subtitulo = document.getElementById("serviciosCalendarioSubtitulo");''')
    s=s[:start]+block+s[end:]
    s=once(s,'''const lista = typeof window.obtenerServiciosAgendaDia === "function"
      ? window.obtenerServiciosAgendaDia()
      : (window.state?.datos?.servicios || []);''',
        '''const lista = window.obtenerServiciosCalendario?.() || [];''')
    s=once(s,"const hoyInicio = new Date(ahora.getFullYear(), ahora.getMonth(), ahora.getDate());",
        "const hoyInicio = new Date(inicioDia.getFullYear(), inicioDia.getMonth(), inicioDia.getDate());")
    s=once(s,"const hoyFin = new Date(ahora.getFullYear(), ahora.getMonth(), ahora.getDate() + 1);",
        "const hoyFin = new Date(inicioDia.getFullYear(), inicioDia.getMonth(), inicioDia.getDate() + 1);")
    s=once(s,'''if ((!fecha || fecha < hoyInicio || fecha >= hoyFin) &&
          (!registro || registro < hoyInicio || registro >= hoyFin)) return null;''',
        '''const fechaAgenda = programacion || registro || fecha;
      if (!fechaAgenda || fechaAgenda < hoyInicio || fechaAgenda >= hoyFin) return null;''')
    s=s.replace("// El registro hoy tambien debe mostrarse aunque la cremacion sea posterior.", "// Mostrar la fecha programada; usar fecha de registro solo si falta programación.")
    s=once(s,'(programacion > ahora ? "Programada hoy" : "Hora programada transcurrida")',
        '(programacion > ahora ? (mismaFecha(inicioDia, ahora) ? "Programada hoy" : "Programada") : "Hora programada transcurrida")')
    s=once(s,'"Registrada hoy · sin hora de cremación confirmada"','"Registrada · sin hora de cremación confirmada"')
    return s
