// assets/js/reportes.js
// Lógica de Reportes y Exportación

const API_BASE = "/api";
let currentReportData = null;
let currentReportType = null;

// Inicialización
document.addEventListener("DOMContentLoaded", async () => {
  await verificarSesion();
  configurarFechasDefault();
});

// Verificar sesión
async function verificarSesion() {
  try {
    const response = await fetch(`${API_BASE}/verify-session.php`);
    const data = await response.json();

    if (!data.authenticated) {
      window.location.href = "/views/login.html";
      return;
    }

    if (data.user.rol !== "admin") {
      alert("Acceso denegado. Se requiere rol de administrador.");
      window.location.href = "/views/operador/pos.html";
      return;
    }
  } catch (error) {
    console.error("Error verificando sesión:", error);
    window.location.href = "/views/login.html";
  }
}

// Configurar fechas por defecto
function configurarFechasDefault() {
  const hoy = new Date().toISOString().split("T")[0];
  const primerDiaMes = new Date(
    new Date().getFullYear(),
    new Date().getMonth(),
    1
  )
    .toISOString()
    .split("T")[0];

  // Ventas encabezado
  document.getElementById("ve-fecha-inicio").value = primerDiaMes;
  document.getElementById("ve-fecha-fin").value = hoy;

  // Ventas detalle
  document.getElementById("vd-fecha-inicio").value = primerDiaMes;
  document.getElementById("vd-fecha-fin").value = hoy;
}

// Cambiar tab
function cambiarTab(tabName) {
  // Ocultar todos los tabs
  document.querySelectorAll(".tab-content").forEach((tab) => {
    tab.classList.remove("active");
  });

  // Desactivar todos los botones
  document.querySelectorAll(".tab-btn").forEach((btn) => {
    btn.classList.remove("active");
  });

  // Activar tab seleccionado
  document.getElementById(`tab-${tabName}`).classList.add("active");
  event.target.classList.add("active");

  currentReportType = tabName;
}

// ============================================
// REPORTE DE INVENTARIO
// ============================================

async function generarReporteInventario() {
  const busqueda = document.getElementById("inv-busqueda").value.trim();
  const estado = document.getElementById("inv-estado").value;

  try {
    const params = new URLSearchParams({
      formato: "json",
      activo: estado,
    });

    if (busqueda) {
      params.append("q", busqueda);
    }

    const response = await fetch(
      `${API_BASE}/reportes/inventario.php?${params}`
    );
    const data = await response.json();

    if (!data.success) {
      throw new Error(data.error || "Error al generar reporte");
    }

    currentReportData = data.data;
    currentReportType = "inventario";

    renderizarReporteInventario(data.data);
  } catch (error) {
    console.error("Error:", error);
    alert("Error al generar reporte: " + error.message);
  }
}

function renderizarReporteInventario(data) {
  const container = document.getElementById("resultados-inventario");
  const infoDiv = document.getElementById("info-reporte-inventario");
  const tablaBody = document.getElementById("tabla-inventario");
  const totalesDiv = document.getElementById("totales-inventario");

  // Mostrar contenedor
  container.style.display = "block";

  // Información del reporte
  infoDiv.innerHTML = `
        <p style="margin-bottom:5px;"><strong>Título:</strong> ${data.reporte.titulo}</p>
        <p style="margin-bottom:5px;"><strong>Fecha de generación:</strong> ${data.reporte.fecha_generacion}</p>
        <p style="margin-bottom:5px;"><strong>Generado por:</strong> ${data.reporte.usuario}</p>
        <p style="margin-bottom:5px;"><strong>Filtros:</strong> Búsqueda: ${data.reporte.filtros.busqueda} | Estado: ${data.reporte.filtros.estado}</p>
    `;

  // Tabla de productos
  if (data.productos.length === 0) {
    tablaBody.innerHTML =
      '<tr><td colspan="5" class="text-center">No se encontraron productos</td></tr>';
    totalesDiv.innerHTML = "";
    return;
  }

  tablaBody.innerHTML = data.productos
    .map(
      (p) => `
        <tr>
            <td>${p.codigo}</td>
            <td>${p.nombre}</td>
            <td style="text-align:right;">$${p.precio.toFixed(2)}</td>
            <td style="text-align:right;">${p.existencia}</td>
            <td>
                <span class="badge ${
                  p.estado === "ACTIVO" ? "badge-success" : "badge-secondary"
                }">
                    ${p.estado}
                </span>
            </td>
        </tr>
    `
    )
    .join("");

  // Totales
  totalesDiv.innerHTML = `
        <div class="total-item">
            <div class="total-label">Total de Productos</div>
            <div class="total-value">${
              data.reporte.totales.total_productos
            }</div>
        </div>
        <div class="total-item">
            <div class="total-label">Suma de Existencias</div>
            <div class="total-value">${
              data.reporte.totales.suma_existencias
            }</div>
        </div>
        <div class="total-item">
            <div class="total-label">Valor Total Inventario</div>
            <div class="total-value">$${data.reporte.totales.valor_total_inventario.toFixed(
              2
            )}</div>
        </div>
    `;
}

