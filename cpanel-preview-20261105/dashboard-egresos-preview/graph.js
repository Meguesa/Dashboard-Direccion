async function graphGet(endpoint) {
  const token = await obtenerAccessToken();

  const url = endpoint.startsWith("http")
    ? endpoint
    : `https://graph.microsoft.com/v1.0${endpoint}`;

  const response = await fetch(url, {
    method: "GET",
    headers: {
      Authorization: `Bearer ${token}`,
      Accept: "application/json",
      Prefer: "HonorNonIndexedQueriesWarningMayFailRandomly"
    }
  });

  if (!response.ok) {
    const errorText = await response.text();
    throw new Error(`Graph error ${response.status}: ${errorText}`);
  }

  return response.json();
}

async function probarConexionSharePoint() {
  try {
    setAuthStatus("Probando conexión con SharePoint...");

    const hostname = CONFIG.sharepoint.siteHostname;
    const sitePath = CONFIG.sharepoint.sitePath;

    const site = await graphGet(`/sites/${hostname}:${sitePath}`);

    console.log("Sitio SharePoint encontrado:", site);

    setText("sharePointStatus", `Conectado a SharePoint: ${site.displayName || site.name}`);
    setAuthStatus("Conexión con SharePoint correcta.");

    return site;
  } catch (error) {
    console.error("Error conectando con SharePoint:", error);

    setText("sharePointStatus", "Error al conectar con SharePoint. Revisa permisos o configuración.");
    setAuthStatus("Error al conectar con SharePoint.");
  }
}

async function obtenerListasSharePoint() {
  try {
    setAuthStatus("Obteniendo listas de SharePoint...");

    const hostname = CONFIG.sharepoint.siteHostname;
    const sitePath = CONFIG.sharepoint.sitePath;

    const site = await graphGet(`/sites/${hostname}:${sitePath}`);
    const siteId = site.id;

    const resultado = await graphGet(`/sites/${siteId}/lists`);

    console.log("Listas de SharePoint:", resultado.value);

    const listasBI = resultado.value
      .filter((lista) => lista.name && lista.name.startsWith("BI_"))
      .map((lista) => ({
        nombre: lista.name,
        id: lista.id,
        displayName: lista.displayName
      }));

    console.table(listasBI);

    setText(
      "sharePointStatus",
      `Listas BI encontradas: ${listasBI.map((l) => l.nombre).join(", ")}`
    );

    setAuthStatus("Listas de SharePoint obtenidas correctamente.");

    return listasBI;
  } catch (error) {
    console.error("Error obteniendo listas:", error);

    setText(
      "sharePointStatus",
      "Error al obtener listas de SharePoint. Revisa la consola del navegador."
    );

    setAuthStatus("Error al obtener listas de SharePoint.");
  }
}

let graphSiteIdCache = null;

async function obtenerSiteIdSharePoint() {
  if (graphSiteIdCache) {
    return graphSiteIdCache;
  }

  const hostname = CONFIG.sharepoint.siteHostname;
  const sitePath = CONFIG.sharepoint.sitePath;
  const site = await graphGet(`/sites/${hostname}:${sitePath}`);

  graphSiteIdCache = site.id;
  return graphSiteIdCache;
}

async function obtenerItemsLista(listId, top = 5000, opciones = {}) {
  const siteId = await obtenerSiteIdSharePoint();

  let endpoint =
    `/sites/${siteId}/lists/${listId}/items?$expand=fields&$top=${top}`;

  if (opciones.filtro) {
    endpoint += `&$filter=${encodeURIComponent(opciones.filtro)}`;
  }

  const items = [];
  let pagina = 1;

  while (endpoint) {
    const resultado = await graphGet(endpoint);
    const paginaItems = resultado.value || [];

    items.push(...paginaItems);

    console.log(
      `Lista ${listId} - página ${pagina}: ${paginaItems.length} registros`
    );

    endpoint = resultado["@odata.nextLink"] || null;
    pagina += 1;
  }

  console.log(`Lista ${listId} - total leído: ${items.length} registros`);

  return items;
}

function obtenerMesesRecargaReciente() {
  const hoy = new Date();
  const mesActual = crearClaveMesDesdeFecha(hoy);
  const fechaMesAnterior = new Date(hoy.getFullYear(), hoy.getMonth() - 1, 1);
  const mesAnterior = crearClaveMesDesdeFecha(fechaMesAnterior);

  return Array.from(new Set([mesActual, mesAnterior]));
}

function crearClaveMesDesdeFecha(fecha) {
  const anio = fecha.getFullYear();
  const mes = String(fecha.getMonth() + 1).padStart(2, "0");

  return `${anio}-${mes}`;
}

function crearFiltroMesesSharePoint(meses, opciones = {}) {
  const incluirNombreMes = Boolean(opciones.incluirNombreMes);
  const valoresFiltro = [];

  (meses || []).forEach((mes) => {
    const claveMes = limpiarTexto(mes);

    if (!claveMes) {
      return;
    }

    valoresFiltro.push(claveMes);

    if (incluirNombreMes) {
      const nombreMes = obtenerNombreMesDesdeClaveGraph(claveMes);

      if (nombreMes) {
        valoresFiltro.push(nombreMes);
      }
    }
  });

  const valoresUnicos = Array.from(new Set(valoresFiltro));

  if (!valoresUnicos.length) {
    return "";
  }

  return valoresUnicos
    .map((valor) => `fields/Mes eq '${valor.replace(/'/g, "''")}'`)
    .join(" or ");
}

function obtenerNombreMesDesdeClaveGraph(claveMes) {
  const mapaMeses = {
    "01": "ENERO",
    "02": "FEBRERO",
    "03": "MARZO",
    "04": "ABRIL",
    "05": "MAYO",
    "06": "JUNIO",
    "07": "JULIO",
    "08": "AGOSTO",
    "09": "SEPTIEMBRE",
    "10": "OCTUBRE",
    "11": "NOVIEMBRE",
    "12": "DICIEMBRE"
  };

  const partes = limpiarTexto(claveMes).split("-");
  const numeroMes = partes.length >= 2 ? partes[1] : "";

  return mapaMeses[numeroMes] || "";
}

async function obtenerIngresosExcel() {
  setAuthStatus("Leyendo cachés validadas de Excel...");
  const rows = await cargarIngresosExcelHistorico();
  setText("sharePointStatus", `Ingresos desde Excel: ${rows.length} movimientos validados`);
  return rows;
}

