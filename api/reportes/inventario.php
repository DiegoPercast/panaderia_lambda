<?php

/**
 * api/reportes/inventario.php
 * Genera reporte de inventario actual con opción CSV
 * GET: ?q=busqueda&activo=1&formato=json|csv
 */

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../includes/guards.php';

setCorsHeaders();
requireMethod('GET');
requireAuth();

try {
	// Obtener parámetros
	$search = isset($_GET['q']) ? sanitizeString($_GET['q']) : '';
	$activo = isset($_GET['activo']) ? $_GET['activo'] : 'all';
	$formato = isset($_GET['formato']) ? $_GET['formato'] : 'json';

	// Construir WHERE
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

	// Query principal
	$query = "SELECT 
                p.id_producto,
                p.codigo,
                p.nombre,
                p.precio,
                p.descripcion,
                COALESCE(e.cantidad, 0) as existencia,
                p.activo,
                (p.precio * COALESCE(e.cantidad, 0)) as valor_stock
              FROM productos p
              LEFT JOIN existencias e ON p.id_producto = e.producto_id
              $whereClause
              ORDER BY p.nombre ASC";

	$result = executeQuery($query, $types, $params);

	if (!$result) {
		throw new Exception('Error al obtener inventario');
	}

	$productos = [];
	$totalProductos = 0;
	$totalExistencias = 0;
	$valorTotal = 0;

	while ($row = $result->fetch_assoc()) {
		$producto = [
			'id' => intval($row['id_producto']),
			'codigo' => $row['codigo'],
			'nombre' => $row['nombre'],
			'precio' => floatval($row['precio']),
			'existencia' => intval($row['existencia']),
			'estado' => $row['activo'] == 1 ? 'ACTIVO' : 'INACTIVO',
			'valor_stock' => floatval($row['valor_stock'])
		];

		$productos[] = $producto;
		$totalProductos++;
		$totalExistencias += $producto['existencia'];
		$valorTotal += $producto['valor_stock'];
	}

	// Información del reporte
	$reporteInfo = [
		'titulo' => 'Reporte de Inventario Actual',
		'fecha_generacion' => date('Y-m-d H:i:s'),
		'usuario' => getSessionUsername(),
		'filtros' => [
			'busqueda' => $search ?: 'Ninguno',
			'estado' => $activo === 'all' ? 'Todos' : ($activo == '1' ? 'Solo activos' : 'Solo inactivos')
		],
		'totales' => [
			'total_productos' => $totalProductos,
			'suma_existencias' => $totalExistencias,
			'valor_total_inventario' => $valorTotal
		]
	];

	// Formato de salida
	if ($formato === 'csv') {
		generarCSV($productos, $reporteInfo);
	} else {
		successResponse([
			'reporte' => $reporteInfo,
			'productos' => $productos
		]);
	}
} catch (Exception $e) {
	error_log("Error generando reporte de inventario: " . $e->getMessage());
	errorResponse('Error al generar reporte de inventario', 500);
}

/**
 * Genera y descarga un archivo CSV
 */
function generarCSV($productos, $info)
{
	// Headers para descarga
	$filename = 'reporte_inventario_' . date('Ymd_His') . '.csv';
	header('Content-Type: text/csv; charset=utf-8');
	header('Content-Disposition: attachment; filename="' . $filename . '"');
	header('Pragma: no-cache');
	header('Expires: 0');

	// Abrir output
	$output = fopen('php://output', 'w');

	// BOM para UTF-8
	fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));

	// Encabezado del reporte
	fputcsv($output, ['PANADERÍA LAMBDA - REPORTE DE INVENTARIO']);
	fputcsv($output, ['Fecha de generación:', $info['fecha_generacion']]);
	fputcsv($output, ['Generado por:', $info['usuario']]);
	fputcsv($output, ['Filtros aplicados:', $info['filtros']['busqueda'] . ' | ' . $info['filtros']['estado']]);
	fputcsv($output, []); // Línea vacía

	// Encabezados de columnas
	fputcsv($output, ['Código', 'Nombre', 'Precio', 'Existencia', 'Estado', 'Valor Stock']);

	// Datos
	foreach ($productos as $p) {
		fputcsv($output, [
			$p['codigo'],
			$p['nombre'],
			number_format($p['precio'], 2, '.', ''),
			$p['existencia'],
			$p['estado'],
			number_format($p['valor_stock'], 2, '.', '')
		]);
	}

	// Línea vacía antes de totales
	fputcsv($output, []);

	// Totales
	fputcsv($output, ['TOTALES']);
	fputcsv($output, ['Total de productos:', $info['totales']['total_productos']]);
	fputcsv($output, ['Suma de existencias:', $info['totales']['suma_existencias']]);
	fputcsv($output, ['Valor total inventario:', number_format($info['totales']['valor_total_inventario'], 2, '.', '')]);

	fclose($output);
	exit;
}
