<?php

/**
 * api/verify-session.php
 * Verifica si hay una sesión activa y retorna los datos del usuario
 * GET: Obtener información de la sesión actual
 */

require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../includes/guards.php';

// Configurar headers
setCorsHeaders();
requireMethod('GET');

// Verificar si hay sesión activa
if (isLoggedIn() && isSessionValid()) {
	$user = getSessionUser();

	successResponse([
		'authenticated' => true,
		'user' => [
			'id' => $user['id'],
			'username' => $user['username'],
			'rol' => $user['rol'],
			'nombre_completo' => $user['nombre_completo']
		],
		'csrf_token' => generateCsrfToken()
	]);
} else {
	jsonResponse([
		'success' => true,
		'authenticated' => false,
		'user' => null
	], 200);
}
