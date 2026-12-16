#!/usr/bin/env python3
"""Unify the latest data reader without changing the role matrix."""
import re
import sys
from pathlib import Path

MARKER = "JJP_LECTURA_HOMOLOGADA_PERFILES_V1"
FIELDS = {
    "ingresos": "ingresos", "egresos": "egresos", "ventas": "ventas",
    "marketing": "marketing", "marketingMedios": "marketingMedios",
    "marketingRedes": "marketingRedes", "servicios": "servicios",
    "metasCobranza": "metasCobranza", "metasVentas": "metasVentas",
    "alertas": "alertas", "parquePropiedades": "parquePropiedades",
}

def once(s, a, b):
    if s.count(a) != 1:
        raise ValueError("Contexto ausente/ambiguo: " + a[:100])
    return s.replace(a,b,1)

def rewrite_reader(graph):
    if MARKER in graph: raise ValueError("Lector ya homologado")
    start = graph.index("async function cargarDatosSharePoint(opciones = {}) {")
    match = re.search(r"\n(?:async )?function \w+\(", graph[start+1:])
    if not match: raise ValueError("No se encontró fin de lector")
    end = start+1+match.start()
    f=graph[start:end]
    f=once(f, "async function cargarDatosSharePoint(opciones = {}) {",
        """async function cargarDatosSharePoint(opciones = {}) {
  // JJP_LECTURA_HOMOLOGADA_PERFILES_V1: a single reader, existing profile.
  const access = window.dashboardAccess?.permissions || {};
  const perfil = window.dashboardAccess?.role;
  if (!perfil) throw new Error("Dashboard sin perfil autorizado");""")
    f=once(f,"await probarConexionSharePoint();","if (perfil === \"Direccion\") await probarConexionSharePoint();")
    f=once(f,"const listas = await obtenerListasSharePoint();",'const listas = perfil === "Direccion" ? await obtenerListasSharePoint() : [];')
    for name, perm in FIELDS.items():
        pat = re.compile(r"(?m)^(\s*const "+re.escape(name)+r"\s*=\s*)([^;]+);")
        found=list(pat.finditer(f))
        if len(found)!=1: raise ValueError("Asignación de fuente no reconocida: "+name)
        m=found[0]
        rhs=m.group(2).strip()
        if "await " not in rhs: raise ValueError("Fuente inesperada: "+name)
        if name=="metasCobranza" and "obtenerMetasCobranzaExcel" not in rhs:
            raise ValueError("El lector de Dirección no utiliza metas Excel")
        f=f[:m.start()]+m.group(1)+f'access.{perm} === true ? ({rhs}) : [];'+f[m.end():]
    pat=re.compile(r"(const\s+\[agendaCapillasOperaciones,\s*eventosParque\]\s*=\s*)(await\s+Promise\.all\(\[.*?\]\));",re.S)
    ms=list(pat.finditer(f))
    if len(ms)!=1: raise ValueError("Falta integración directa de Capillas y Parque")
    m=ms[0]
    rhs=m.group(2)
    if not all(x in rhs for x in ["obtenerAgendaCapillasOperacionesSeguro","obtenerEventosParqueOperacionesSeguro"]):
        raise ValueError("Fuentes de Operaciones inesperadas")
    replacement=m.group(1)+'access.servicios === true ? ('+rhs+') : [{servicios: [], serviciosMensuales: [], error: "Sección no autorizada"}, {servicios: [], error: "Sección no autorizada"}];'
    f=f[:m.start()]+replacement+f[m.end():]
    # Contract fields required by the currently published application.
    for key in ("agendaCapillasOperaciones","serviciosCapillasMensuales","serviciosParqueMensuales","serviciosParqueMensualesError"):
        if not re.search(r"\b"+key+r"\s*:",f): raise ValueError("Falta campo de integración: "+key)
    return graph[:start]+f+graph[end:]

