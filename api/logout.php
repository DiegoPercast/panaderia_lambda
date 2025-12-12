<?php

/**
 * api/logout.php
 * Endpoint para cerrar sesión
 * POST: Destruir sesión del usuario
 */

require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../includes/guards.php';

// Configurar headers
setCorsHeaders();
requireMethod('POST');
requireAuth();

try {
	$username = getSessionUsername();

	// Registrar actividad antes de destruir la sesión
	logActivity('logout', "Usuario {$username} cerró sesión");

	// Destruir sesión
	destroyUserSession();

	// Responder
	jsonResponse([
		'success' => true,
		'message' => 'Sesión cerrada correctamente'
	], 200);
} catch (Exception $e) {
	error_log("Error en logout: " . $e->getMessage());
	errorResponse('Error al cerrar sesión', 500);
}