function limpiarTexto(valor) {
  if (valor === null || valor === undefined) {
    return "";
  }

  return String(valor).trim();
}

function convertirNumero(valor) {
  if (valor === null || valor === undefined || valor === "") {
    return 0;
  }

  if (typeof valor === "number") {
    return valor;
  }

  const texto = String(valor)
    .replace(/[$,]/g, "")
    .trim();

  const numero = Number(texto);

  return Number.isFinite(numero) ? numero : 0;
}

function convertirBooleano(valor) {
  if (valor === true) {
    return true;
  }

  if (valor === false) {
    return false;
  }

  const texto = limpiarTexto(valor).toUpperCase();

  if (!texto) {
    return true;
  }

  return texto === "SI" ||
    texto === "SÍ" ||
    texto === "TRUE" ||
    texto === "YES" ||
    texto === "1";
}

function obtenerCampoSharePoint(fields, nombres) {
  for (const nombre of nombres) {
    if (
      fields &&
      fields[nombre] !== undefined &&
      fields[nombre] !== null &&
      String(fields[nombre]).trim() !== ""
    ) {
      return fields[nombre];
    }
  }

  return "";
}

function obtenerUrlCampoSharePoint(valor) {
  if (!valor) {
    return "";
  }

  if (typeof valor === "string") {
    return valor;
  }

  if (typeof valor === "object") {
    return valor.Url || valor.url || valor.href || "";
  }

  return "";
}

async function cargarDatosSharePoint(opciones = {}) {
  // JJP_LECTURA_HOMOLOGADA_PERFILES_V1: a single reader, existing profile.
  const access = window.dashboardAccess?.permissions || {};
  const perfil = window.dashboardAccess?.role;
  if (!perfil) throw new Error("Dashboard sin perfil autorizado");
  try {
    setAuthStatus("Actualizando datos desde SharePoint...");

    if (perfil === "Direccion") await probarConexionSharePoint();

    const listas = perfil === "Direccion" ? await obtenerListasSharePoint() : [];

    const modoCarga = opciones.modoCarga || "incremental";
    const mesesRecargados = modoCarga === "completa"
      ? []
      : obtenerMesesRecargaReciente();

    const usarFiltroMeses = mesesRecargados.length > 0;

    console.log("Modo carga dashboard:", modoCarga);
    console.log("Meses a recargar:", mesesRecargados);

    const ingresos = access.ingresos === true ? (await obtenerIngresosExcel(usarFiltroMeses ? mesesRecargados : [])) : [];
    const egresos = access.egresos === true ? (await obtenerEgresosExcel(usarFiltroMeses ? mesesRecargados : [])) : [];
    const ventas = access.ventas === true ? (await obtenerVentasSharePoint(usarFiltroMeses ? mesesRecargados : [])) : [];
    // En aperturas con cache no necesitamos volver a descargar toda la
    // informacion historica de Marketing. La fotografia almacenada se conserva
    // localmente y una carga manual/completa puede reconstruirla cuando se requiera.
    const marketing = access.marketing === true ? (await obtenerMarketingSharePoint()) : [];
    const marketingMedios = access.marketingMedios === true ? (await obtenerMarketingMediosSharePoint()) : [];
    const marketingRedes = access.marketingRedes === true ? (await obtenerMarketingRedesSharePoint()) : [];
    const servicios = access.servicios === true ? (await obtenerServiciosSharePoint(usarFiltroMeses ? mesesRecargados : [])) : [];
    const [agendaCapillasOperaciones, eventosParque] = access.servicios === true ? (await Promise.all([
      obtenerAgendaCapillasOperacionesSeguro(),
      obtenerEventosParqueOperacionesSeguro()
    ])) : [{servicios: [], serviciosMensuales: [], error: "Sección no autorizada"}, {servicios: [], error: "Sección no autorizada"}];
    const mesesMetaRecientes = usarFiltroMeses ? mesesRecargados : obtenerMesesRecargaReciente();
    const metasCobranza = access.metasCobranza === true ? (await obtenerMetasCobranzaExcel(mesesMetaRecientes)) : [];
    const metasVentas = access.metasVentas === true ? (await obtenerMetasVentasSharePoint(usarFiltroMeses ? mesesRecargados : [])) : [];
    const alertas = access.alertas === true ? (await obtenerAlertasSharePoint(usarFiltroMeses ? mesesRecargados : [])) : [];
    const parquePropiedades = access.parquePropiedades === true ? (modoCarga === "completa"
      ? await obtenerParquePropiedadesSharePoint()
      : []) : [];

    const datos = {
      listas,
      ingresos,
      egresos,
      ventas,
      servicios,
      agendaCapillasOperaciones: agendaCapillasOperaciones.servicios,
      agendaCapillasError: agendaCapillasOperaciones.error,
      serviciosCapillasMensuales: agendaCapillasOperaciones.serviciosMensuales,
      serviciosCapillasMensualesError: agendaCapillasOperaciones.error,
      serviciosParqueMensuales: eventosParque.servicios,
      serviciosParqueMensualesError: eventosParque.error,
      marketing,
      marketingMedios,
      marketingRedes,
      metasCobranza,
      metasVentas,
      alertas,
      parquePropiedades,
      mesesRecargados,
      modoCarga
    };

    console.log("Datos cargados desde SharePoint:", datos);

    setText(
      "sharePointStatus",
      `Datos actualizados. Ingresos: ${ingresos.length}, Egresos: ${egresos.length}, Ventas: ${ventas.length}, Marketing: ${marketing.length}, Servicios: ${servicios.length}, Metas cobranza: ${metasCobranza.length}, Metas ventas: ${metasVentas.length}, Alertas: ${alertas.length}, Propiedades parque: ${parquePropiedades.length}.`
    );

    setAuthStatus("Datos actualizados correctamente.");

    return datos;
  } catch (error) {
    console.error("Error cargando datos desde SharePoint:", error);

    setText(
      "sharePointStatus",
      "Error al actualizar datos desde SharePoint. Revisa la consola."
    );

    setAuthStatus("Error al actualizar datos.");
    return null;
  }
}

async function obtenerEgresosExcel() { return await cargarEgresosExcel(); }

