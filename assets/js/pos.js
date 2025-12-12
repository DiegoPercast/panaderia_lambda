// assets/js/pos.js
// Lógica del Punto de Venta - Panadería Lambda

const API_BASE = "/api";
let productos = [];
let carrito = [];
let currentUser = null;

// Inicialización
document.addEventListener("DOMContentLoaded", async () => {
  await verificarSesion();
  await cargarProductos();
  configurarEventos();
});

// Verificar sesión activa
async function verificarSesion() {
  try {
    const response = await fetch(`${API_BASE}/verify-session.php`);
    const data = await response.json();

    if (!data.authenticated) {
      window.location.href = "/views/login.html";
      return;
    }

    currentUser = data.user;
    document.getElementById("userInfo").textContent = `Cajero: ${
      currentUser.nombre_completo || currentUser.username
    }`;
  } catch (error) {
    console.error("Error verificando sesión:", error);
    window.location.href = "/views/login.html";
  }
}

// Cargar productos desde la API
async function cargarProductos() {
  try {
    const response = await fetch(
      `${API_BASE}/productos/listar.php?activo=1&limit=100`
    );
    const data = await response.json();

    if (data.success) {
      productos = data.data.productos;
      renderizarProductos(productos);
    }
  } catch (error) {
    console.error("Error cargando productos:", error);
    document.getElementById("productosGrid").innerHTML =
      '<p style="text-align:center;color:red;">Error al cargar productos</p>';
  }
}

// Renderizar productos en la grilla
function renderizarProductos(listaProductos) {
  const grid = document.getElementById("productosGrid");

  if (listaProductos.length === 0) {
    grid.innerHTML =
      '<p style="text-align:center;color:#999;">No se encontraron productos</p>';
    return;
  }

  grid.innerHTML = listaProductos
    .map(
      (producto) => `
        <div class="producto-card" onclick="agregarAlCarrito(${
          producto.id_producto
        })">
            <img src="${
              producto.url_imagen ||
              "https://via.placeholder.com/150?text=Sin+Imagen"
            }" 
                 alt="${producto.nombre}"
                 onerror="this.src='https://via.placeholder.com/150?text=Sin+Imagen'">
            <h3>${producto.nombre}</h3>
            <div class="precio">$${parseFloat(producto.precio).toFixed(2)}</div>
            <div class="stock">Stock: ${producto.existencia}</div>
        </div>
    `
    )
    .join("");
}

// Configurar eventos
function configurarEventos() {
  // Búsqueda de productos
  const searchInput = document.getElementById("searchInput");
  searchInput.addEventListener("input", (e) => {
    const query = e.target.value.toLowerCase();
    const productosFiltrados = productos.filter(
      (p) =>
        p.nombre.toLowerCase().includes(query) ||
        p.codigo.toLowerCase().includes(query)
    );
    renderizarProductos(productosFiltrados);
  });

  // Escáner de código de barras
  const scannerInput = document.getElementById("scannerInput");
  scannerInput.addEventListener("keypress", async (e) => {
    if (e.key === "Enter") {
      const codigo = scannerInput.value.trim();
      if (codigo) {
        await buscarPorCodigo(codigo);
        scannerInput.value = "";
      }
    }
  });

  // Mantener foco en el escáner
  scannerInput.addEventListener("blur", () => {
    setTimeout(() => scannerInput.focus(), 100);
  });
}

// Buscar producto por código de barras
async function buscarPorCodigo(codigo) {
  try {
    const response = await fetch(
      `${API_BASE}/productos/buscar-codigo.php?codigo=${encodeURIComponent(
        codigo
      )}`
    );
    const data = await response.json();

    if (data.success && data.data.producto) {
      const producto = data.data.producto;

      if (producto.existencia <= 0) {
        alert(`${producto.nombre} no tiene existencia disponible`);
        return;
      }

      agregarAlCarrito(producto.id_producto);
    } else {
      alert("Producto no encontrado");
    }
  } catch (error) {
    console.error("Error buscando producto:", error);
    alert("Error al buscar el producto");
  }
}

