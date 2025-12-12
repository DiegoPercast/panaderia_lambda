<?php

/**
 * api/reportes/ventas.php
 * Genera reporte de ventas por rango de fechas
 * GET: ?fecha_inicio=2024-01-01&fecha_fin=2024-12-31&cajero_id=1&tipo=encabezado|detalle&formato=json|csv
 */

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../includes/guards.php';

setCorsHeaders();
requireMethod('GET');
requireAuth();

try {
	// Obtener parámetros
	$fechaInicio = isset($_GET['fecha_inicio']) ? $_GET['fecha_inicio'] : date('Y-m-01');
	$fechaFin = isset($_GET['fecha_fin']) ? $_GET['fecha_fin'] : date('Y-m-d');
	$cajeroId = isset($_GET['cajero_id']) ? intval($_GET['cajero_id']) : null;
	$tipo = isset($_GET['tipo']) ? $_GET['tipo'] : 'encabezado'; // encabezado o detalle
	$formato = isset($_GET['formato']) ? $_GET['formato'] : 'json';

	// Validar fechas
	if (
		!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaInicio) ||
		!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaFin)
	) {
		errorResponse('Formato de fecha inválido. Use YYYY-MM-DD', 400);
	}

	if ($tipo === 'encabezado') {
		$datos = reporteVentasEncabezado($fechaInicio, $fechaFin, $cajeroId);
	} else {
		$datos = reporteVentasDetalle($fechaInicio, $fechaFin, $cajeroId);
	}

	// Información del reporte
	$reporteInfo = [
		'titulo' => $tipo === 'encabezado'
			? 'Reporte de Ventas por Rango'
			: 'Detalle de Ventas por Rango',
		'fecha_generacion' => date('Y-m-d H:i:s'),
		'usuario' => getSessionUsername(),
		'filtros' => [
			'fecha_inicio' => $fechaInicio,
			'fecha_fin' => $fechaFin,
			'cajero' => $cajeroId ? 'ID: ' . $cajeroId : 'Todos'
		],
		'totales' => $datos['totales']
	];

	// Formato de salida
	if ($formato === 'csv') {
		generarCSV($datos['registros'], $reporteInfo, $tipo);
	} else {
		successResponse([
			'reporte' => $reporteInfo,
			'registros' => $datos['registros']
		]);
	}
} catch (Exception $e) {
	error_log("Error generando reporte de ventas: " . $e->getMessage());
	errorResponse('Error al generar reporte de ventas', 500);
}

/**
 * Reporte de ventas - Encabezados
 */
function reporteVentasEncabezado($fechaInicio, $fechaFin, $cajeroId)
{
	$whereConditions = ["DATE(v.fecha_hora) BETWEEN ? AND ?"];
	$params = [$fechaInicio, $fechaFin];
	$types = 'ss';

	if ($cajeroId) {
		$whereConditions[] = "v.usuario_id = ?";
		$params[] = $cajeroId;
		$types .= 'i';
	}

	$whereClause = 'WHERE ' . implode(' AND ', $whereConditions);

	$query = "SELECT 
                v.folio,
                v.fecha_hora,
                u.nombre_completo as cajero,
                u.username as cajero_username,
                v.subtotal,
                v.iva,
                v.total
              FROM ventas v
              INNER JOIN usuarios u ON v.usuario_id = u.id_usuario
              $whereClause
              ORDER BY v.fecha_hora DESC";

	$result = executeQuery($query, $types, $params);

	$registros = [];
	$totalFacturado = 0;
	$numTickets = 0;

	if ($result) {
		while ($row = $result->fetch_assoc()) {
			$registros[] = [
				'folio' => $row['folio'],
				'fecha_hora' => $row['fecha_hora'],
				'cajero' => $row['cajero'] ?: $row['cajero_username'],
				'subtotal' => floatval($row['subtotal']),
				'iva' => floatval($row['iva']),
				'total' => floatval($row['total'])
			];

			$totalFacturado += floatval($row['total']);
			$numTickets++;
		}
	}

	$ticketPromedio = $numTickets > 0 ? $totalFacturado / $numTickets : 0;

	return [
		'registros' => $registros,
		'totales' => [
			'importe_total_facturado' => $totalFacturado,
			'numero_tickets' => $numTickets,
			'ticket_promedio' => $ticketPromedio
		]
	];
}

/**
 * Reporte de ventas - Detalle (líneas)
 */
