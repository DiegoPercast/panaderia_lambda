<?php

/**
 * api/ventas/listar.php
 * Lista ventas con paginación y filtros
 * GET: ?page=1&limit=20&fecha_inicio=2024-01-01&fecha_fin=2024-12-31&cajero_id=1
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
	$limit = isset($_GET['limit']) ? max(1, min(1000, intval($_GET['limit']))) : 20;
	$fechaInicio = isset($_GET['fecha_inicio']) ? $_GET['fecha_inicio'] : null;
	$fechaFin = isset($_GET['fecha_fin']) ? $_GET['fecha_fin'] : null;
	$cajeroId = isset($_GET['cajero_id']) ? intval($_GET['cajero_id']) : null;
	$folio = isset($_GET['folio']) ? sanitizeString($_GET['folio']) : null;

	$offset = ($page - 1) * $limit;

	// Construir query base
	$whereConditions = [];
	$params = [];
	$types = '';

	// Filtro por rango de fechas
	if ($fechaInicio && $fechaFin) {
		$whereConditions[] = "DATE(v.fecha_hora) BETWEEN ? AND ?";
		$params[] = $fechaInicio;
		$params[] = $fechaFin;
		$types .= 'ss';
	} elseif ($fechaInicio) {
		$whereConditions[] = "DATE(v.fecha_hora) >= ?";
		$params[] = $fechaInicio;
		$types .= 's';
	} elseif ($fechaFin) {
		$whereConditions[] = "DATE(v.fecha_hora) <= ?";
		$params[] = $fechaFin;
		$types .= 's';
	}

	// Filtro por cajero
	if ($cajeroId) {
		$whereConditions[] = "v.usuario_id = ?";
		$params[] = $cajeroId;
		$types .= 'i';
	}

	// Filtro por folio
	if ($folio) {
		$whereConditions[] = "v.folio LIKE ?";
		$params[] = "%{$folio}%";
		$types .= 's';
	}

	$whereClause = !empty($whereConditions)
		? 'WHERE ' . implode(' AND ', $whereConditions)
		: '';

	// Contar total de registros
	$countQuery = "SELECT COUNT(*) as total FROM ventas v $whereClause";
	$countResult = executeQuery($countQuery, $types, $params);
	$totalRecords = $countResult ? $countResult->fetch_assoc()['total'] : 0;
	$totalPages = ceil($totalRecords / $limit);

	// Obtener ventas
	$query = "SELECT 
                v.id_ventas,
                v.folio,
                v.fecha_hora,
                v.subtotal,
                v.iva,
                v.total,
                u.username as cajero,
                u.nombre_completo as cajero_nombre,
                (SELECT COUNT(*) FROM detalles_ventas dv 
                 WHERE dv.venta_id = v.id_ventas) as num_items
              FROM ventas v
              INNER JOIN usuarios u ON v.usuario_id = u.id_usuario
              $whereClause
              ORDER BY v.fecha_hora DESC
              LIMIT ? OFFSET ?";

	// Agregar parámetros de paginación
	$params[] = $limit;
	$params[] = $offset;
	$types .= 'ii';

	$result = executeQuery($query, $types, $params);

	if (!$result) {
		throw new Exception('Error al obtener ventas');
	}

	$ventas = [];
	while ($row = $result->fetch_assoc()) {
		$ventas[] = [
			'id_ventas' => intval($row['id_ventas']),
			'folio' => $row['folio'],
			'fecha_hora' => $row['fecha_hora'],
			'subtotal' => floatval($row['subtotal']),
			'iva' => floatval($row['iva']),
			'total' => floatval($row['total']),
			'cajero' => $row['cajero_nombre'] ?: $row['cajero'],
			'num_items' => intval($row['num_items'])
		];
	}

	// Calcular totales
	$subtotalTotal = array_sum(array_column($ventas, 'subtotal'));
	$ivaTotal = array_sum(array_column($ventas, 'iva'));
	$totalTotal = array_sum(array_column($ventas, 'total'));

	// Respuesta
	successResponse([
		'ventas' => $ventas,
		'pagination' => [
			'current_page' => $page,
			'total_pages' => $totalPages,
			'total_records' => $totalRecords,
			'limit' => $limit,
			'has_next' => $page < $totalPages,
			'has_prev' => $page > 1
		],
		'totales' => [
			'subtotal' => $subtotalTotal,
			'iva' => $ivaTotal,
			'total' => $totalTotal
		]
	]);
} catch (Exception $e) {
	error_log("Error listando ventas: " . $e->getMessage());
	errorResponse('Error al obtener ventas', 500);
}
