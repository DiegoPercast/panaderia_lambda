<?php

/**
 * config/session.php
 * Configuración segura de sesiones PHP
 * Panadería Lambda
 */

// Configuración de sesión segura
ini_set('session.cookie_httponly', 1);  // Previene acceso via JavaScript
ini_set('session.use_only_cookies', 1);  // Solo usar cookies
ini_set('session.cookie_samesite', 'Strict');  // Protección CSRF

// Iniciar sesión si no está iniciada
if (session_status() === PHP_SESSION_NONE) {
	session_start();
}

/**
 * Inicia sesión para un usuario
 * @param array $user Datos del usuario (id, username, rol)
 * @return bool True si se inició correctamente
 */
function startUserSession($user)
{
	// Regenerar ID de sesión para prevenir fijación de sesión
	session_regenerate_id(true);

	// Guardar datos del usuario en sesión
	$_SESSION['user'] = [
		'id' => $user['id_usuario'],
		'username' => $user['username'],
		'rol' => $user['rol'],
		'nombre_completo' => $user['nombre_completo'] ?? $user['username'],
		'login_time' => time()
	];

	// Token CSRF
	$_SESSION['csrf_token'] = bin2hex(random_bytes(32));

	return true;
}

/**
 * Verifica si hay una sesión activa
 * @return bool True si hay sesión activa
 */
function isLoggedIn()
{
	return isset($_SESSION['user']) && isset($_SESSION['user']['id']);
}

/**
 * Obtiene los datos del usuario en sesión
 * @return array|null Datos del usuario o null
 */
function getSessionUser()
{
	return $_SESSION['user'] ?? null;
}

/**
 * Obtiene el ID del usuario en sesión
 * @return int|null ID del usuario o null
 */
function getSessionUserId()
{
	return $_SESSION['user']['id'] ?? null;
}

/**
 * Obtiene el rol del usuario en sesión
 * @return string|null Rol del usuario o null
 */
function getSessionUserRole()
{
	return $_SESSION['user']['rol'] ?? null;
}

/**
 * Obtiene el nombre de usuario en sesión
 * @return string|null Username o null
 */
function getSessionUsername()
{
	return $_SESSION['user']['username'] ?? null;
}

/**
 * Verifica si el usuario tiene un rol específico
 * @param string $rol Rol a verificar ('admin' o 'operador')
 * @return bool True si tiene el rol
 */
function hasRole($rol)
{
	$userRole = getSessionUserRole();
	return $userRole === $rol;
}

/**
 * Verifica si el usuario es administrador
 * @return bool True si es admin
 */
function isAdmin()
{
	return hasRole('admin');
}

/**
 * Verifica si el usuario es operador
 * @return bool True si es operador
 */
function isOperator()
{
	return hasRole('operador');
}

/**
 * Cierra la sesión del usuario
 * @return bool True si se cerró correctamente
 */
function destroyUserSession()
{
	// Limpiar todas las variables de sesión
	$_SESSION = [];

	// Eliminar la cookie de sesión
	if (isset($_COOKIE[session_name()])) {
		setcookie(
			session_name(),
			'',
			time() - 3600,
			'/',
			'',
			false,
			true
		);
	}

	// Destruir la sesión
	return session_destroy();
}

/**
 * Genera un token CSRF
 * @return string Token CSRF
 */
function generateCsrfToken()
{
	if (!isset($_SESSION['csrf_token'])) {
		$_SESSION['csrf_token'] = bin2hex(random_bytes(32));
	}
	return $_SESSION['csrf_token'];
}

/**
 * Verifica un token CSRF
 * @param string $token Token a verificar
 * @return bool True si el token es válido
 */
function verifyCsrfToken($token)
{
	return isset($_SESSION['csrf_token']) &&
		hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Verifica la validez de la sesión (tiempo de expiración)
 * @param int $maxLifetime Tiempo máximo en segundos (por defecto 2 horas)
 * @return bool True si la sesión es válida
 */
function isSessionValid($maxLifetime = 7200)
{
	if (!isLoggedIn()) {
		return false;
	}

	$loginTime = $_SESSION['user']['login_time'] ?? 0;
	$currentTime = time();

	// Verificar si la sesión ha expirado
	if (($currentTime - $loginTime) > $maxLifetime) {
		destroyUserSession();
		return false;
	}

	return true;
}

/**
 * Actualiza el tiempo de última actividad
 */
function updateSessionActivity()
{
	if (isLoggedIn()) {
		$_SESSION['user']['last_activity'] = time();
	}
}