async function obtenerVentasSharePoint(mesesFiltro = []) {
  try {
    setAuthStatus("Leyendo BI_Ventas desde SharePoint...");

    const listId = CONFIG.sharepoint.lists.ventas.listId;

    if (!listId) {
      throw new Error("No está configurado el listId de BI_Ventas.");
    }

    const filtroMeses = crearFiltroMesesSharePoint(mesesFiltro, {
      incluirNombreMes: true
    });
    const items = await obtenerItemsLista(listId, 5000, {
      filtro: filtroMeses
    });

    const ventas = items.map((item) => {
      const f = item.fields || {};

      return {
        id: item.id,
        fecha: limpiarTexto(f.Fecha),
        mes: limpiarTexto(f.Mes),
        asesor: limpiarTexto(f.Asesor),
        semana: limpiarTexto(f.Semana),
        sucursal: limpiarTexto(f.Sucursal),
        montoVenta: convertirNumero(f.Monto_Venta),
        serviciosAf: convertirNumero(f.Servicios_AF),
        serviciosCh: convertirNumero(f.Servicios_CH),
        tsTsc: convertirNumero(f.TS_TSC),
        propiedades: convertirNumero(f.Propiedades),
        nichos: convertirNumero(f.Nichos),
        totalUnidades: convertirNumero(f.Total_Unidades),
        metaMensual: convertirNumero(f.Meta_Mensual || f.Meta_x005f_Mensual || f.MetaMensual),
        tipoRegistro: limpiarTexto(f.Tipo_Registro),
        fuente: limpiarTexto(f.Fuente),
        hojaOrigen: limpiarTexto(f.Hoja_Origen),
        numeroContrato: limpiarTexto(f.Numero_Contrato),
        referencia: limpiarTexto(f.Referencia),
        cliente: limpiarTexto(f.Cliente),
        nombre: limpiarTexto(f.Nombre),
        apellidoPaterno: limpiarTexto(f.Apellido_Paterno),
        apellidoMaterno: limpiarTexto(f.Apellido_Materno),
        tipoServicio: limpiarTexto(f.Tipo_Servicio),
        total: convertirNumero(f.Total),
        fechaContrato: limpiarTexto(f.Fecha_Contrato),
        mensualidad: convertirNumero(f.Mensualidad),
        tipoContrato: limpiarTexto(f.Tipo_Contrato)
      };
    });

    console.log("BI_Ventas leídas:", ventas);
    console.table(ventas.slice(0, 20));

    return ventas;
  } catch (error) {
    console.error("Error leyendo BI_Ventas:", error);
    setAuthStatus("Error al leer BI_Ventas.");
    return [];
  }
}

async function obtenerServiciosSharePoint(mesesFiltro = []) {
  try {
    setAuthStatus("Leyendo BI_Servicios desde SharePoint...");

    const listId = CONFIG.sharepoint.lists.servicios.listId;

    if (!listId) {
      throw new Error("No está configurado el listId de BI_Servicios.");
    }

    const filtroMeses = crearFiltroMesesSharePoint(mesesFiltro);
    const items = await obtenerItemsLista(listId, 5000, {
      filtro: filtroMeses
    });

    const servicios = items.map((item) => {
      const f = item.fields || {};

      return {
        id: item.id,
      
        numeroServicio: limpiarTexto(obtenerCampoSharePoint(f, [
          "Numero_Servicio",
          "Numero_x005f_Servicio",
          "NumeroServicio",
          "Numero_x0020_Servicio"
        ])),
      
        numeroReferencia: limpiarTexto(obtenerCampoSharePoint(f, [
          "Numero_Referencia",
          "Numero_x005f_Referencia",
          "NumeroReferencia",
          "Numero_x0020_de_x0020_Referencia",
          "Numero_x0020_Referencia"
        ])),
      
        mes: limpiarTexto(obtenerCampoSharePoint(f, [
          "Mes"
        ])),
      
        fechaServicio: limpiarTexto(obtenerCampoSharePoint(f, [
          "Fecha_Servicio",
          "Fecha_x005f_Servicio",
          "FechaServicio",
          "Fecha_x0020_Servicio"
        ])),
      
        fechaFin: limpiarTexto(obtenerCampoSharePoint(f, [
          "Fecha_Fin",
          "Fecha_x005f_Fin",
          "FechaFin",
          "Fecha_x0020_Fin"
        ])),
      
        fechaCreacionOrigen: limpiarTexto(obtenerCampoSharePoint(f, [
          "Fecha_Creacion_Origen",
          "Fecha_x005f_Creacion_x005f_Origen",
          "FechaCreacionOrigen",
          "Fecha_x0020_Creacion_x0020_Origen"
        ])),

        fechaCreacionOriginal: limpiarTexto(obtenerCampoSharePoint(f, [
          "Fecha_Creacion_Original",
          "Fecha_x005f_Creacion_x005f_Original",
          "FechaCreacionOriginal",
          "Fecha_x0020_Creacion_x0020_Original"
        ])),

        titular: limpiarTexto(obtenerCampoSharePoint(f, [
          "Titular"
        ])),
      
        finado: limpiarTexto(obtenerCampoSharePoint(f, [
          "Finado"
        ])),
      
        previsionUsoInmediato: limpiarTexto(obtenerCampoSharePoint(f, [
          "Prevision_Uso_Inmediato",
          "Prevision_x005f_Uso_x005f_Inmediato",
          "PrevisionUsoInmediato",
          "Previsi_x00f3_n_x005f_Uso_x005f_Inmediato"
        ])),
      
        sucursal: limpiarTexto(obtenerCampoSharePoint(f, [
          "Sucursal"
        ])),
      
        origen: limpiarTexto(obtenerCampoSharePoint(f, [
          "Origen"
        ])),
      
        tipoOrigen: limpiarTexto(obtenerCampoSharePoint(f, [
          "Tipo_Origen",
          "Tipo_x005f_Origen",
          "TipoOrigen",
          "Tipo_x0020_Origen"
        ])),
      
        ubicacionServicio: limpiarTexto(obtenerCampoSharePoint(f, [
          "Ubicacion_Servicio",
          "Ubicacion_x005f_Servicio",
          "UbicacionServicio",
          "Ubicaci_x00f3_n_x005f_Servicio",
          "Ubicaci_x00f3_n_Servicio"
        ])),
      
        sala: limpiarTexto(obtenerCampoSharePoint(f, [
          "Sala"
        ])),
      
        tipoServicio: limpiarTexto(obtenerCampoSharePoint(f, [
          "Tipo_Servicio",
          "Tipo_x005f_Servicio",
          "TipoServicio",
          "Tipo_x0020_Servicio"
        ])),
      
        serviciosParque: limpiarTexto(obtenerCampoSharePoint(f, [
          "Servicios_Parque",
          "Servicios_x005f_Parque",
          "ServiciosParque",
          "Servicio_Parque",
          "Servicio_x005f_Parque"
        ])),
      
        loteNicho: limpiarTexto(obtenerCampoSharePoint(f, [
          "Lote_Nicho",
          "Lote_x005f_Nicho",
          "LoteNicho",
          "NumLote_Nicho",
          "NumLote_x005f_Nicho",
          "NumLoteNicho"
        ])),
      
        seccion: limpiarTexto(obtenerCampoSharePoint(f, [
          "Seccion",
          "Sección"
        ])),
      
        manzana: limpiarTexto(obtenerCampoSharePoint(f, [
          "Manzana"
        ])),
      
        numLoteNicho: limpiarTexto(obtenerCampoSharePoint(f, [
          "NumLote_Nicho",
          "NumLote_x005f_Nicho",
          "NumLoteNicho"
        ])),
      
        estatus: limpiarTexto(obtenerCampoSharePoint(f, [
          "Estatus"
        ])),
      
        referenciaContrato: limpiarTexto(obtenerCampoSharePoint(f, [
          "Referencia_Contrato",
          "Referencia_x005f_Contrato",
          "ReferenciaContrato"
        ])),
      
        responsable: limpiarTexto(obtenerCampoSharePoint(f, [
          "Responsable"
        ])),
      
        fuente: limpiarTexto(obtenerCampoSharePoint(f, [
          "Fuente"
        ])),
      
        asesor: limpiarTexto(obtenerCampoSharePoint(f, [
          "Asesor"
        ])),
      
        embalsamador: limpiarTexto(obtenerCampoSharePoint(f, [
          "Embalsamador"
        ])),
      
        estatusLiquidacion: limpiarTexto(obtenerCampoSharePoint(f, [
          "Estatus_Liquidacion",
          "Estatus_x005f_Liquidacion",
          "EstatusLiquidacion"
        ])),
      
        precioVenta: convertirNumero(obtenerCampoSharePoint(f, [
          "Precio_Venta",
          "Precio_x005f_Venta",
          "PrecioVenta"
        ])),
      
        precioTotalServicio: convertirNumero(obtenerCampoSharePoint(f, [
          "Precio_Total_Servicio",
          "Precio_x005f_Total_x005f_Servicio",
          "PrecioTotalServicio"
        ])),
      
        tellmebyeEstatus: limpiarTexto(obtenerCampoSharePoint(f, [
          "TellmebyeEstatus"
        ])),
      
        placaEstatus: limpiarTexto(obtenerCampoSharePoint(f, [
          "PlacaEstatus"
        ])),
      
        observaciones: limpiarTexto(obtenerCampoSharePoint(f, [
          "Observaciones"
        ]))
      };
    });

    console.log("BI_Servicios leídos:", servicios);
    console.table(servicios.slice(0, 20));

    console.table(
      servicios
        .filter((item) => item.tipoOrigen === "Capillas" || item.tipoOrigen === "Parque")
        .slice(0, 30)
        .map((item) => ({
          mes: item.mes,
          tipoOrigen: item.tipoOrigen,
          finado: item.finado,
          fechaServicio: item.fechaServicio,
          fechaFin: item.fechaFin,
          ubicacionServicio: item.ubicacionServicio,
          sala: item.sala,
          tipoServicio: item.tipoServicio,
          loteNicho: item.loteNicho
        }))
    );
    
    return servicios;
  } catch (error) {
    console.error("Error leyendo BI_Servicios:", error);
    setAuthStatus("Error al leer BI_Servicios.");
    return [];
  }
}

