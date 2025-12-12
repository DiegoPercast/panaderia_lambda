<?php

/**
 * index.php
 * Punto de entrada principal del sistema
 * Redirige según el estado de sesión y rol del usuario
 */

require_once __DIR__ . '/config/session.php';

// Verificar si hay sesión activa
if (!isLoggedIn() || !isSessionValid()) {
	// No hay sesión, redirigir a login
	header('Location: /views/login.html');
	exit;
}

// Hay sesión, redirigir según rol
$user = getSessionUser();
$rol = $user['rol'];

switch ($rol) {
	case 'admin':
		header('Location: /views/admin/dashboard.html');
		break;

	case 'operador':
		header('Location: /views/operador/pos.html');
		break;

	default:
		// Rol desconocido, cerrar sesión y redirigir a login
		destroyUserSession();
		header('Location: /views/login.php');
		break;
}

exit;
