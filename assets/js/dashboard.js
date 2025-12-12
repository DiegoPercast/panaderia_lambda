// assets/js/dashboard.js
// Lógica del Dashboard del Administrador

const API_BASE = "/api";
let currentUser = null;

// Inicialización
document.addEventListener("DOMContentLoaded", async () => {
  await verificarSesion();
  await cargarEstadisticas();
  await cargarActividadReciente();
});

// Verificar sesión y permisos
async function verificarSesion() {
  try {
    const response = await fetch(`${API_BASE}/verify-session.php`);
    const data = await response.json();

    if (!data.authenticated) {
      window.location.href = "/views/login.html";
      return;
    }

    // Verificar que sea admin
    if (data.user.rol !== "admin") {
      alert("Acceso denegado. Se requiere rol de administrador.");
      window.location.href = "/views/operador/pos.html";
      return;
    }

    currentUser = data.user;

    // Actualizar UI
    document.getElementById("userName").textContent =
      currentUser.nombre_completo || currentUser.username;
    document.getElementById("userRole").textContent = "Administrador";
  } catch (error) {
    console.error("Error verificando sesión:", error);
    window.location.href = "/views/login.html";
  }
}

// Cargar estadísticas del dashboard
async function cargarEstadisticas() {
  try {
    // En paralelo: cargar ventas y productos
    const [ventasResponse, productosResponse] = await Promise.all([
      fetch(`${API_BASE}/dashboard/ventas-stats.php`).catch(() => null),
      fetch(`${API_BASE}/dashboard/productos-stats.php`).catch(() => null),
    ]);

    // Estadísticas de ventas
    if (ventasResponse && ventasResponse.ok) {
      const ventasData = await ventasResponse.json();
      if (ventasData.success) {
        document.getElementById("ventasHoy").textContent = `$${parseFloat(
          ventasData.data.ventas_hoy || 0
        ).toFixed(2)}`;
        document.getElementById("ventasMes").textContent = `$${parseFloat(
          ventasData.data.ventas_mes || 0
        ).toFixed(2)}`;
      }
    } else {
      // Fallback: cargar datos directamente
      await cargarVentasDirecto();
    }

    // Estadísticas de productos
    if (productosResponse && productosResponse.ok) {
      const productosData = await productosResponse.json();
      if (productosData.success) {
        document.getElementById("totalProductos").textContent =
          productosData.data.total_activos || 0;
        document.getElementById("productosStock").textContent =
          productosData.data.bajo_stock || 0;
      }
    } else {
      // Fallback: cargar datos directamente
      await cargarProductosDirecto();
    }
  } catch (error) {
    console.error("Error cargando estadísticas:", error);
    mostrarEstadisticasVacias();
  }
}

// Cargar ventas directamente (fallback si no existe el endpoint de stats)
async function cargarVentasDirecto() {
  try {
    const response = await fetch(`${API_BASE}/ventas/listar.php?limit=1000`);
    const data = await response.json();

    if (data.success && data.data && data.data.ventas) {
      const ventas = data.data.ventas;
      const hoy = new Date().toISOString().split("T")[0];
      const mesActual = new Date().toISOString().substring(0, 7);

      // Calcular ventas de hoy
      const ventasHoy = ventas
        .filter((v) => v.fecha_hora.startsWith(hoy))
        .reduce((sum, v) => sum + parseFloat(v.total), 0);

      // Calcular ventas del mes
      const ventasMes = ventas
        .filter((v) => v.fecha_hora.startsWith(mesActual))
        .reduce((sum, v) => sum + parseFloat(v.total), 0);

      document.getElementById("ventasHoy").textContent = `$${ventasHoy.toFixed(
        2
      )}`;
      document.getElementById("ventasMes").textContent = `$${ventasMes.toFixed(
        2
      )}`;
    }
  } catch (error) {
    console.error("Error cargando ventas:", error);
  }
}

// Cargar productos directamente (fallback)
async function cargarProductosDirecto() {
  try {
    const response = await fetch(`${API_BASE}/productos/listar.php?limit=1000`);
    const data = await response.json();

    if (data.success && data.data && data.data.productos) {
      const productos = data.data.productos;

      // Contar productos activos
      const activos = productos.filter((p) => p.activo == 1).length;

      // Contar productos con bajo stock (menos de 10 unidades)
      const bajoStock = productos.filter(
        (p) => p.activo == 1 && parseInt(p.existencia) < 10
      ).length;

      document.getElementById("totalProductos").textContent = activos;
      document.getElementById("productosStock").textContent = bajoStock;
    }
  } catch (error) {
    console.error("Error cargando productos:", error);
  }
}

