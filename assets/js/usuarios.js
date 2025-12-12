// assets/js/usuarios.js
// Lógica completa del CRUD de Usuarios

const API_BASE = "/api";
let searchQuery = "";
let filtroRol = "all";
let filtroEstado = "1";
let modoEdicion = false;
let usuarioEditando = null;

// Inicialización
document.addEventListener("DOMContentLoaded", async () => {
  await verificarSesion();
  await cargarUsuarios();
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
      alert("Acceso denegado. Solo administradores pueden gestionar usuarios.");
      window.location.href = "/views/admin/dashboard.html";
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
      cargarUsuarios();
    }, 500);
  });

  // Filtros
  document.getElementById("filtroRol").addEventListener("change", (e) => {
    filtroRol = e.target.value;
    cargarUsuarios();
  });

  document.getElementById("filtroEstado").addEventListener("change", (e) => {
    filtroEstado = e.target.value;
    cargarUsuarios();
  });

  // Formulario
  document
    .getElementById("formUsuario")
    .addEventListener("submit", guardarUsuario);
}

// Cargar usuarios
async function cargarUsuarios() {
  const tbody = document.getElementById("tablaUsuarios");

  try {
    const params = new URLSearchParams({
      limit: 100,
      rol: filtroRol,
      activo: filtroEstado,
    });

    if (searchQuery) {
      params.append("q", searchQuery);
    }

    const response = await fetch(`${API_BASE}/usuarios/listar.php?${params}`);
    const data = await response.json();

    if (!data.success) {
      throw new Error(data.error || "Error al cargar usuarios");
    }

    const usuarios = data.data.usuarios;
    const stats = data.data.estadisticas;

    // Actualizar estadísticas
    document.getElementById("stat-total").textContent = stats.total;
    document.getElementById("stat-admin").textContent = stats.total_admin;
    document.getElementById("stat-operador").textContent = stats.total_operador;
    document.getElementById("stat-activos").textContent = stats.total_activos;

    renderizarUsuarios(usuarios);
  } catch (error) {
    console.error("Error:", error);
    tbody.innerHTML = `
            <tr>
                <td colspan="6" style="text-align:center;padding:40px;color:red;">
                    Error al cargar usuarios: ${error.message}
                </td>
            </tr>
        `;
  }
}

// Renderizar usuarios en tabla
function renderizarUsuarios(usuarios) {
  const tbody = document.getElementById("tablaUsuarios");

  if (usuarios.length === 0) {
    tbody.innerHTML = `
            <tr>
                <td colspan="6" style="text-align:center;padding:40px;color:#999;">
                    No se encontraron usuarios
                </td>
            </tr>
        `;
    return;
  }

  tbody.innerHTML = usuarios
    .map(
      (u) => `
        <tr>
            <td><strong>${u.username}</strong></td>
            <td>${u.nombre_completo || "-"}</td>
            <td>
                <span class="badge ${
                  u.rol === "admin" ? "badge-primary" : "badge-secondary"
                }">
                    ${u.rol === "admin" ? "👑 Admin" : "👤 Operador"}
                </span>
            </td>
            <td>
                <span class="badge ${
                  u.activo == 1 ? "badge-success" : "badge-secondary"
                }">
                    ${u.activo == 1 ? "✓ Activo" : "✗ Inactivo"}
                </span>
            </td>
            <td>${formatearFecha(u.fecha_creacion)}</td>
            <td>
                <div class="actions-cell">
                    <button class="btn btn-primary btn-sm" onclick="abrirModalEditar(${
                      u.id_usuario
                    })">
                        ✏️ Editar
                    </button>
                    <button class="btn btn-${
                      u.activo == 1 ? "warning" : "success"
                    } btn-sm" 
                            onclick="toggleEstadoUsuario(${u.id_usuario}, '${
        u.username
      }', ${u.activo})">
                        ${u.activo == 1 ? "🔒 Desactivar" : "🔓 Activar"}
                    </button>
                </div>
            </td>
        </tr>
    `
    )
    .join("");
}

// Formatear fecha
function formatearFecha(fechaStr) {
  const fecha = new Date(fechaStr);
  return fecha.toLocaleDateString("es-MX", {
    year: "numeric",
    month: "short",
    day: "numeric",
  });
}

// Abrir modal para nuevo usuario
function abrirModalNuevo() {
  modoEdicion = false;
  usuarioEditando = null;

  document.getElementById("modalTitulo").textContent = "Nuevo Usuario";
  document.getElementById("formUsuario").reset();
  document.getElementById("usuario-id").value = "";
  document.getElementById("usuario-activo").checked = true;
  document.getElementById("labelPassword").textContent = "Contraseña *";
  document.getElementById("usuario-password").required = true;
  document.getElementById("btnGuardar").textContent = "Crear Usuario";
  document.getElementById("infoEdicion").style.display = "none";
  document.getElementById("warningAdmin").style.display = "none";

  document.getElementById("modalUsuario").classList.add("active");
}