async function obtenerAlertasSharePoint(mesesFiltro = []) {
  try {
    setAuthStatus("Leyendo BI_Alertas desde SharePoint...");

    const listId = CONFIG.sharepoint.lists.alertas.listId;

    if (!listId) {
      throw new Error("No está configurado el listId de BI_Alertas.");
    }

    const filtroMeses = crearFiltroMesesSharePoint(mesesFiltro);
    const items = await obtenerItemsLista(listId, 5000, {
      filtro: filtroMeses
    });

    const alertas = items.map((item) => {
      const f = item.fields || {};

      return {
        id: item.id,

        titulo: limpiarTexto(obtenerCampoSharePoint(f, [
          "Title"
        ])),

        modulo: limpiarTexto(obtenerCampoSharePoint(f, [
          "Modulo",
          "M_x00f3_dulo"
        ])),

        prioridad: limpiarTexto(obtenerCampoSharePoint(f, [
          "Prioridad"
        ])),

        tipoAlerta: limpiarTexto(obtenerCampoSharePoint(f, [
          "Tipo_Alerta",
          "Tipo_x005f_Alerta",
          "TipoAlerta",
          "Tipo_x0020_Alerta"
        ])),

        mensaje: limpiarTexto(obtenerCampoSharePoint(f, [
          "Mensaje"
        ])),

        mes: limpiarTexto(obtenerCampoSharePoint(f, [
          "Mes"
        ])),

        fechaDeteccion: limpiarTexto(obtenerCampoSharePoint(f, [
          "Fecha_Deteccion",
          "Fecha_x005f_Deteccion",
          "FechaDeteccion",
          "Fecha_x0020_Deteccion"
        ])),

        responsable: limpiarTexto(obtenerCampoSharePoint(f, [
          "Responsable"
        ])),

        estatus: limpiarTexto(obtenerCampoSharePoint(f, [
          "Estatus",
          "Status"
        ])),

        valorActual: convertirNumero(obtenerCampoSharePoint(f, [
          "Valor_Actual",
          "Valor_x005f_Actual",
          "ValorActual",
          "Valor_x0020_Actual"
        ])),

        valorReferencia: convertirNumero(obtenerCampoSharePoint(f, [
          "Valor_Referencia",
          "Valor_x005f_Referencia",
          "ValorReferencia",
          "Valor_x0020_Referencia"
        ])),

        porcentaje: convertirNumero(obtenerCampoSharePoint(f, [
          "Porcentaje"
        ])),

        fuente: limpiarTexto(obtenerCampoSharePoint(f, [
          "Fuente"
        ])),

        linkDashboard: obtenerUrlCampoSharePoint(obtenerCampoSharePoint(f, [
          "Link_Dashboard",
          "Link_x005f_Dashboard",
          "LinkDashboard",
          "Link_x0020_Dashboard"
        ]))
      };
    });

    console.log("BI_Alertas leídas:", alertas);
    console.table(alertas);

    return alertas;
  } catch (error) {
    console.error("Error leyendo BI_Alertas:", error);

    setText(
      "sharePointStatus",
      "Error al leer BI_Alertas. Revisa la consola del navegador."
    );

    setAuthStatus("Error al leer BI_Alertas.");
    return [];
  }
}

