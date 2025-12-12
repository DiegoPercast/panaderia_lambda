// assets/js/compras.js
// Lógica del Sistema de Compras

const API_BASE = "/api";
let productos = [];
let carritoCompra = [];

// Inicialización
document.addEventListener("DOMContentLoaded", async () => {
  await verificarSesion();
  await cargarProductos();
  await cargarHistorialCompras();
  configurarEventos();

  // Establecer fecha actual
  document.getElementById("fecha").valueAsDate = new Date();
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
      alert("Acceso denegado. Solo administradores pueden gestionar compras.");
      window.location.href = "/views/admin/dashboard.html";
      return;
    }
  } catch (error) {
    console.error("Error verificando sesión:", error);
    window.location.href = "/views/login.html";
  }
}

// Cargar productos
async function cargarProductos() {
  try {
    const response = await fetch(
      `${API_BASE}/productos/listar.php?activo=1&limit=1000`
    );
    const data = await response.json();

    if (data.success) {
      productos = data.data.productos;
    }
  } catch (error) {
    console.error("Error cargando productos:", error);
  }
}

// Configurar eventos
function configurarEventos() {
  const buscarProducto = document.getElementById("buscarProducto");
  let searchTimeout;

  buscarProducto.addEventListener("input", (e) => {
    clearTimeout(searchTimeout);
    const query = e.target.value.trim();

    if (query.length < 2) {
      document.getElementById("productoResults").classList.remove("active");
      return;
    }

    searchTimeout = setTimeout(() => {
      buscarProductosParaAgregar(query);
    }, 300);
  });

  // Cerrar resultados al hacer clic fuera
  document.addEventListener("click", (e) => {
    if (!e.target.closest(".producto-search")) {
      document.getElementById("productoResults").classList.remove("active");
    }
  });
}

// Buscar productos para agregar
function buscarProductosParaAgregar(query) {
  const results = document.getElementById("productoResults");
  const queryLower = query.toLowerCase();

  const productosFiltrados = productos
    .filter(
      (p) =>
        p.nombre.toLowerCase().includes(queryLower) ||
        p.codigo.toLowerCase().includes(queryLower)
    )
    .slice(0, 10);

  if (productosFiltrados.length === 0) {
    results.innerHTML =
      '<div class="producto-result-item">No se encontraron productos</div>';
    results.classList.add("active");
    return;
  }

  results.innerHTML = productosFiltrados
    .map(
      (p) => `
        <div class="producto-result-item" onclick="agregarProductoACarrito(${
          p.id_producto
        })">
            <strong>${p.nombre}</strong><br>
            <small>Código: ${p.codigo} | Precio venta: $${parseFloat(
        p.precio
      ).toFixed(2)}</small>
        </div>
    `
    )
    .join("");

  results.classList.add("active");
}

// Agregar producto al carrito
function agregarProductoACarrito(productoId) {
  const producto = productos.find((p) => p.id_producto === productoId);

  if (!producto) {
    alert("Producto no encontrado");
    return;
  }

  // Verificar si ya está en el carrito
  const itemExistente = carritoCompra.find(
    (item) => item.producto_id === productoId
  );

  if (itemExistente) {
    itemExistente.cantidad++;
  } else {
    carritoCompra.push({
      producto_id: productoId,
      nombre: producto.nombre,
      codigo: producto.codigo,
      cantidad: 1,
      costo_unitario: parseFloat(producto.precio) * 0.7, // Sugerir 70% del precio de venta
    });
  }

  // Limpiar búsqueda
  document.getElementById("buscarProducto").value = "";
  document.getElementById("productoResults").classList.remove("active");

  renderizarCarrito();
  actualizarTotales();
}

// Renderizar carrito
function renderizarCarrito() {
  const container = document.getElementById("carritoCompra");

  if (carritoCompra.length === 0) {
    container.innerHTML =
      '<div class="empty-cart"><p>📦 Agregue productos a la compra</p></div>';
    document.getElementById("btnRegistrarCompra").disabled = true;
    document.getElementById("totalesCompra").style.display = "none";
    return;
  }

  container.innerHTML = `
        <table class="carrito-table">
            <thead>
                <tr>
                    <th>Producto</th>
                    <th>Cantidad</th>
                    <th>Costo Unitario</th>
                    <th>Importe</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                ${carritoCompra
                  .map((item, index) => {
                    const importe = item.cantidad * item.costo_unitario;
                    return `
                        <tr>
                            <td>
                                <strong>${item.nombre}</strong><br>
                                <small>${item.codigo}</small>
                            </td>
                            <td>
                                <input type="number" min="1" value="${
                                  item.cantidad
                                }" 
                                       onchange="cambiarCantidad(${index}, this.value)"
                                       style="width:80px;">
                            </td>
                            <td>
                                <input type="number" min="0" step="0.01" value="${item.costo_unitario.toFixed(
                                  2
                                )}" 
                                       onchange="cambiarCosto(${index}, this.value)"
                                       style="width:100px;">
                            </td>
                            <td><strong>$${importe.toFixed(2)}</strong></td>
                            <td>
                                <button class="btn-remove-item" onclick="eliminarDelCarrito(${index})">
                                    🗑️
                                </button>
                            </td>
                        </tr>
                    `;
                  })
                  .join("")}
            </tbody>
        </table>
    `;

  document.getElementById("btnRegistrarCompra").disabled = false;
  document.getElementById("totalesCompra").style.display = "block";
}