// Mostrar estadísticas vacías en caso de error
function mostrarEstadisticasVacias() {
  document.getElementById("ventasHoy").textContent = "$0.00";
  document.getElementById("ventasMes").textContent = "$0.00";
  document.getElementById("totalProductos").textContent = "0";
  document.getElementById("productosStock").textContent = "0";
}

// Cargar actividad reciente
async function cargarActividadReciente() {
  const activityList = document.getElementById("activityList");

  try {
    // Intentar cargar desde endpoint de actividad
    const response = await fetch(
      `${API_BASE}/dashboard/actividad-reciente.php?limit=5`
    );

    if (!response.ok) {
      throw new Error("Endpoint no disponible");
    }

    const data = await response.json();

    if (data.success && data.data && data.data.actividades) {
      renderizarActividad(data.data.actividades);
    } else {
      throw new Error("Sin datos de actividad");
    }
  } catch (error) {
    // Fallback: mostrar actividad simulada o cargar ventas recientes
    console.log("Cargando actividad desde ventas...");
    await cargarActividadDesdeVentas();
  }
}

// Cargar actividad desde ventas recientes (fallback)
async function cargarActividadDesdeVentas() {
  const activityList = document.getElementById("activityList");

  try {
    const response = await fetch(`${API_BASE}/ventas/listar.php?limit=5`);
    const data = await response.json();

    if (data.success && data.data && data.data.ventas) {
      const actividades = data.data.ventas.map((venta) => ({
        tipo: "venta",
        icono: "💰",
        titulo: `Venta ${venta.folio}`,
        descripcion: `Total: $${parseFloat(venta.total).toFixed(2)}`,
        tiempo: formatearTiempoRelativo(venta.fecha_hora),
        usuario: venta.cajero || "Sistema",
      }));

      renderizarActividad(actividades);
    } else {
      activityList.innerHTML =
        '<p style="text-align:center;color:#999;">No hay actividad reciente</p>';
    }
  } catch (error) {
    console.error("Error cargando actividad:", error);
    activityList.innerHTML =
      '<p style="text-align:center;color:red;">Error al cargar actividad</p>';
  }
}

// Renderizar lista de actividad
function renderizarActividad(actividades) {
  const activityList = document.getElementById("activityList");

  if (!actividades || actividades.length === 0) {
    activityList.innerHTML =
      '<p style="text-align:center;color:#999;">No hay actividad reciente</p>';
    return;
  }

  activityList.innerHTML = actividades
    .map(
      (act) => `
        <div class="activity-item">
            <div class="activity-icon">${act.icono || "📝"}</div>
            <div class="activity-details">
                <h4>${act.titulo}</h4>
                <p>${act.descripcion}</p>
            </div>
            <div class="activity-time">${act.tiempo}</div>
        </div>
    `
    )
    .join("");
}

// Formatear tiempo relativo (ej: "hace 5 minutos")
function formatearTiempoRelativo(fechaStr) {
  const fecha = new Date(fechaStr);
  const ahora = new Date();
  const diffMs = ahora - fecha;
  const diffMins = Math.floor(diffMs / 60000);
  const diffHoras = Math.floor(diffMs / 3600000);
  const diffDias = Math.floor(diffMs / 86400000);

  if (diffMins < 1) return "Justo ahora";
  if (diffMins < 60) return `Hace ${diffMins} min`;
  if (diffHoras < 24) return `Hace ${diffHoras}h`;
  if (diffDias < 7) return `Hace ${diffDias} días`;

  // Si es más de 7 días, mostrar fecha
  return fecha.toLocaleDateString("es-MX", {
    day: "2-digit",
    month: "short",
  });
}

// Cerrar sesión
async function logout() {
  if (!confirm("¿Cerrar sesión?")) {
    return;
  }

  try {
    await fetch(`${API_BASE}/logout.php`, { method: "POST" });
    window.location.href = "/views/login.html";
  } catch (error) {
    console.error("Error cerrando sesión:", error);
    window.location.href = "/views/login.html";
  }
}

// Actualizar estadísticas cada 30 segundos
setInterval(cargarEstadisticas, 30000);