async function obtenerMetasVentasSharePoint(mesesFiltro = []) {
  try {
    setAuthStatus("Leyendo BI_Metas_Ventas desde SharePoint...");

    const listId = CONFIG.sharepoint.lists.metasVentas.listId;

    if (!listId) {
      throw new Error("No está configurado el listId de BI_Metas_Ventas.");
    }

    const filtroMeses = crearFiltroMesesSharePoint(mesesFiltro);
    const items = await obtenerItemsLista(listId, 5000, {
      filtro: filtroMeses
    });

    const metasVentas = items.map((item) => {
      const f = item.fields || {};

      return {
        id: item.id,

        title: limpiarTexto(obtenerCampoSharePoint(f, [
          "Title"
        ])),

        anio: limpiarTexto(obtenerCampoSharePoint(f, [
          "Anio",
          "A_x00f1_o",
          "Ano"
        ])),

        mes: limpiarTexto(obtenerCampoSharePoint(f, [
          "Mes"
        ])),

        nombreMes: limpiarTexto(obtenerCampoSharePoint(f, [
          "Nombre_Mes",
          "Nombre_x005f_Mes",
          "NombreMes",
          "Nombre_x0020_Mes"
        ])),

        metaVentaTotal: convertirNumero(obtenerCampoSharePoint(f, [
          "Meta_Venta_Total",
          "Meta_x005f_Venta_x005f_Total",
          "MetaVentaTotal",
          "Meta_x0020_Venta_x0020_Total"
        ])),

        metaPrevision: convertirNumero(obtenerCampoSharePoint(f, [
          "Meta_Prevision",
          "Meta_x005f_Prevision",
          "MetaPrevision",
          "Meta_x0020_Prevision"
        ])),

        metaUsoInmediato: convertirNumero(obtenerCampoSharePoint(f, [
          "Meta_Uso_Inmediato",
          "Meta_x005f_Uso_x005f_Inmediato",
          "MetaUsoInmediato",
          "Meta_x0020_Uso_x0020_Inmediato"
        ])),

        metaUsoInmediatoCapillas: convertirNumero(obtenerCampoSharePoint(f, [
          "Meta_Uso_Inmediato",
          "Meta_x005f_Uso_x005f_Inmediato",
          "MetaUsoInmediato",
          "Meta_x0020_Uso_x0020_Inmediato",
          "Meta_Uso_Inmediato_Capillas",
          "Meta_x005f_Uso_x005f_Inmediato_x005f_Capillas",
          "MetaUsoInmediatoCapillas",
          "Meta_x0020_Uso_x0020_Inmediato_x0020_Capillas"
        ])),

        activo: convertirBooleano(obtenerCampoSharePoint(f, [
          "Activo"
        ])),

        fuente: limpiarTexto(obtenerCampoSharePoint(f, [
          "Fuente"
        ]))
      };
    });

    console.log("BI_Metas_Ventas leídas:", metasVentas);
    console.table(metasVentas);

    return metasVentas;
  } catch (error) {
    console.error("Error leyendo BI_Metas_Ventas:", error);

    setText(
      "sharePointStatus",
      "Error al leer BI_Metas_Ventas. Revisa la consola del navegador."
    );

    setAuthStatus("Error al leer BI_Metas_Ventas.");
    return [];
  }
}

async function obtenerParquePropiedadesSharePoint() {
  try {
    setAuthStatus("Leyendo BI_Parque_Propiedades desde SharePoint...");

    const listId = CONFIG.sharepoint.lists.parquePropiedades.listId;

    if (!listId) {
      throw new Error("No está configurado el listId de BI_Parque_Propiedades.");
    }

    const items = await obtenerItemsLista(listId, 5000);

    const parquePropiedades = items.map((item) => {
      const f = item.fields || {};

      return {
        id: item.id,

        title: limpiarTexto(obtenerCampoSharePoint(f, [
          "Title"
        ])),

        tipoPropiedad: limpiarTexto(obtenerCampoSharePoint(f, [
          "Tipo_Propiedad",
          "Tipo_x005f_Propiedad",
          "TipoPropiedad"
        ])),

        categoria: limpiarTexto(obtenerCampoSharePoint(f, [
          "Categoria",
          "Categor_x00ed_a"
        ])),
        

        numeroConstruido: convertirNumero(obtenerCampoSharePoint(f, [
          "Numero_Construido",
          "Numero_x005f_Construido",
          "NumeroConstruido"
        ])),


        numeroNoConstruido: convertirNumero(obtenerCampoSharePoint(f, [
          "Numero_No_Construido",
          "Numero_x005f_No_x005f_Construido",
          "NumeroNoConstruido"
        ])),

        
        numeroProyectado: convertirNumero(obtenerCampoSharePoint(f, [
          "Numero_Proyectado",
          "Numero_x005f_Proyectado",
          "NumeroProyectado"
        ])),


        numeroVendido: convertirNumero(obtenerCampoSharePoint(f, [
          "Numero_Vendido",
          "Numero_x005f_Vendido",
          "NumeroVendido"
        ])),

        numeroUsado: convertirNumero(obtenerCampoSharePoint(f, [
          "Numero_Usado",
          "Numero_x005f_Usado",
          "NumeroUsado"
        ])),

        numeroDisponible: convertirNumero(obtenerCampoSharePoint(f, [
          "Numero_Disponible",
          "Numero_x005f_Disponible",
          "NumeroDisponible"
        ])),


        numeroSeparado: convertirNumero(obtenerCampoSharePoint(f, [
          "Numero_Separado",
          "Numero_x005f_Separado",
          "NumeroSeparado"
        ])),

        numeroSuspendido: convertirNumero(obtenerCampoSharePoint(f, [
          "Numero_Suspendido",
          "Numero_x005f_Suspendido",
          "NumeroSuspendido"
        ])),

        
        porcentajeVendido: convertirNumero(obtenerCampoSharePoint(f, [
          "Porcentaje_Vendido",
          "Porcentaje_x005f_Vendido",
          "PorcentajeVendido"
        ])),

        porcentajeUsado: convertirNumero(obtenerCampoSharePoint(f, [
          "Porcentaje_Usado",
          "Porcentaje_x005f_Usado",
          "PorcentajeUsado"
        ])),

        fuente: limpiarTexto(obtenerCampoSharePoint(f, [
          "Fuente"
        ])),

        fechaActualizacion: limpiarTexto(obtenerCampoSharePoint(f, [
          "Fecha_Actualizacion",
          "Fecha_x005f_Actualizacion",
          "FechaActualizacion"
        ]))
      };
    });

    console.log("BI_Parque_Propiedades leído:", parquePropiedades);
    console.table(parquePropiedades);

    return parquePropiedades;
  } catch (error) {
    console.error("Error leyendo BI_Parque_Propiedades:", error);
    setAuthStatus("Error al leer BI_Parque_Propiedades.");
    return [];
  }
}

