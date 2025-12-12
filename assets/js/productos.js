// assets/js/productos.js
// Lógica completa del CRUD de Productos

const API_BASE = "/api";
let currentPage = 1;
let totalPages = 1;
let searchQuery = "";
let filtroEstado = "1";
let modoEdicion = false;
let productoEditando = null;

// Inicialización
document.addEventListener("DOMContentLoaded", async () => {
  await verificarSesion();
  await cargarProductos();
  configurarEventos();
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

// Configurar eventos
function configurarEventos() {
  // Búsqueda
  const searchInput = document.getElementById("searchInput");
  let searchTimeout;
  searchInput.addEventListener("input", (e) => {
    clearTimeout(searchTimeout);
    searchTimeout = setTimeout(() => {
      searchQuery = e.target.value.trim();
      currentPage = 1;
      cargarProductos();
    }, 500);
  });

  // Filtro de estado
  document.getElementById("filtroEstado").addEventListener("change", (e) => {
    filtroEstado = e.target.value;
    currentPage = 1;
    cargarProductos();
  });

  // Formulario de producto
  document
    .getElementById("formProducto")
    .addEventListener("submit", guardarProducto);
}

// Cargar productos
async function cargarProductos() {
  const grid = document.getElementById("productosGrid");
  const paginacion = document.getElementById("paginacion");

  try {
    const params = new URLSearchParams({
      page: currentPage,
      limit: 12,
      activo: filtroEstado,
    });

    if (searchQuery) {
      params.append("q", searchQuery);
    }

    const response = await fetch(`${API_BASE}/productos/listar.php?${params}`);
    const data = await response.json();

    if (!data.success) {
      throw new Error(data.error || "Error al cargar productos");
    }

    const productos = data.data.productos;
    const pagination = data.data.pagination;

    totalPages = pagination.total_pages;

    renderizarProductos(productos);
    renderizarPaginacion(pagination);
  } catch (error) {
    console.error("Error:", error);
    grid.innerHTML = `
            <div class="empty-state">
                <div class="empty-state-icon">❌</div>
                <p>Error al cargar productos</p>
                <button class="btn btn-primary" onclick="cargarProductos()">Reintentar</button>
            </div>
        `;
  }
}

// Renderizar productos
function renderizarProductos(productos) {
  const grid = document.getElementById("productosGrid");

  if (productos.length === 0) {
    grid.innerHTML = `
            <div class="empty-state">
                <div class="empty-state-icon">🍞</div>
                <p>No se encontraron productos</p>
                <button class="btn btn-primary" onclick="abrirModalNuevo()">
                    ➕ Crear primer producto
                </button>
            </div>
        `;
    return;
  }

  grid.innerHTML = productos
    .map(
      (p) => `
        <div class="producto-card">
            <img src="${
              p.url_imagen ||
              "https://via.placeholder.com/280x200?text=Sin+Imagen"
            }" 
                 alt="${p.nombre}" 
                 class="producto-imagen"
                 onerror="this.src='https://via.placeholder.com/280x200?text=Sin+Imagen'">
            <div class="producto-body">
                <div class="producto-header">
                    <div>
                        <div class="producto-codigo">${p.codigo}</div>
                        <div class="producto-nombre">${p.nombre}</div>
                    </div>
                    <span class="badge ${
                      p.activo == 1 ? "badge-success" : "badge-secondary"
                    }">
                        ${p.activo == 1 ? "Activo" : "Inactivo"}
                    </span>
                </div>
                <div class="producto-precio">$${parseFloat(p.precio).toFixed(
                  2
                )}</div>
                <div class="producto-stock">
                    Stock: <strong>${p.existencia}</strong> unidades
                </div>
                <div class="producto-actions">
                    <button class="btn btn-primary btn-sm" onclick="abrirModalEditar(${
                      p.id_producto
                    })">
                        ✏️ Editar
                    </button>
                    <button class="btn btn-danger btn-sm" onclick="confirmarEliminar(${
                      p.id_producto
                    }, '${p.nombre}', ${p.activo})">
                        ${p.activo == 1 ? "🗑️ Desactivar" : "♻️ Activar"}
                    </button>
                </div>
            </div>
        </div>
    `
    )
    .join("");
}

// Renderizar paginación
function renderizarPaginacion(pagination) {
  const paginacionDiv = document.getElementById("paginacion");

  if (pagination.total_pages <= 1) {
    paginacionDiv.style.display = "none";
    return;
  }

  paginacionDiv.style.display = "flex";
  paginacionDiv.innerHTML = `
        <button class="btn btn-secondary" 
                onclick="cambiarPagina(${currentPage - 1})"
                ${!pagination.has_prev ? "disabled" : ""}>
            ← Anterior
        </button>
        <span class="pagination-info">
            Página ${pagination.current_page} de ${pagination.total_pages}
            (${pagination.total_records} productos)
        </span>
        <button class="btn btn-secondary" 
                onclick="cambiarPagina(${currentPage + 1})"
                ${!pagination.has_next ? "disabled" : ""}>
            Siguiente →
        </button>
    `;
}

// Cambiar página
function cambiarPagina(page) {
  if (page < 1 || page > totalPages) return;
  currentPage = page;
  cargarProductos();
  window.scrollTo({ top: 0, behavior: "smooth" });
}

// Abrir modal para nuevo producto
function abrirModalNuevo() {
  modoEdicion = false;
  productoEditando = null;

  document.getElementById("modalTitulo").textContent = "Nuevo Producto";
  document.getElementById("formProducto").reset();
  document.getElementById("producto-id").value = "";
  document.getElementById("producto-activo").checked = true;
  document.getElementById("preview-imagen").style.display = "none";
  document.getElementById("producto-existencia").disabled = false;
  document.getElementById("btnGuardar").textContent = "Crear Producto";

  document.getElementById("modalProducto").classList.add("active");
}

// Abrir modal para editar producto
async function abrirModalEditar(id) {
  try {
    const response = await fetch(`${API_BASE}/productos/obtener.php?id=${id}`);
    const data = await response.json();

    if (!data.success) {
      throw new Error(data.error || "Error al cargar producto");
    }

    const producto = data.data;
    modoEdicion = true;
    productoEditando = producto;

    document.getElementById("modalTitulo").textContent = "Editar Producto";
    document.getElementById("producto-id").value = producto.id_producto;
    document.getElementById("producto-codigo").value = producto.codigo;
    document.getElementById("producto-nombre").value = producto.nombre;
    document.getElementById("producto-precio").value = producto.precio;
    document.getElementById("producto-descripcion").value =
      producto.descripcion || "";
    document.getElementById("producto-activo").checked = producto.activo == 1;
    document.getElementById("producto-existencia").disabled = true; // No editar existencia aquí
    document.getElementById("btnGuardar").textContent = "Actualizar Producto";

    // Mostrar imagen actual
    if (producto.url_imagen) {
      const preview = document.getElementById("preview-imagen");
      preview.src = producto.url_imagen;
      preview.style.display = "block";
    }

    document.getElementById("modalProducto").classList.add("active");
  } catch (error) {
    console.error("Error:", error);
    alert("Error al cargar el producto: " + error.message);
  }
}

// Cerrar modal
function cerrarModal() {
  document.getElementById("modalProducto").classList.remove("active");
  document.getElementById("formProducto").reset();
  document.getElementById("preview-imagen").style.display = "none";
}

// Previsualizar imagen
function previsualizarImagen(event) {
  const file = event.target.files[0];
  if (!file) return;

  const reader = new FileReader();
  reader.onload = function (e) {
    const preview = document.getElementById("preview-imagen");
    preview.src = e.target.result;
    preview.style.display = "block";
  };
  reader.readAsDataURL(file);
}

// Guardar producto (crear o actualizar)
async function guardarProducto(e) {
  e.preventDefault();

  const btnGuardar = document.getElementById("btnGuardar");
  const btnTextOriginal = btnGuardar.textContent;
  btnGuardar.disabled = true;
  btnGuardar.textContent = "Guardando...";

  try {
    const formData = new FormData(e.target);

    // Convertir checkbox a valor numérico
    formData.set(
      "activo",
      document.getElementById("producto-activo").checked ? "1" : "0"
    );

    let url, method;

    if (modoEdicion) {
      // Actualizar
      url = `${API_BASE}/productos/actualizar.php`;
      method = "POST";
    } else {
      // Crear
      url = `${API_BASE}/productos/crear.php`;
      method = "POST";
    }

    const response = await fetch(url, {
      method: method,
      body: formData,
    });

    const data = await response.json();

    if (!data.success) {
      throw new Error(data.error || "Error al guardar producto");
    }

    alert(`✅ Producto ${modoEdicion ? "actualizado" : "creado"} exitosamente`);
    cerrarModal();
    cargarProductos();
  } catch (error) {
    console.error("Error:", error);
    alert("❌ Error al guardar: " + error.message);
  } finally {
    btnGuardar.disabled = false;
    btnGuardar.textContent = btnTextOriginal;
  }
}

// Confirmar eliminación/desactivación
function confirmarEliminar(id, nombre, activo) {
  if (activo == 1) {
    // Desactivar
    if (
      confirm(
        `¿Desactivar el producto "${nombre}"?\n\nEl producto ya no aparecerá en el POS pero se mantendrá su historial.`
      )
    ) {
      eliminarProducto(id, false);
    }
  } else {
    // Reactivar
    if (confirm(`¿Reactivar el producto "${nombre}"?`)) {
      reactivarProducto(id);
    }
  }
}

// Eliminar/Desactivar producto
async function eliminarProducto(id, permanente = false) {
  try {
    const response = await fetch(
      `${API_BASE}/productos/eliminar.php?id=${id}&permanente=${
        permanente ? "1" : "0"
      }`,
      {
        method: "DELETE",
      }
    );

    const data = await response.json();

    if (!data.success) {
      throw new Error(data.error || "Error al eliminar producto");
    }

    alert("✅ " + data.message);
    cargarProductos();
  } catch (error) {
    console.error("Error:", error);
    alert("❌ Error: " + error.message);
  }
}

// Reactivar producto
async function reactivarProducto(id) {
  try {
    const formData = new FormData();
    formData.append("id_producto", id);
    formData.append("activo", "1");

    const response = await fetch(`${API_BASE}/productos/actualizar.php`, {
      method: "POST",
      body: formData,
    });

    const data = await response.json();

    if (!data.success) {
      throw new Error(data.error || "Error al reactivar producto");
    }

    alert("✅ Producto reactivado exitosamente");
    cargarProductos();
  } catch (error) {
    console.error("Error:", error);
    alert("❌ Error: " + error.message);
  }
}
