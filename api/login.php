<?php

/**
 * api/login.php
 * Endpoint para inicio de sesión
 * POST: Autenticar usuario y crear sesión
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../includes/guards.php';

// Configurar headers
setCorsHeaders();
requireMethod('POST');

// Obtener datos del request
$data = getJsonInput();

// Validar campos requeridos
validateRequired($data, ['username', 'password']);

$username = sanitizeString($data['username']);
$password = $data['password'];

// Validar que no estén vacíos
if (empty($username) || empty($password)) {
	errorResponse('Usuario y contraseña son requeridos', 400);
}

try {
	// Buscar usuario en la base de datos
	$query = "SELECT id_usuario, username, password, rol, nombre_completo, activo 
              FROM usuarios 
              WHERE username = ? 
              LIMIT 1";

	$result = executeQuery($query, 's', [$username]);

	if (!$result || $result->num_rows === 0) {
		// No revelar si el usuario existe o no (seguridad)
		errorResponse('Credenciales inválidas', 401);
	}

	$user = $result->fetch_assoc();

	// Verificar si el usuario está activo
	if ($user['activo'] != 1) {
		errorResponse('Usuario inactivo. Contacte al administrador.', 403);
	}

	// Verificar contraseña
	if (!password_verify($password, $user['password'])) {
		errorResponse('Credenciales inválidas', 401);
	}

	// Iniciar sesión
	startUserSession($user);

	// Registrar actividad
	logActivity('login', "Usuario {$username} inició sesión");

	// Responder con datos del usuario (sin el password)
	successResponse([
		'user' => [
			'id' => $user['id_usuario'],
			'username' => $user['username'],
			'rol' => $user['rol'],
			'nombre_completo' => $user['nombre_completo']
		],
		'csrf_token' => generateCsrfToken()
	], 'Inicio de sesión exitoso');
} catch (Exception $e) {
	error_log("Error en login: " . $e->getMessage());
	errorResponse('Error en el servidor. Intente nuevamente.', 500);
}
