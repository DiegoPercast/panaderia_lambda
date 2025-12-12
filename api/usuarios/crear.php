<?php

/**
 * api/usuarios/crear.php
 * Crea un nuevo usuario en el sistema
 * POST: { username, password, nombre_completo, rol }
 */

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../includes/guards.php';

setCorsHeaders();
requireMethod('POST');
requireAdmin(); // Solo admin puede crear usuarios

try {
	$data = getJsonInput();

	// Validar campos requeridos
	validateRequired($data, ['username', 'password', 'rol']);

	$username = sanitizeString($data['username']);
	$password = $data['password'];
	$nombreCompleto = isset($data['nombre_completo']) ? sanitizeString($data['nombre_completo']) : '';
	$rol = sanitizeString($data['rol']);
	$activo = isset($data['activo']) ? ($data['activo'] ? 1 : 0) : 1;

	// Validar username
	if (strlen($username) < 3) {
		errorResponse('El username debe tener al menos 3 caracteres', 400);
	}

	if (!preg_match('/^[a-zA-Z0-9_]+$/', $username)) {
		errorResponse('El username solo puede contener letras, números y guión bajo', 400);
	}

	// Validar password
	if (strlen($password) < 6) {
		errorResponse('La contraseña debe tener al menos 6 caracteres', 400);
	}

	// Validar rol
	if (!in_array($rol, ['admin', 'operador'])) {
		errorResponse('Rol inválido. Use: admin o operador', 400);
	}

	// Verificar que el username no exista
	$checkQuery = "SELECT id_usuario FROM usuarios WHERE username = ? LIMIT 1";
	$checkResult = executeQuery($checkQuery, 's', [$username]);

	if ($checkResult && $checkResult->num_rows > 0) {
		errorResponse('El username ya está en uso', 400);
	}

	// Hash de la contraseña
	$passwordHash = password_hash($password, PASSWORD_DEFAULT);

	// Insertar usuario
	$insertQuery = "INSERT INTO usuarios (username, password, nombre_completo, rol, activo) 
                    VALUES (?, ?, ?, ?, ?)";

	$result = executeQuery($insertQuery, 'ssssi', [
		$username,
		$passwordHash,
		$nombreCompleto,
		$rol,
		$activo
	]);

	if (!$result) {
		throw new Exception('Error al crear usuario');
	}

	$userId = getLastInsertId();

	// Registrar actividad
	logActivity('crear_usuario', "Usuario creado: $username (rol: $rol)");

	// Respuesta
	successResponse([
		'id_usuario' => $userId,
		'username' => $username,
		'nombre_completo' => $nombreCompleto,
		'rol' => $rol,
		'activo' => $activo
	], 'Usuario creado exitosamente');
} catch (Exception $e) {
	error_log("Error creando usuario: " . $e->getMessage());
	errorResponse('Error al crear usuario: ' . $e->getMessage(), 500);
}