function limpiarFiltrosInventario() {
  document.getElementById("inv-busqueda").value = "";
  document.getElementById("inv-estado").value = "1";
}

function exportarInventarioCSV() {
  const busqueda = document.getElementById("inv-busqueda").value.trim();
  const estado = document.getElementById("inv-estado").value;

  const params = new URLSearchParams({
    formato: "csv",
    activo: estado,
  });

  if (busqueda) {
    params.append("q", busqueda);
  }

  window.open(`${API_BASE}/reportes/inventario.php?${params}`, "_blank");
}

// ============================================
// REPORTE DE VENTAS - ENCABEZADO
// ============================================

async function generarReporteVentasEncabezado() {
  const fechaInicio = document.getElementById("ve-fecha-inicio").value;
  const fechaFin = document.getElementById("ve-fecha-fin").value;

  if (!fechaInicio || !fechaFin) {
    alert("Por favor seleccione el rango de fechas");
    return;
  }

  try {
    const params = new URLSearchParams({
      formato: "json",
      tipo: "encabezado",
      fecha_inicio: fechaInicio,
      fecha_fin: fechaFin,
    });

    const response = await fetch(`${API_BASE}/reportes/ventas.php?${params}`);
    const data = await response.json();

    if (!data.success) {
      throw new Error(data.error || "Error al generar reporte");
    }

    currentReportData = data.data;
    currentReportType = "ventas-encabezado";

    renderizarReporteVentasEncabezado(data.data);
  } catch (error) {
    console.error("Error:", error);
    alert("Error al generar reporte: " + error.message);
  }
}

function renderizarReporteVentasEncabezado(data) {
  const container = document.getElementById("resultados-ventas-encabezado");
  const infoDiv = document.getElementById("info-reporte-ve");
  const tablaBody = document.getElementById("tabla-ventas-encabezado");
  const totalesDiv = document.getElementById("totales-ventas-encabezado");

  container.style.display = "block";

  infoDiv.innerHTML = `
        <p style="margin-bottom:5px;"><strong>Título:</strong> ${data.reporte.titulo}</p>
        <p style="margin-bottom:5px;"><strong>Fecha de generación:</strong> ${data.reporte.fecha_generacion}</p>
        <p style="margin-bottom:5px;"><strong>Período:</strong> ${data.reporte.filtros.fecha_inicio} al ${data.reporte.filtros.fecha_fin}</p>
    `;

  if (data.registros.length === 0) {
    tablaBody.innerHTML =
      '<tr><td colspan="6" class="text-center">No se encontraron ventas en el período seleccionado</td></tr>';
    totalesDiv.innerHTML = "";
    return;
  }

  tablaBody.innerHTML = data.registros
    .map(
      (v) => `
        <tr>
            <td>${v.folio}</td>
            <td>${formatearFechaHora(v.fecha_hora)}</td>
            <td>${v.cajero}</td>
            <td style="text-align:right;">$${v.subtotal.toFixed(2)}</td>
            <td style="text-align:right;">$${v.iva.toFixed(2)}</td>
            <td style="text-align:right;"><strong>$${v.total.toFixed(
              2
            )}</strong></td>
        </tr>
    `
    )
    .join("");

  totalesDiv.innerHTML = `
        <div class="total-item">
            <div class="total-label">Importe Total Facturado</div>
            <div class="total-value">$${data.reporte.totales.importe_total_facturado.toFixed(
              2
            )}</div>
        </div>
        <div class="total-item">
            <div class="total-label">Número de Tickets</div>
            <div class="total-value">${
              data.reporte.totales.numero_tickets
            }</div>
        </div>
        <div class="total-item">
            <div class="total-label">Ticket Promedio</div>
            <div class="total-value">$${data.reporte.totales.ticket_promedio.toFixed(
              2
            )}</div>
        </div>
    `;
}

