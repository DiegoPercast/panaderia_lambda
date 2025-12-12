const API_BASE = "/api";

const loginForm = document.getElementById("loginForm");
const btnLogin = document.getElementById("btnLogin");
const alertBox = document.getElementById("alert");

// Verificar si ya hay sesión activa
checkSession();

async function checkSession() {
  try {
    const response = await fetch(`${API_BASE}/verify-session.php`);
    const data = await response.json();

    if (data.authenticated) {
      // Ya hay sesión, redirigir según rol
      redirectByRole(data.user.rol);
    }
  } catch (error) {
    console.log("No hay sesión activa");
  }
}

loginForm.addEventListener("submit", async (e) => {
  e.preventDefault();

  const username = document.getElementById("username").value.trim();
  const password = document.getElementById("password").value;

  if (!username || !password) {
    showAlert("Por favor complete todos los campos", "error");
    return;
  }

  // Deshabilitar botón y mostrar loader
  btnLogin.disabled = true;
  btnLogin.innerHTML = '<span class="loader"></span> Iniciando sesión...';
  hideAlert();

  try {
    const response = await fetch(`${API_BASE}/login.php`, {
      method: "POST",
      headers: {
        "Content-Type": "application/json",
      },
      body: JSON.stringify({ username, password }),
    });

    const data = await response.json();

    if (data.success) {
      showAlert("¡Bienvenido! Redirigiendo...", "success");

      // Guardar token CSRF
      if (data.data.csrf_token) {
        sessionStorage.setItem("csrf_token", data.data.csrf_token);
      }

      // Redirigir según rol después de 1 segundo
      setTimeout(() => {
        redirectByRole(data.data.user.rol);
      }, 1000);
    } else {
      showAlert(data.error || "Error al iniciar sesión", "error");
      btnLogin.disabled = false;
      btnLogin.innerHTML = "Iniciar Sesión";
    }
  } catch (error) {
    console.error("Error:", error);
    showAlert("Error de conexión. Verifique su red.", "error");
    btnLogin.disabled = false;
    btnLogin.innerHTML = "Iniciar Sesión";
  }
});

function redirectByRole(rol) {
  if (rol === "admin") {
    window.location.href = "/views/admin/dashboard.html";
  } else if (rol === "operador") {
    window.location.href = "/views/operador/pos.html";
  } else {
    window.location.href = "/index.php";
  }
}

function showAlert(message, type) {
  alertBox.textContent = message;
  alertBox.className = `alert alert-${type}`;
  alertBox.style.display = "block";
}

function hideAlert() {
  alertBox.style.display = "none";
}

// Focus automático en el campo de usuario
document.getElementById("username").focus();