def rewrite_roles(s):
    if MARKER in s: raise ValueError("Roles ya homologados")
    a=s.index("  window.cargarDatosSharePoint = async function (opciones = {}) {")
    b=s.index("\n  const originalMostrarPagina",a)
    s=s[:a]+'''  // JJP_LECTURA_HOMOLOGADA_PERFILES_V1: one source for every authorized role.
  // The role matrix above remains unchanged. Source failures never count as
  // a successful refresh or persist a partial snapshot.
  const cargasInicialesHomologadas = new Set();
  window.cargarDatosSharePoint = async function (opciones = {}) {
    const role = window.dashboardAccess.role;
    if (!role || !originalCargarDatosSharePoint) {
      mostrarPanelAcceso("denied", "Acceso al Dashboard no autorizado", "No se encontró un perfil o lector válido.");
      return null;
    }
    window.dashboardAccess.graphError = null;
    window.dashboardAccess.sourceError = null;
    const cuenta = window.dashboardAccess.account?.homeAccountId || window.dashboardAccess.account?.username || "";
    const key = "dashboardFuentesHomologadas20261216:" + role + ":" + cuenta;
    let completada = cargasInicialesHomologadas.has(key);
    try { completada = completada || localStorage.getItem(key) === "1"; } catch (_) {}
    const modoCarga = completada ? (opciones.modoCarga || "incremental") : "completa";
    try {
      const datos = await originalCargarDatosSharePoint({ ...opciones, modoCarga });
      if (!datos || window.dashboardAccess.graphError) {
        window.dashboardAccess.sourceError = "No se pudo consultar una fuente autorizada.";
        mostrarPanelAcceso("error", "Información no actualizada", "Una fuente autorizada no se pudo consultar. Se conserva la última lectura disponible; no utilizar como información actualizada.");
        return null;
      }
      // The original Graph reader and Excel adapters remain the source for
      // each dataset. Their verified/unavailable statuses are not overridden.
      if (window.dashboardAccess.permissions.servicios &&
          (datos.serviciosCapillasMensualesError || datos.serviciosParqueMensualesError)) {
        window.dashboardAccess.sourceError = "No se pudo consultar una lista de Operaciones.";
        mostrarPanelAcceso("error", "Servicios sin verificar", "No fue posible leer una lista de Operaciones. Se conserva la última lectura disponible.");
        return null;
      }
      cargasInicialesHomologadas.add(key);
      if (cuenta) { try { localStorage.setItem(key, "1"); } catch (_) {} }
      ocultarPanelAcceso();
      return datos;
    } catch (error) {
      window.dashboardAccess.sourceError = "No se pudo actualizar.";
      console.error("Error cargando las fuentes autorizadas del Dashboard:", error);
      mostrarPanelAcceso("error", "Información no actualizada", "No fue posible actualizar las fuentes autorizadas. Verifica la última lectura.");
      return null;
    }
  };
''' + s[b:]
    s=once(s, '    if (!window.dashboardAccess.graphError) ocultarPanelAcceso();', '    if (!window.dashboardAccess.graphError && !window.dashboardAccess.sourceError) ocultarPanelAcceso();')
    s=once(s, '    window.dashboardAccess.graphError = null;\n\n    limpiarDatosNoAutorizados();', '    window.dashboardAccess.graphError = null;\n    window.dashboardAccess.sourceError = null;\n\n    limpiarDatosNoAutorizados();')
    s=once(s,'    ocultarSelector(".servicios-dia-section", !access.servicios);','''    ocultarSelector(".servicios-dia-section", !access.servicios);
    ocultarSelector("#serviciosCalendarioDiarioSection", !access.servicios);
    ocultarSelector(".servicios-dia-detail-section", !access.servicios);''')
    s=once(s,'      servicios: "servicios",','''      servicios: "servicios",
      agendaCapillasOperaciones: "servicios",
      serviciosCapillasProgramados: "servicios",
      serviciosCapillasPendientes: "servicios",''')
    s=once(s,'''    Object.entries(dataPermissions).forEach(([dataKey, permission]) => {
      if (!access[permission]) window.state.datos[dataKey] = [];
    });''','''    Object.entries(dataPermissions).forEach(([dataKey, permission]) => {
      if (!access[permission]) window.state.datos[dataKey] = [];
    });
    if (!access.servicios) {
      window.state.datos.serviciosCapillasDirectosVerificados = false;
      window.state.datos.serviciosParqueDirectosVerificados = false;
      window.state.datos.serviciosCapillasDirectosActualizados = "";
      window.state.datos.serviciosParqueDirectosActualizados = "";
    }''')
    return s

if __name__ == "__main__":
    if len(sys.argv)!=5: raise SystemExit("Uso: patch-roles.py graph-origen roles-origen graph-destino roles-destino")
    g,r,gout,rout=map(Path,sys.argv[1:])
    gout.write_text(rewrite_reader(g.read_text()),encoding="utf-8")
    rout.write_text(rewrite_roles(r.read_text()),encoding="utf-8")