// Cambiar cantidad
function cambiarCantidad(index, nuevaCantidad) {
  const cantidad = parseInt(nuevaCantidad);
  if (cantidad <= 0) {
    eliminarDelCarrito(index);
    return;
  }
  carritoCompra[index].cantidad = cantidad;
  renderizarCarrito();
  actualizarTotales();
}

// Cambiar costo
function cambiarCosto(index, nuevoCosto) {
  const costo = parseFloat(nuevoCosto);
  if (costo < 0) return;
  carritoCompra[index].costo_unitario = costo;
  actualizarTotales();
}

// Eliminar del carrito
function eliminarDelCarrito(index) {
  carritoCompra.splice(index, 1);
  renderizarCarrito();
  actualizarTotales();
}

// Actualizar totales
function actualizarTotales() {
  const total = carritoCompra.reduce(
    (sum, item) => sum + item.cantidad * item.costo_unitario,
    0
  );

  document.getElementById("totalCompra").textContent = `$${total.toFixed(2)}`;
}

// Registrar compra
async function registrarCompra() {
  const proveedor = document.getElementById("proveedor").value.trim();
  const observaciones = document.getElementById("observaciones").value.trim();

  if (!proveedor) {
    alert("Debe ingresar el nombre del proveedor");
    return;
  }

  if (carritoCompra.length === 0) {
    alert("Debe agregar al menos un producto");
    return;
  }

  if (
    !confirm(
      "¿Registrar esta compra?\n\nEsto incrementará el inventario de los productos."
    )
  ) {
    return;
  }

  const btnRegistrar = document.getElementById("btnRegistrarCompra");
  btnRegistrar.disabled = true;
  btnRegistrar.textContent = "Registrando...";

  try {
    const response = await fetch(`${API_BASE}/compras/crear.php`, {
      method: "POST",
      headers: {
        "Content-Type": "application/json",
      },
      body: JSON.stringify({
        proveedor,
        observaciones,
        items: carritoCompra,
      }),
    });

    const data = await response.json();

    if (!data.success) {
      throw new Error(data.error || "Error al registrar compra");
    }

    alert(`✅ Compra registrada exitosamente
Folio: ${data.data.folio}
Total: $${data.data.total.toFixed(2)}

El inventario ha sido actualizado.`);

    // Limpiar formulario
    limpiarFormulario();

    // Recargar productos y historial
    await cargarProductos();
    await cargarHistorialCompras();
  } catch (error) {
    console.error("Error:", error);
    alert("❌ Error al registrar compra: " + error.message);
  } finally {
    btnRegistrar.disabled = false;
    btnRegistrar.textContent = "💾 Registrar Compra";
  }
}

// Limpiar formulario
function limpiarFormulario() {
  document.getElementById("proveedor").value = "";
  document.getElementById("observaciones").value = "";
  document.getElementById("buscarProducto").value = "";
  carritoCompra = [];
  renderizarCarrito();
  actualizarTotales();
}

// Cargar historial de compras
async function cargarHistorialCompras() {
  const container = document.getElementById("historialCompras");

  try {
    const response = await fetch(`${API_BASE}/compras/listar.php?limit=10`);
    const data = await response.json();

    if (!data.success) {
      throw new Error("Error al cargar historial");
    }

    const compras = data.data.compras;

    if (compras.length === 0) {
      container.innerHTML =
        '<p style="text-align:center;color:#999;">No hay compras registradas</p>';
      return;
    }

    container.innerHTML = compras
      .map(
        (c) => `
            <div class="compra-card" onclick="verDetalleCompra(${
              c.id_compras
            })">
                <div class="compra-header">
                    <div>
                        <div class="compra-folio">${c.folio}</div>
                        <div style="color:#666;font-size:14px;">
                            ${formatearFecha(c.fecha)} | ${c.proveedor}
                        </div>
                    </div>
                    <div class="compra-total">$${c.total.toFixed(2)}</div>
                </div>
                <div style="font-size:13px;color:#666;">
                    ${c.num_items} producto(s) | Usuario: ${c.usuario}
                </div>
            </div>
        `
      )
      .join("");
  } catch (error) {
    console.error("Error:", error);
    container.innerHTML =
      '<p style="text-align:center;color:red;">Error al cargar historial</p>';
  }
}

// Ver detalle de compra
async function verDetalleCompra(id) {
  try {
    const response = await fetch(`${API_BASE}/compras/detalle.php?id=${id}`);
    const data = await response.json();

    if (!data.success) {
      throw new Error("Error al cargar detalle");
    }

    const compra = data.data;
    const detalles = compra.detalles
      .map(
        (d) =>
          `${d.cantidad} × ${d.nombre} @ $${d.costo_unitario.toFixed(
            2
          )} = $${d.importe.toFixed(2)}`
      )
      .join("\n");

    alert(`📦 Detalle de Compra
        
Folio: ${compra.folio}
Fecha: ${formatearFecha(compra.fecha)}
Proveedor: ${compra.proveedor}
Usuario: ${compra.usuario}

PRODUCTOS:
${detalles}

TOTAL: $${compra.total.toFixed(2)}

${compra.observaciones ? "\nObservaciones: " + compra.observaciones : ""}`);
  } catch (error) {
    console.error("Error:", error);
    alert("Error al cargar detalle de compra");
  }
}

// Formatear fecha
function formatearFecha(fechaStr) {
  const fecha = new Date(fechaStr);
  return fecha.toLocaleDateString("es-MX", {
    year: "numeric",
    month: "short",
    day: "numeric",
    hour: "2-digit",
    minute: "2-digit",
  });
}