async function obtenerMarketingSharePoint() {
  try {
    setAuthStatus("Leyendo BI_Marketing desde SharePoint...");

    const listId = CONFIG.sharepoint.lists.marketing.listId;

    if (!listId) {
      throw new Error(
        "No está configurado el listId de BI_Marketing."
      );
    }

    /*
      Marketing se lee completo:
      únicamente contiene 12 registros anuales.
    */
    const items = await obtenerItemsLista(listId, 5000);

    const marketing = items.map((item) => {
      const f = item.fields || {};

      /*
        Se incluyen tanto los nombres internos normales
        como field_1, field_2, etc., por si SharePoint
        asignó nombres internos genéricos.
      */
      const anio = convertirNumero(
        obtenerCampoSharePoint(f, [
          "Anio",
          "A_x00f1_o",
          "Ano",
          "field_1"
        ])
      );

      const mesOriginal = limpiarTexto(
        obtenerCampoSharePoint(f, [
          "Mes",
          "field_2"
        ])
      );

      const nombreMes = limpiarTexto(
        obtenerCampoSharePoint(f, [
          "Nombre_Mes",
          "Nombre_x005f_Mes",
          "NombreMes",
          "Nombre_x0020_Mes",
          "field_3"
        ])
      );

      return {
        id: item.id,

        title: limpiarTexto(
          obtenerCampoSharePoint(f, [
            "Title"
          ])
        ),

        anio,

        /*
          Convierte:
          Anio = 2026
          Mes = 6

          en:
          mes = "2026-06"
        */
        mes: crearClaveMesMarketing(
          anio,
          mesOriginal,
          nombreMes
        ),

        nombreMes,

        leadsGenerados: convertirNumero(
          obtenerCampoSharePoint(f, [
            "Leads_Generados",
            "Leads_x005f_Generados",
            "LeadsGenerados",
            "field_4"
          ])
        ),

        leadsEfectivos: convertirNumero(
          obtenerCampoSharePoint(f, [
            "Leads_Efectivos",
            "Leads_x005f_Efectivos",
            "LeadsEfectivos",
            "field_5"
          ])
        ),

        conversionLeads: convertirNumero(
          obtenerCampoSharePoint(f, [
            "Conversion_Leads",
            "Conversion_x005f_Leads",
            "ConversionLeads",
            "field_6"
          ])
        ),

        numeroVentas: convertirNumero(
          obtenerCampoSharePoint(f, [
            "Numero_Ventas",
            "Numero_x005f_Ventas",
            "NumeroVentas",
            "N_x00fa_mero_Ventas",
            "field_7"
          ])
        ),

        ventaTotalDigital: convertirNumero(
          obtenerCampoSharePoint(f, [
            "Venta_Total_Digital",
            "Venta_x005f_Total_x005f_Digital",
            "VentaTotalDigital",
            "field_8"
          ])
        ),

        inversionTotalDigital: convertirNumero(
          obtenerCampoSharePoint(f, [
            "Inversion_Total_Digital",
            "Inversion_x005f_Total_x005f_Digital",
            "InversionTotalDigital",
            "Inversi_x00f3_n_Total_Digital",
            "field_9"
          ])
        ),

        costoPorLead: convertirNumero(
          obtenerCampoSharePoint(f, [
            "Costo_Por_Lead",
            "Costo_x005f_Por_x005f_Lead",
            "CostoPorLead",
            "field_10"
          ])
        ),

        costoPorVenta: convertirNumero(
          obtenerCampoSharePoint(f, [
            "Costo_Por_Venta",
            "Costo_x005f_Por_x005f_Venta",
            "CostoPorVenta",
            "field_11"
          ])
        ),

        roi: convertirNumero(
          obtenerCampoSharePoint(f, [
            "ROI",
            "field_12"
          ])
        ),

        fuente: limpiarTexto(
          obtenerCampoSharePoint(f, [
            "Fuente",
            "field_13"
          ])
        ),

        claveRegistro: limpiarTexto(
          obtenerCampoSharePoint(f, [
            "Clave_Registro",
            "Clave_x005f_Registro",
            "ClaveRegistro",
            "field_14"
          ])
        ),

        fechaCarga: limpiarTexto(
          obtenerCampoSharePoint(f, [
            "Fecha_Carga",
            "Fecha_x005f_Carga",
            "FechaCarga",
            "field_15"
          ])
        ),

        fechaActualizacion: limpiarTexto(
          obtenerCampoSharePoint(f, [
            "Fecha_Actualizacion",
            "Fecha_x005f_Actualizacion",
            "FechaActualizacion",
            "field_16"
          ])
        )
      };
    });

    console.log(
      "BI_Marketing leído:",
      marketing
    );

    console.table(marketing);

    return marketing;
  } catch (error) {
    console.error(
      "Error leyendo BI_Marketing:",
      error
    );

    setText(
      "sharePointStatus",
      "Error al leer BI_Marketing. Revisa la consola del navegador."
    );

    setAuthStatus(
      "Error al leer BI_Marketing."
    );

    return [];
  }
}