// Agregar producto al carrito
function agregarAlCarrito(productoId) {
  const producto = productos.find((p) => p.id_producto === productoId);

  if (!producto) {
    alert("Producto no encontrado");
    return;
  }

  // Verificar existencia
  const itemExistente = carrito.find((item) => item.producto_id === productoId);
  const cantidadEnCarrito = itemExistente ? itemExistente.cantidad : 0;

  if (cantidadEnCarrito >= producto.existencia) {
    alert(`No hay más existencia de ${producto.nombre}`);
    return;
  }

  // Agregar o incrementar
  if (itemExistente) {
    itemExistente.cantidad++;
  } else {
    carrito.push({
      producto_id: productoId,
      nombre: producto.nombre,
      precio_unitario: parseFloat(producto.precio),
      cantidad: 1,
      existencia: producto.existencia,
    });
  }

  renderizarCarrito();
  actualizarTotales();
}

// Renderizar carrito
function renderizarCarrito() {
  const cartItems = document.getElementById("cartItems");

  if (carrito.length === 0) {
    cartItems.innerHTML = `
            <div class="empty-cart">
                <p>El carrito está vacío</p>
                <p style="font-size: 12px; margin-top: 10px;">Escanee un producto o selecciónelo de la lista</p>
            </div>
        `;
    document.getElementById("btnCheckout").disabled = true;
    return;
  }

  cartItems.innerHTML = carrito
    .map((item, index) => {
      const subtotalItem = item.cantidad * item.precio_unitario;
      return `
            <div class="cart-item">
                <div class="cart-item-info">
                    <h4>${item.nombre}</h4>
                    <p>$${item.precio_unitario.toFixed(2)} × ${
        item.cantidad
      } = $${subtotalItem.toFixed(2)}</p>
                </div>
                <div class="cart-item-controls">
                    <button class="btn-qty" onclick="cambiarCantidad(${index}, -1)">-</button>
                    <span class="qty">${item.cantidad}</span>
                    <button class="btn-qty" onclick="cambiarCantidad(${index}, 1)">+</button>
                    <button class="btn-remove" onclick="eliminarDelCarrito(${index})">🗑️</button>
                </div>
            </div>
        `;
    })
    .join("");

  document.getElementById("btnCheckout").disabled = false;
}

// Cambiar cantidad de un item
function cambiarCantidad(index, delta) {
  const item = carrito[index];
  const nuevaCantidad = item.cantidad + delta;

  if (nuevaCantidad <= 0) {
    eliminarDelCarrito(index);
    return;
  }

  if (nuevaCantidad > item.existencia) {
    alert(`⚠️ Solo hay ${item.existencia} unidades disponibles`);
    return;
  }

  item.cantidad = nuevaCantidad;
  renderizarCarrito();
  actualizarTotales();
}

// Eliminar item del carrito
function eliminarDelCarrito(index) {
  carrito.splice(index, 1);
  renderizarCarrito();
  actualizarTotales();
}

// Actualizar totales
function actualizarTotales() {
  const subtotal = carrito.reduce(
    (sum, item) => sum + item.cantidad * item.precio_unitario,
    0
  );
  const iva = subtotal * 0.16;
  const total = subtotal + iva;

  document.getElementById("subtotal").textContent = `$${subtotal.toFixed(2)}`;
  document.getElementById("iva").textContent = `$${iva.toFixed(2)}`;
  document.getElementById("total").textContent = `$${total.toFixed(2)}`;
}

// Procesar venta
async function procesarVenta() {
  if (carrito.length === 0) {
    alert("El carrito está vacío");
    return;
  }

  if (!confirm("¿Confirmar venta?")) {
    return;
  }

  const btnCheckout = document.getElementById("btnCheckout");
  btnCheckout.disabled = true;
  btnCheckout.textContent = "Procesando...";

  try {
    const response = await fetch(`${API_BASE}/ventas/crear.php`, {
      method: "POST",
      headers: {
        "Content-Type": "application/json",
      },
      body: JSON.stringify({
        items: carrito,
      }),
    });

    const data = await response.json();

    if (data.success) {
      alert(`✅ Venta registrada exitosamente
Folio: ${data.data.folio}
Total: $${data.data.total.toFixed(2)}`);

      // Abrir ticket en nueva ventana
      window.open(data.data.ticket_url, "_blank", "width=800,height=600");

      // Limpiar carrito
      carrito = [];
      renderizarCarrito();
      actualizarTotales();

      // Recargar productos para actualizar existencias
      await cargarProductos();
    } else {
      alert(`Error: ${data.error}`);
    }
  } catch (error) {
    console.error("Error procesando venta:", error);
    alert("Error al procesar la venta");
  } finally {
    btnCheckout.disabled = false;
    btnCheckout.textContent = "Cobrar";
  }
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