function exportarVentasEncabezadoCSV() {
  const fechaInicio = document.getElementById("ve-fecha-inicio").value;
  const fechaFin = document.getElementById("ve-fecha-fin").value;

  const params = new URLSearchParams({
    formato: "csv",
    tipo: "encabezado",
    fecha_inicio: fechaInicio,
    fecha_fin: fechaFin,
  });

  window.open(`${API_BASE}/reportes/ventas.php?${params}`, "_blank");
}

// ============================================
// REPORTE DE VENTAS - DETALLE
// ============================================

async function generarReporteVentasDetalle() {
  const fechaInicio = document.getElementById("vd-fecha-inicio").value;
  const fechaFin = document.getElementById("vd-fecha-fin").value;

  if (!fechaInicio || !fechaFin) {
    alert("Por favor seleccione el rango de fechas");
    return;
  }

  try {
    const params = new URLSearchParams({
      formato: "json",
      tipo: "detalle",
      fecha_inicio: fechaInicio,
      fecha_fin: fechaFin,
    });

    const response = await fetch(`${API_BASE}/reportes/ventas.php?${params}`);
    const data = await response.json();

    if (!data.success) {
      throw new Error(data.error || "Error al generar reporte");
    }

    currentReportData = data.data;
    currentReportType = "ventas-detalle";

    renderizarReporteVentasDetalle(data.data);
  } catch (error) {
    console.error("Error:", error);
    alert("Error al generar reporte: " + error.message);
  }
}

function renderizarReporteVentasDetalle(data) {
  const container = document.getElementById("resultados-ventas-detalle");
  const infoDiv = document.getElementById("info-reporte-vd");
  const tablaBody = document.getElementById("tabla-ventas-detalle");
  const totalesDiv = document.getElementById("totales-ventas-detalle");

  container.style.display = "block";

  infoDiv.innerHTML = `
        <p style="margin-bottom:5px;"><strong>Título:</strong> ${data.reporte.titulo}</p>
        <p style="margin-bottom:5px;"><strong>Fecha de generación:</strong> ${data.reporte.fecha_generacion}</p>
        <p style="margin-bottom:5px;"><strong>Período:</strong> ${data.reporte.filtros.fecha_inicio} al ${data.reporte.filtros.fecha_fin}</p>
    `;

  if (data.registros.length === 0) {
    tablaBody.innerHTML =
      '<tr><td colspan="7" class="text-center">No se encontraron ventas en el período seleccionado</td></tr>';
    totalesDiv.innerHTML = "";
    return;
  }

  tablaBody.innerHTML = data.registros
    .map(
      (v) => `
        <tr>
            <td>${v.fecha}</td>
            <td>${v.folio}</td>
            <td>${v.codigo}</td>
            <td>${v.nombre}</td>
            <td style="text-align:right;">${v.cantidad}</td>
            <td style="text-align:right;">$${v.precio_unitario.toFixed(2)}</td>
            <td style="text-align:right;"><strong>$${v.importe_linea.toFixed(
              2
            )}</strong></td>
        </tr>
    `
    )
    .join("");

  totalesDiv.innerHTML = `
        <div class="total-item">
            <div class="total-label">Unidades Vendidas</div>
            <div class="total-value">${
              data.reporte.totales.unidades_vendidas
            }</div>
        </div>
        <div class="total-item">
            <div class="total-label">Importe Total</div>
            <div class="total-value">$${data.reporte.totales.importe_total.toFixed(
              2
            )}</div>
        </div>
    `;
}

function exportarVentasDetalleCSV() {
  const fechaInicio = document.getElementById("vd-fecha-inicio").value;
  const fechaFin = document.getElementById("vd-fecha-fin").value;

  const params = new URLSearchParams({
    formato: "csv",
    tipo: "detalle",
    fecha_inicio: fechaInicio,
    fecha_fin: fechaFin,
  });

  window.open(`${API_BASE}/reportes/ventas.php?${params}`, "_blank");
}

// ============================================
// UTILIDADES
// ============================================

function formatearFechaHora(fechaStr) {
  const fecha = new Date(fechaStr);
  return fecha.toLocaleString("es-MX", {
    year: "numeric",
    month: "2-digit",
    day: "2-digit",
    hour: "2-digit",
    minute: "2-digit",
  });
}

function imprimirReporte() {
  window.print();
}
