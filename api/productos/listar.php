<?php

/**
 * api/productos/listar.php
 * Lista productos con paginación y búsqueda
 * GET: ?page=1&limit=20&q=busqueda&activo=1
 */

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../includes/guards.php';

setCorsHeaders();
requireMethod('GET');
requireAuth();

try {
	// Obtener parámetros
	$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
	$limit = isset($_GET['limit']) ? max(1, min(100, intval($_GET['limit']))) : 20;
	$search = isset($_GET['q']) ? sanitizeString($_GET['q']) : '';
	$activo = isset($_GET['activo']) ? $_GET['activo'] : 'all';

	$offset = ($page - 1) * $limit;

	// Construir query base
	$whereConditions = [];
	$params = [];
	$types = '';

	// Filtro de búsqueda
	if (!empty($search)) {
		$whereConditions[] = "(p.codigo LIKE ? OR p.nombre LIKE ?)";
		$searchParam = "%{$search}%";
		$params[] = $searchParam;
		$params[] = $searchParam;
		$types .= 'ss';
	}

	// Filtro de activo
	if ($activo !== 'all') {
		$whereConditions[] = "p.activo = ?";
		$params[] = ($activo == '1') ? 1 : 0;
		$types .= 'i';
	}

	$whereClause = !empty($whereConditions)
		? 'WHERE ' . implode(' AND ', $whereConditions)
		: '';

	// Contar total de registros
	$countQuery = "SELECT COUNT(*) as total 
                   FROM productos p 
                   $whereClause";

	$countResult = executeQuery($countQuery, $types, $params);
	$totalRecords = $countResult->fetch_assoc()['total'];
	$totalPages = ceil($totalRecords / $limit);

	// Obtener productos
	$query = "SELECT 
                p.id_producto,
                p.codigo,
                p.nombre,
                p.precio,
                p.descripcion,
                p.activo,
                COALESCE(e.cantidad, 0) as existencia,
                (SELECT COUNT(*) FROM imagenes_producto ip 
                 WHERE ip.producto_id = p.id_producto) as total_imagenes,
                (SELECT ip.id FROM imagenes_producto ip 
                 WHERE ip.producto_id = p.id_producto AND ip.es_principal = 1 
                 LIMIT 1) as imagen_principal_id
              FROM productos p
              LEFT JOIN existencias e ON p.id_producto = e.producto_id
              $whereClause
              ORDER BY p.nombre ASC
              LIMIT ? OFFSET ?";

	// Agregar parámetros de paginación
	$params[] = $limit;
	$params[] = $offset;
	$types .= 'ii';

	$result = executeQuery($query, $types, $params);

	if (!$result) {
		throw new Exception('Error al obtener productos');
	}

	$productos = [];
	while ($row = $result->fetch_assoc()) {
		$row['tiene_imagen'] = $row['total_imagenes'] > 0;
		$row['url_imagen'] = $row['imagen_principal_id']
			? "/api/img.php?id=" . $row['imagen_principal_id']
			: null;
		$productos[] = $row;
	}

	// Respuesta
	successResponse([
		'productos' => $productos,
		'pagination' => [
			'current_page' => $page,
			'total_pages' => $totalPages,
			'total_records' => $totalRecords,
			'limit' => $limit,
			'has_next' => $page < $totalPages,
			'has_prev' => $page > 1
		]
	]);
} catch (Exception $e) {
	error_log("Error listando productos: " . $e->getMessage());
	errorResponse('Error al obtener productos', 500);
}
