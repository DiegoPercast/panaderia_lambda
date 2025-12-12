<?php

/**
 * api/usuarios/listar.php
 * Lista usuarios con paginación y filtros
 * GET: ?page=1&limit=20&q=busqueda&rol=admin|operador&activo=1
 */

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../includes/guards.php';

setCorsHeaders();
requireMethod('GET');
requireAdmin(); // Solo admin puede ver usuarios

try {
	// Obtener parámetros
	$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
	$limit = isset($_GET['limit']) ? max(1, min(100, intval($_GET['limit']))) : 20;
	$search = isset($_GET['q']) ? sanitizeString($_GET['q']) : '';
	$rol = isset($_GET['rol']) ? $_GET['rol'] : 'all';
	$activo = isset($_GET['activo']) ? $_GET['activo'] : 'all';

	$offset = ($page - 1) * $limit;

	// Construir WHERE
	$whereConditions = [];
	$params = [];
	$types = '';

	// Filtro de búsqueda
	if (!empty($search)) {
		$whereConditions[] = "(username LIKE ? OR nombre_completo LIKE ?)";
		$searchParam = "%{$search}%";
		$params[] = $searchParam;
		$params[] = $searchParam;
		$types .= 'ss';
	}

	// Filtro de rol
	if ($rol !== 'all' && in_array($rol, ['admin', 'operador'])) {
		$whereConditions[] = "rol = ?";
		$params[] = $rol;
		$types .= 's';
	}

	// Filtro de activo
	if ($activo !== 'all') {
		$whereConditions[] = "activo = ?";
		$params[] = ($activo == '1') ? 1 : 0;
		$types .= 'i';
	}

	$whereClause = !empty($whereConditions)
		? 'WHERE ' . implode(' AND ', $whereConditions)
		: '';

	// Contar total
	$countQuery = "SELECT COUNT(*) as total FROM usuarios $whereClause";
	$countResult = executeQuery($countQuery, $types, $params);
	$totalRecords = $countResult ? $countResult->fetch_assoc()['total'] : 0;
	$totalPages = ceil($totalRecords / $limit);

	// Obtener usuarios
	$query = "SELECT 
                id_usuario,
                username,
                nombre_completo,
                rol,
                activo,
                fecha_creacion
              FROM usuarios
              $whereClause
              ORDER BY fecha_creacion DESC
              LIMIT ? OFFSET ?";

	$params[] = $limit;
	$params[] = $offset;
	$types .= 'ii';

	$result = executeQuery($query, $types, $params);

	if (!$result) {
		throw new Exception('Error al obtener usuarios');
	}

	$usuarios = [];
	while ($row = $result->fetch_assoc()) {
		// No incluir la contraseña en la respuesta
		$usuarios[] = [
			'id_usuario' => intval($row['id_usuario']),
			'username' => $row['username'],
			'nombre_completo' => $row['nombre_completo'],
			'rol' => $row['rol'],
			'activo' => intval($row['activo']),
			'fecha_creacion' => $row['fecha_creacion']
		];
	}

	// Estadísticas rápidas
	$statsQuery = "SELECT 
                    COUNT(*) as total,
                    SUM(CASE WHEN rol = 'admin' THEN 1 ELSE 0 END) as total_admin,
                    SUM(CASE WHEN rol = 'operador' THEN 1 ELSE 0 END) as total_operador,
                    SUM(CASE WHEN activo = 1 THEN 1 ELSE 0 END) as total_activos
                   FROM usuarios";

	$statsResult = executeQuery($statsQuery);
	$stats = $statsResult ? $statsResult->fetch_assoc() : null;

	// Respuesta
	successResponse([
		'usuarios' => $usuarios,
		'pagination' => [
			'current_page' => $page,
			'total_pages' => $totalPages,
			'total_records' => $totalRecords,
			'limit' => $limit,
			'has_next' => $page < $totalPages,
			'has_prev' => $page > 1
		],
		'estadisticas' => [
			'total' => intval($stats['total']),
			'total_admin' => intval($stats['total_admin']),
			'total_operador' => intval($stats['total_operador']),
			'total_activos' => intval($stats['total_activos'])
		]
	]);
} catch (Exception $e) {
	error_log("Error listando usuarios: " . $e->getMessage());
	errorResponse('Error al obtener usuarios', 500);
}
