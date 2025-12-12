<?php

/**
 * api/usuarios/actualizar.php
 * Actualiza un usuario existente
 * PUT/POST: { id_usuario, username?, nombre_completo?, rol?, password?, activo? }
 */

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../includes/guards.php';

setCorsHeaders();
requireMethod(['PUT', 'POST']);
requireAdmin(); // Solo admin puede actualizar usuarios

try {
	$data = getJsonInput();

	// Validar ID
	validateRequired($data, ['id_usuario']);
	$userId = intval($data['id_usuario']);

	// Verificar que el usuario existe
	$checkQuery = "SELECT id_usuario, username FROM usuarios WHERE id_usuario = ? LIMIT 1";
	$checkResult = executeQuery($checkQuery, 'i', [$userId]);

	if (!$checkResult || $checkResult->num_rows === 0) {
		errorResponse('Usuario no encontrado', 404);
	}

	$usuarioActual = $checkResult->fetch_assoc();

	// Prevenir que el admin se desactive a sí mismo
	$currentUserId = getSessionUserId();
	if ($userId == $currentUserId && isset($data['activo']) && !$data['activo']) {
		errorResponse('No puede desactivarse a sí mismo', 400);
	}

	// Construir UPDATE
	$updates = [];
	$params = [];
	$types = '';

	// Username
	if (isset($data['username']) && !empty($data['username'])) {
		$username = sanitizeString($data['username']);

		if (strlen($username) < 3) {
			errorResponse('El username debe tener al menos 3 caracteres', 400);
		}

		if (!preg_match('/^[a-zA-Z0-9_]+$/', $username)) {
			errorResponse('El username solo puede contener letras, números y guión bajo', 400);
		}

		// Verificar que no exista otro usuario con ese username
		$checkUsernameQuery = "SELECT id_usuario FROM usuarios 
                               WHERE username = ? AND id_usuario != ? 
                               LIMIT 1";
		$checkUsernameResult = executeQuery($checkUsernameQuery, 'si', [$username, $userId]);

		if ($checkUsernameResult && $checkUsernameResult->num_rows > 0) {
			errorResponse('El username ya está en uso por otro usuario', 400);
		}

		$updates[] = "username = ?";
		$params[] = $username;
		$types .= 's';
	}

	// Nombre completo
	if (isset($data['nombre_completo'])) {
		$updates[] = "nombre_completo = ?";
		$params[] = sanitizeString($data['nombre_completo']);
		$types .= 's';
	}

	// Rol
	if (isset($data['rol']) && !empty($data['rol'])) {
		$rol = sanitizeString($data['rol']);

		if (!in_array($rol, ['admin', 'operador'])) {
			errorResponse('Rol inválido. Use: admin o operador', 400);
		}

		// Prevenir que el último admin se convierta en operador
		if ($rol === 'operador') {
			$countAdminsQuery = "SELECT COUNT(*) as total FROM usuarios WHERE rol = 'admin' AND activo = 1";
			$countAdminsResult = executeQuery($countAdminsQuery);
			$totalAdmins = $countAdminsResult->fetch_assoc()['total'];

			if ($totalAdmins <= 1 && $usuarioActual['username'] !== 'admin') {
				errorResponse('Debe haber al menos un administrador activo en el sistema', 400);
			}
		}

		$updates[] = "rol = ?";
		$params[] = $rol;
		$types .= 's';
	}

	// Contraseña (opcional)
	if (isset($data['password']) && !empty($data['password'])) {
		$password = $data['password'];

		if (strlen($password) < 6) {
			errorResponse('La contraseña debe tener al menos 6 caracteres', 400);
		}

		$updates[] = "password = ?";
		$params[] = password_hash($password, PASSWORD_DEFAULT);
		$types .= 's';
	}

	// Activo
	if (isset($data['activo'])) {
		$activo = $data['activo'] ? 1 : 0;

		// Prevenir desactivar al último admin
		if ($activo === 0) {
			$checkQuery = "SELECT rol FROM usuarios WHERE id_usuario = ? LIMIT 1";
			$checkResult = executeQuery($checkQuery, 'i', [$userId]);
			$usuario = $checkResult->fetch_assoc();

			if ($usuario['rol'] === 'admin') {
				$countAdminsQuery = "SELECT COUNT(*) as total 
                                    FROM usuarios 
                                    WHERE rol = 'admin' AND activo = 1";
				$countAdminsResult = executeQuery($countAdminsQuery);
				$totalAdmins = $countAdminsResult->fetch_assoc()['total'];

				if ($totalAdmins <= 1) {
					errorResponse('No puede desactivar al último administrador del sistema', 400);
				}
			}
		}

		$updates[] = "activo = ?";
		$params[] = $activo;
		$types .= 'i';
	}

	// Si no hay campos para actualizar
	if (empty($updates)) {
		errorResponse('No hay campos para actualizar', 400);
	}

	// Ejecutar UPDATE
	$updateQuery = "UPDATE usuarios SET " . implode(', ', $updates) . " WHERE id_usuario = ?";
	$params[] = $userId;
	$types .= 'i';

	$updateResult = executeQuery($updateQuery, $types, $params);

	if (!$updateResult) {
		throw new Exception('Error al actualizar usuario');
	}

	// Obtener usuario actualizado
	$getUserQuery = "SELECT 
                      id_usuario,
                      username,
                      nombre_completo,
                      rol,
                      activo,
                      fecha_creacion
                     FROM usuarios
                     WHERE id_usuario = ?
                     LIMIT 1";

	$userResult = executeQuery($getUserQuery, 'i', [$userId]);
	$usuario = $userResult->fetch_assoc();

	// Registrar actividad
	logActivity('actualizar_usuario', "Usuario actualizado: {$usuario['username']}");

	// Respuesta
	successResponse($usuario, 'Usuario actualizado exitosamente');
} catch (Exception $e) {
	error_log("Error actualizando usuario: " . $e->getMessage());
	errorResponse('Error al actualizar usuario: ' . $e->getMessage(), 500);
}