async function obtenerMarketingMediosSharePoint() {
  try {
    setAuthStatus("Leyendo BI_Marketing_Medios desde SharePoint...");

    const configuracionLista = CONFIG.sharepoint.lists.marketingMedios;
    const listId = configuracionLista?.listId;

    if (!listId) {
      throw new Error(
        "No está configurado el listId de BI_Marketing_Medios."
      );
    }

    const items = await obtenerItemsLista(listId, 5000);

    const marketingMedios = items.map((item) => {
      const f = item.fields || {};

      /*
        Nombres internos reales de SharePoint:

        field_1  = Anio
        field_2  = Mes
        field_3  = Nombre_Mes
        field_4  = Medio
        field_5  = Leads_Generados
        field_6  = Leads_Efectivos
        field_7  = Conversion_Leads
        field_8  = Numero_Ventas
        field_9  = Venta_Total_Digital
        field_10 = Inversion_Total_Digital
        field_11 = Costo_Por_Lead
        field_12 = Costo_Por_Venta
        field_13 = ROI
        field_14 = Fuente
        field_15 = Clave_Registro
        field_16 = Fecha_Carga
        field_17 = Fecha_Actualizacion
      */

      const anio = convertirNumero(f.field_1);
      const mesOriginal = limpiarTexto(f.field_2);
      const nombreMes = limpiarTexto(f.field_3);

      return {
        id: item.id,

        title: limpiarTexto(f.Title),

        anio,

        mes: crearClaveMesMarketing(
          anio,
          mesOriginal,
          nombreMes
        ),

        nombreMes,

        medio: limpiarTexto(f.field_4),

        leadsGenerados: convertirNumero(f.field_5),

        leadsEfectivos: convertirNumero(f.field_6),

        conversionLeads: convertirNumero(f.field_7),

        numeroVentas: convertirNumero(f.field_8),

        ventaTotalDigital: convertirNumero(f.field_9),

        inversionTotalDigital: convertirNumero(f.field_10),

        costoPorLead: convertirNumero(f.field_11),

        costoPorVenta: convertirNumero(f.field_12),

        roi: convertirNumero(f.field_13),

        fuente: limpiarTexto(f.field_14),

        claveRegistro: limpiarTexto(f.field_15),

        fechaCarga: limpiarTexto(f.field_16),

        fechaActualizacion: limpiarTexto(f.field_17)
      };
    });

    console.log(
      "BI_Marketing_Medios leído:",
      marketingMedios
    );

    console.table(marketingMedios);

    return marketingMedios;
  } catch (error) {
    console.error(
      "Error leyendo BI_Marketing_Medios:",
      error
    );

    setAuthStatus(
      "Error al leer BI_Marketing_Medios."
    );

    return [];
  }
}

async function obtenerMarketingRedesSharePoint() {
  try {
    setAuthStatus("Leyendo BI_Marketing_Redes desde SharePoint...");

    const configuracionLista = CONFIG.sharepoint.lists.marketingRedes;
    const listId = configuracionLista?.listId;

    if (!listId) {
      throw new Error(
        "No está configurado el listId de BI_Marketing_Redes."
      );
    }

    const items = await obtenerItemsLista(listId, 5000);

    const marketingRedes = items.map((item) => {
      const f = item.fields || {};

      /*
        Nombres internos reales de SharePoint:

        field_1  = Anio
        field_2  = Mes
        field_3  = Nombre_Mes
        field_4  = Red
        field_5  = Alcance_Total
        field_6  = Interacciones
        field_7  = Seguidores_Ganados
        field_8  = Visualizaciones
        field_9  = Tasa_Engagement
        field_10 = Fuente
        field_11 = Clave_Registro
        field_12 = Fecha_Carga
        field_13 = Fecha_Actualizacion
      */

      const anio = convertirNumero(f.field_1);
      const mesOriginal = limpiarTexto(f.field_2);
      const nombreMes = limpiarTexto(f.field_3);

      return {
        id: item.id,

        title: limpiarTexto(f.Title),

        anio,

        mes: crearClaveMesMarketing(
          anio,
          mesOriginal,
          nombreMes
        ),

        nombreMes,

        red: limpiarTexto(f.field_4),

        alcanceTotal: convertirNumero(f.field_5),

        interacciones: convertirNumero(f.field_6),

        seguidoresGanados: convertirNumero(f.field_7),

        visualizaciones: convertirNumero(f.field_8),

        tasaEngagement: convertirNumero(f.field_9),

        fuente: limpiarTexto(f.field_10),

        claveRegistro: limpiarTexto(f.field_11),

        fechaCarga: limpiarTexto(f.field_12),

        fechaActualizacion: limpiarTexto(f.field_13)
      };
    });

    console.log(
      "BI_Marketing_Redes leído:",
      marketingRedes
    );

    console.table(marketingRedes);

    return marketingRedes;
  } catch (error) {
    console.error(
      "Error leyendo BI_Marketing_Redes:",
      error
    );

    setAuthStatus(
      "Error al leer BI_Marketing_Redes."
    );

    return [];
  }
}

function crearClaveMesMarketing(
  anioValor,
  mesValor,
  nombreMesValor
) {
  const mesTexto = limpiarTexto(mesValor).toUpperCase();

  /*
    Si ya viene en formato 2026-01,
    no es necesario transformarlo.
  */
  if (/^\d{4}-\d{2}$/.test(mesTexto)) {
    return mesTexto;
  }

  const anioNumero = convertirNumero(anioValor);
  const anio = anioNumero > 0
    ? String(Math.trunc(anioNumero))
    : "";

  if (!anio) {
    return "";
  }

  let numeroMes = "";

  /*
    Casos: 1, 01, 2, 02...
  */
  if (/^\d{1,2}$/.test(mesTexto)) {
    const numero = Number(mesTexto);

    if (numero >= 1 && numero <= 12) {
      numeroMes = String(numero).padStart(2, "0");
    }
  }

  /*
    Casos: ENERO, FEBRERO...
  */
  if (!numeroMes) {
    const nombreNormalizado = limpiarTexto(
      nombreMesValor || mesValor
    )
      .normalize("NFD")
      .replace(/[\u0300-\u036f]/g, "")
      .toUpperCase();

    const mapaMeses = {
      ENERO: "01",
      FEBRERO: "02",
      MARZO: "03",
      ABRIL: "04",
      MAYO: "05",
      JUNIO: "06",
      JULIO: "07",
      AGOSTO: "08",
      SEPTIEMBRE: "09",
      OCTUBRE: "10",
      NOVIEMBRE: "11",
      DICIEMBRE: "12"
    };

    numeroMes = mapaMeses[nombreNormalizado] || "";
  }

  return numeroMes
    ? `${anio}-${numeroMes}`
    : "";
}

/**
 * Agenda operativa del dia, independiente de la sincronizacion BI_Servicios.
 * Solo se utiliza para el timeline y las tarjetas de servicios del dia:
 * no cambia los indicadores ni la conciliacion historica.
 */