// Abrir modal para editar usuario
async function abrirModalEditar(id) {
  try {
    // Buscar usuario en la lista actual (ya lo tenemos cargado)
    const response = await fetch(`${API_BASE}/usuarios/listar.php?limit=1000`);
    const data = await response.json();

    if (!data.success) {
      throw new Error("Error al cargar usuario");
    }

    const usuario = data.data.usuarios.find((u) => u.id_usuario === id);

    if (!usuario) {
      throw new Error("Usuario no encontrado");
    }

    modoEdicion = true;
    usuarioEditando = usuario;

    document.getElementById("modalTitulo").textContent = "Editar Usuario";
    document.getElementById("usuario-id").value = usuario.id_usuario;
    document.getElementById("usuario-username").value = usuario.username;
    document.getElementById("usuario-nombre").value =
      usuario.nombre_completo || "";
    document.getElementById("usuario-rol").value = usuario.rol;
    document.getElementById("usuario-activo").checked = usuario.activo == 1;
    document.getElementById("usuario-password").value = "";
    document.getElementById("usuario-password").required = false;
    document.getElementById("labelPassword").textContent =
      "Contraseña (dejar vacío para no cambiar)";
    document.getElementById("btnGuardar").textContent = "Actualizar Usuario";
    document.getElementById("infoEdicion").style.display = "block";

    // Advertencia si es admin
    if (usuario.rol === "admin") {
      document.getElementById("warningAdmin").style.display = "block";
    } else {
      document.getElementById("warningAdmin").style.display = "none";
    }

    document.getElementById("modalUsuario").classList.add("active");
  } catch (error) {
    console.error("Error:", error);
    alert("Error al cargar usuario: " + error.message);
  }
}

// Cerrar modal
function cerrarModal() {
  document.getElementById("modalUsuario").classList.remove("active");
  document.getElementById("formUsuario").reset();
}

// Toggle visibilidad de contraseña
function togglePassword() {
  const input = document.getElementById("usuario-password");
  input.type = input.type === "password" ? "text" : "password";
}

// Guardar usuario (crear o actualizar)
async function guardarUsuario(e) {
  e.preventDefault();

  const btnGuardar = document.getElementById("btnGuardar");
  const btnTextOriginal = btnGuardar.textContent;
  btnGuardar.disabled = true;
  btnGuardar.textContent = "Guardando...";

  try {
    const username = document.getElementById("usuario-username").value.trim();
    const password = document.getElementById("usuario-password").value;
    const nombreCompleto = document
      .getElementById("usuario-nombre")
      .value.trim();
    const rol = document.getElementById("usuario-rol").value;
    const activo = document.getElementById("usuario-activo").checked;

    // Validaciones
    if (!username || username.length < 3) {
      throw new Error("El username debe tener al menos 3 caracteres");
    }

    if (!modoEdicion && !password) {
      throw new Error("La contraseña es requerida");
    }

    if (password && password.length < 6) {
      throw new Error("La contraseña debe tener al menos 6 caracteres");
    }

    if (!rol) {
      throw new Error("Debe seleccionar un rol");
    }

    // Preparar datos
    const data = {
      username,
      nombre_completo: nombreCompleto,
      rol,
      activo,
    };

    if (password) {
      data.password = password;
    }

    let url, method;

    if (modoEdicion) {
      // Actualizar
      data.id_usuario = parseInt(document.getElementById("usuario-id").value);
      url = `${API_BASE}/usuarios/actualizar.php`;
      method = "POST";
    } else {
      // Crear
      url = `${API_BASE}/usuarios/crear.php`;
      method = "POST";
    }

    const response = await fetch(url, {
      method: method,
      headers: {
        "Content-Type": "application/json",
      },
      body: JSON.stringify(data),
    });

    const result = await response.json();

    if (!result.success) {
      throw new Error(result.error || "Error al guardar usuario");
    }

    alert(`✅ Usuario ${modoEdicion ? "actualizado" : "creado"} exitosamente`);
    cerrarModal();
    cargarUsuarios();
  } catch (error) {
    console.error("Error:", error);
    alert("❌ Error: " + error.message);
  } finally {
    btnGuardar.disabled = false;
    btnGuardar.textContent = btnTextOriginal;
  }
}

// Toggle estado del usuario (activar/desactivar)
async function toggleEstadoUsuario(id, username, activoActual) {
  const accion = activoActual == 1 ? "desactivar" : "activar";

  if (
    !confirm(
      `¿${
        accion === "desactivar" ? "Desactivar" : "Activar"
      } al usuario "${username}"?`
    )
  ) {
    return;
  }

  try {
    if (activoActual == 1) {
      // Desactivar
      const response = await fetch(
        `${API_BASE}/usuarios/eliminar.php?id=${id}&permanente=0`,
        {
          method: "DELETE",
        }
      );

      const data = await response.json();

      if (!data.success) {
        throw new Error(data.error || "Error al desactivar usuario");
      }

      alert("✅ Usuario desactivado exitosamente");
    } else {
      // Activar (actualizar activo = 1)
      const response = await fetch(`${API_BASE}/usuarios/actualizar.php`, {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
        },
        body: JSON.stringify({
          id_usuario: id,
          activo: true,
        }),
      });

      const data = await response.json();

      if (!data.success) {
        throw new Error(data.error || "Error al activar usuario");
      }

      alert("✅ Usuario activado exitosamente");
    }

    cargarUsuarios();
  } catch (error) {
    console.error("Error:", error);
    alert("❌ Error: " + error.message);
  }
}
