<?php

/**
 * api/usuarios/eliminar.php
 * Elimina o desactiva un usuario
 * DELETE: ?id=123&permanente=0
 */

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../includes/guards.php';

setCorsHeaders();
requireMethod('DELETE');
requireAdmin(); // Solo admin puede eliminar usuarios

try {
	// Validar ID
	if (!isset($_GET['id']) || empty($_GET['id'])) {
		errorResponse('ID de usuario requerido', 400);
	}

	$userId = intval($_GET['id']);
	$permanente = isset($_GET['permanente']) && $_GET['permanente'] == '1';

	// Verificar que el usuario existe
	$checkQuery = "SELECT id_usuario, username, rol FROM usuarios WHERE id_usuario = ? LIMIT 1";
	$checkResult = executeQuery($checkQuery, 'i', [$userId]);

	if (!$checkResult || $checkResult->num_rows === 0) {
		errorResponse('Usuario no encontrado', 404);
	}

	$usuario = $checkResult->fetch_assoc();

	// Prevenir que el usuario se elimine a sí mismo
	$currentUserId = getSessionUserId();
	if ($userId == $currentUserId) {
		errorResponse('No puede eliminar su propia cuenta', 400);
	}

	// Verificar si el usuario tiene actividad (ventas, compras)
	$actividadQuery = "SELECT 
                        (SELECT COUNT(*) FROM ventas WHERE usuario_id = ?) as ventas,
                        (SELECT COUNT(*) FROM compras WHERE usuario_id = ?) as compras";

	$actividadResult = executeQuery($actividadQuery, 'ii', [$userId, $userId]);
	$actividad = $actividadResult->fetch_assoc();

	$tieneActividad = ($actividad['ventas'] > 0 || $actividad['compras'] > 0);

	// Si tiene actividad, solo se puede desactivar
	if ($permanente && $tieneActividad) {
		errorResponse(
			'No se puede eliminar permanentemente. El usuario tiene ' .
				($actividad['ventas'] > 0 ? "{$actividad['ventas']} ventas" : '') .
				($actividad['ventas'] > 0 && $actividad['compras'] > 0 ? ' y ' : '') .
				($actividad['compras'] > 0 ? "{$actividad['compras']} compras" : '') . '. ' .
				'Se recomienda desactivarlo en su lugar.',
			400
		);
	}

	// Prevenir eliminar al último admin
	if ($usuario['rol'] === 'admin') {
		$countAdminsQuery = "SELECT COUNT(*) as total 
                            FROM usuarios 
                            WHERE rol = 'admin' AND activo = 1";
		$countAdminsResult = executeQuery($countAdminsQuery);
		$totalAdmins = $countAdminsResult->fetch_assoc()['total'];

		if ($totalAdmins <= 1) {
			errorResponse('No puede eliminar al último administrador del sistema', 400);
		}
	}

	if ($permanente) {
		// ELIMINACIÓN PERMANENTE (solo si no tiene actividad)
		$deleteQuery = "DELETE FROM usuarios WHERE id_usuario = ?";
		$deleteResult = executeQuery($deleteQuery, 'i', [$userId]);

		if (!$deleteResult) {
			throw new Exception('Error al eliminar usuario');
		}

		logActivity('eliminar_usuario_permanente', "Usuario eliminado: {$usuario['username']}");

		successResponse([
			'id' => $userId,
			'tipo' => 'eliminacion_permanente'
		], 'Usuario eliminado permanentemente');
	} else {
		// DESACTIVACIÓN (soft delete)
		$desactivarQuery = "UPDATE usuarios SET activo = 0 WHERE id_usuario = ?";
		$desactivarResult = executeQuery($desactivarQuery, 'i', [$userId]);

		if (!$desactivarResult) {
			throw new Exception('Error al desactivar usuario');
		}

		logActivity('desactivar_usuario', "Usuario desactivado: {$usuario['username']}");

		successResponse([
			'id' => $userId,
			'tipo' => 'desactivacion',
			'activo' => 0
		], 'Usuario desactivado exitosamente');
	}
} catch (Exception $e) {
	error_log("Error eliminando usuario: " . $e->getMessage());
	errorResponse('Error al eliminar usuario: ' . $e->getMessage(), 500);
}