// Shared read-only Operations list traversal; failures must propagate.
async function* leerEventosOperaciones(listId) {
  const site = "meguesajdjp.sharepoint.com,b4461294-66e3-4352-9b75-d3fc01444f93,5263e770-720b-46e6-bf61-1f15d57dae99";
  let endpoint = "/sites/" + site + "/lists/" + listId + "/items?$expand=fields&$top=100";
  const seen = new Set();
  while (endpoint) {
    if (seen.has(endpoint) || seen.size >= 100) throw new Error("Paginacion Operaciones invalida");
    seen.add(endpoint);
    const page = await graphGet(endpoint);
    if (!Array.isArray(page.value)) throw new Error("Respuesta Operaciones invalida");
    yield* page.value;
    endpoint = page["@odata.nextLink"] || null;
  }
}

async function obtenerEventosParqueOperacionesSeguro() {
  try {
    const items = [];
    for await (const item of leerEventosOperaciones("cd8cd331-1cef-4b42-b49a-10eaa3795351")) {
      items.push(item);
    }
    const api = window.JJPCapillasDirecto;
    if (!api?.transformarParque) throw new Error("Transformador Parque no disponible");
    if (items.some(item => !item.id || !item.fields ||
      !("FechaHoraInicio" in item.fields || "Created" in item.fields))) {
      throw new Error("Campos de Eventos Parque incompletos");
    }
    const ahora = new Date();
    return { servicios: items.map(item => api.transformarParque(item, ahora)).filter(Boolean), error: "" };
  } catch (error) {
    console.warn("No se pudo consultar Eventos Parque", error);
    return { servicios: [], error: "No se pudo consultar Eventos Parque." };
  }
}

async function obtenerAgendaCapillasOperacionesSeguro() {
  const sitioOperaciones = "meguesajdjp.sharepoint.com,b4461294-66e3-4352-9b75-d3fc01444f93,5263e770-720b-46e6-bf61-1f15d57dae99";
  const listaEventosCapillas = "a46107c3-96b4-49c4-bba5-d8b26a845c65";
  const hoy = new Date();
  const inicioDia = new Date(hoy.getFullYear(), hoy.getMonth(), hoy.getDate());
  const finDia = new Date(hoy.getFullYear(), hoy.getMonth(), hoy.getDate() + 1);
  const servicios = [];
  const serviciosMensuales = [];

  const fechaValida = (valor) => {
    if (!valor) return null;
    const fecha = new Date(String(valor));
    return Number.isNaN(fecha.getTime()) || fecha.getFullYear() < 2020 ? null : fecha;
  };
  const tocaHoy = (fecha) => Boolean(fecha && fecha >= inicioDia && fecha < finDia);
  const normalizar = (valor) => String(valor || "").normalize("NFD")
    .replace(/[\u0300-\u036f]/g, "").trim().toUpperCase();

  try {
    let endpoint = "/sites/" + sitioOperaciones + "/lists/" + listaEventosCapillas + "/items?$expand=fields&$top=100";
    let paginas = 0;

    while (endpoint) {
      paginas += 1;
      if (paginas > 40) throw new Error("Consulta de Eventos Capillas excedio el limite de paginas.");
      const respuesta = await graphGet(endpoint);

      for (const item of (respuesta.value || [])) {
        const campos = item.fields || {};
        if (window.JJPCapillasDirecto) {
          const mensual = window.JJPCapillasDirecto.transformar(item, hoy);
          if (mensual) serviciosMensuales.push(mensual);
        }
        if (campos.ModoPrueba === true || String(campos.ModoPrueba).toLowerCase() === "true") continue;

        const tipo = String(campos.field_32 || "").trim();
        const tipoNormalizado = normalizar(tipo);
        const ubicacion = String(campos.field_39 || "").trim();
        const lugar = normalizar(ubicacion);
        const inicioVelacion = fechaValida(campos.field_36);
        const finVelacion = fechaValida(campos.field_37);

        const sinVelacion = tipoNormalizado.includes("CREMACION DIRECTA") &&
          (tipoNormalizado.includes("SIN VELACION") ||
            (!tipoNormalizado.includes("CON VELACION") && !inicioVelacion && !finVelacion));
        const domicilio = lugar.includes("DOMICILIO");
        const enCapilla = ["CHURUBUSCO", "APODACA", "AGUA FRIA"]
          .some((nombre) => lugar.includes(nombre));

        const comun = {
          id: "operaciones-capillas-" + item.id,
          idOrigen: String(item.id),
          fuente: "Eventos Capillas",
          origen: "Capillas",
          tipoOrigen: "Capillas",
          numeroServicio: String(campos.field_1 || "").trim(),
          referenciaContrato: String(campos.Referencia || campos.Title || "").trim(),
          finado: String(campos.field_2 || "").trim(),
          tipoServicio: tipo
        };

        if (sinVelacion) {
          // No existe un inicio/fin de velacion: solo hora programada de crematorio.
          // Created permite mostrar hoy una solicitud nueva aun sin programacion.
          const crematorio = fechaValida(campos.FechayHoraInicioCrematorio);
          const registro = fechaValida(campos.Created);
          if (!tocaHoy(crematorio) && !tocaHoy(registro)) continue;

          servicios.push({
            ...comun,
            fechaServicio: (crematorio || registro).toISOString(),
            fechaFin: "",
            fechaCrematorio: crematorio ? crematorio.toISOString() : "",
            fechaRegistro: registro ? registro.toISOString() : "",
            ubicacionServicio: "Crematorio",
            sala: "",
            agendaSinVelacion: true
          });
          continue;
        }

        if (!enCapilla && !domicilio) continue;
        if (!inicioVelacion || !finVelacion || finVelacion <= inicioVelacion ||
            finVelacion <= inicioDia || inicioVelacion >= finDia) continue;

        servicios.push({
          ...comun,
          fechaServicio: inicioVelacion.toISOString(),
          fechaFin: finVelacion.toISOString(),
          ubicacionServicio: domicilio ? "Domicilio" : ubicacion,
          sala: domicilio ? "" : String(campos.field_40 || "").trim(),
          agendaDomicilio: domicilio
        });
      }

      endpoint = respuesta["@odata.nextLink"] || null;
    }

    console.info("Agenda Capillas desde Operaciones:", servicios.length, "servicio(s) vigentes o registrados hoy.");
    return { servicios, serviciosMensuales, error: "" };
  } catch (error) {
    console.warn("No se pudo validar la agenda de Operaciones:", error);
    return { servicios: [], serviciosMensuales: [], error: "No se pudo consultar Eventos Capillas." };
  }
}