function reporteVentasDetalle($fechaInicio, $fechaFin, $cajeroId)
{
	$whereConditions = ["DATE(v.fecha_hora) BETWEEN ? AND ?"];
	$params = [$fechaInicio, $fechaFin];
	$types = 'ss';

	if ($cajeroId) {
		$whereConditions[] = "v.usuario_id = ?";
		$params[] = $cajeroId;
		$types .= 'i';
	}

	$whereClause = 'WHERE ' . implode(' AND ', $whereConditions);

	$query = "SELECT 
                DATE(v.fecha_hora) as fecha,
                v.folio,
                p.codigo,
                p.nombre,
                dv.cantidad,
                dv.precio_unitario,
                dv.total as importe_linea
              FROM detalles_ventas dv
              INNER JOIN ventas v ON dv.venta_id = v.id_ventas
              INNER JOIN productos p ON dv.producto_id = p.id_producto
              $whereClause
              ORDER BY v.fecha_hora DESC, v.folio, p.nombre";

	$result = executeQuery($query, $types, $params);

	$registros = [];
	$unidadesVendidas = 0;
	$importeTotal = 0;

	if ($result) {
		while ($row = $result->fetch_assoc()) {
			$registros[] = [
				'fecha' => $row['fecha'],
				'folio' => $row['folio'],
				'codigo' => $row['codigo'],
				'nombre' => $row['nombre'],
				'cantidad' => intval($row['cantidad']),
				'precio_unitario' => floatval($row['precio_unitario']),
				'importe_linea' => floatval($row['importe_linea'])
			];

			$unidadesVendidas += intval($row['cantidad']);
			$importeTotal += floatval($row['importe_linea']);
		}
	}

	return [
		'registros' => $registros,
		'totales' => [
			'unidades_vendidas' => $unidadesVendidas,
			'importe_total' => $importeTotal
		]
	];
}

/**
 * Genera CSV
 */
function generarCSV($registros, $info, $tipo)
{
	$filename = 'reporte_ventas_' .
		($tipo === 'detalle' ? 'detalle_' : '') .
		date('Ymd_His') . '.csv';

	header('Content-Type: text/csv; charset=utf-8');
	header('Content-Disposition: attachment; filename="' . $filename . '"');
	header('Pragma: no-cache');
	header('Expires: 0');

	$output = fopen('php://output', 'w');
	fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));

	// Encabezado
	fputcsv($output, ['PANADERÍA LAMBDA - ' . strtoupper($info['titulo'])]);
	fputcsv($output, ['Fecha de generación:', $info['fecha_generacion']]);
	fputcsv($output, ['Generado por:', $info['usuario']]);
	fputcsv($output, ['Período:', $info['filtros']['fecha_inicio'] . ' al ' . $info['filtros']['fecha_fin']]);
	fputcsv($output, ['Cajero:', $info['filtros']['cajero']]);
	fputcsv($output, []);

	// Columnas según tipo
	if ($tipo === 'encabezado') {
		fputcsv($output, ['Folio', 'Fecha/Hora', 'Cajero', 'Subtotal', 'IVA (16%)', 'Total']);

		foreach ($registros as $r) {
			fputcsv($output, [
				$r['folio'],
				$r['fecha_hora'],
				$r['cajero'],
				number_format($r['subtotal'], 2, '.', ''),
				number_format($r['iva'], 2, '.', ''),
				number_format($r['total'], 2, '.', '')
			]);
		}

		fputcsv($output, []);
		fputcsv($output, ['TOTALES']);
		fputcsv($output, ['Importe total facturado:', number_format($info['totales']['importe_total_facturado'], 2, '.', '')]);
		fputcsv($output, ['Número de tickets:', $info['totales']['numero_tickets']]);
		fputcsv($output, ['Ticket promedio:', number_format($info['totales']['ticket_promedio'], 2, '.', '')]);
	} else {
		fputcsv($output, ['Fecha', 'Folio', 'Código', 'Nombre', 'Cantidad', 'Precio Unit.', 'Importe']);

		foreach ($registros as $r) {
			fputcsv($output, [
				$r['fecha'],
				$r['folio'],
				$r['codigo'],
				$r['nombre'],
				$r['cantidad'],
				number_format($r['precio_unitario'], 2, '.', ''),
				number_format($r['importe_linea'], 2, '.', '')
			]);
		}

		fputcsv($output, []);
		fputcsv($output, ['TOTALES']);
		fputcsv($output, ['Unidades vendidas:', $info['totales']['unidades_vendidas']]);
		fputcsv($output, ['Importe total:', number_format($info['totales']['importe_total'], 2, '.', '')]);
	}

	fclose($output);
	exit;
}
