<?php

/**
 * api/dashboard/ventas-stats.php
 * Obtiene estadísticas de ventas para el dashboard
 * GET: Sin parámetros
 */

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../includes/guards.php';

setCorsHeaders();
requireMethod('GET');
requireAdmin();

try {
	$hoy = date('Y-m-d');
	$mesActual = date('Y-m');

	// Ventas de hoy
	$queryHoy = "SELECT COALESCE(SUM(total), 0) as total
                 FROM ventas 
                 WHERE DATE(fecha_hora) = ?";

	$resultHoy = executeQuery($queryHoy, 's', [$hoy]);
	$ventasHoy = $resultHoy ? $resultHoy->fetch_assoc()['total'] : 0;

	// Ventas del mes
	$queryMes = "SELECT COALESCE(SUM(total), 0) as total
                 FROM ventas 
                 WHERE DATE_FORMAT(fecha_hora, '%Y-%m') = ?";

	$resultMes = executeQuery($queryMes, 's', [$mesActual]);
	$ventasMes = $resultMes ? $resultMes->fetch_assoc()['total'] : 0;

	// Número de ventas hoy
	$queryCountHoy = "SELECT COUNT(*) as count
                      FROM ventas 
                      WHERE DATE(fecha_hora) = ?";

	$resultCountHoy = executeQuery($queryCountHoy, 's', [$hoy]);
	$countHoy = $resultCountHoy ? $resultCountHoy->fetch_assoc()['count'] : 0;

	// Ticket promedio
	$ticketPromedio = $countHoy > 0 ? $ventasHoy / $countHoy : 0;

	// Ventas últimos 7 días (para gráfica)
	$query7Dias = "SELECT 
                    DATE(fecha_hora) as fecha,
                    COALESCE(SUM(total), 0) as total,
                    COUNT(*) as num_ventas
                   FROM ventas 
                   WHERE fecha_hora >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
                   GROUP BY DATE(fecha_hora)
                   ORDER BY fecha ASC";

	$result7Dias = executeQuery($query7Dias);
	$ventas7Dias = [];

	if ($result7Dias) {
		while ($row = $result7Dias->fetch_assoc()) {
			$ventas7Dias[] = [
				'fecha' => $row['fecha'],
				'total' => floatval($row['total']),
				'num_ventas' => intval($row['num_ventas'])
			];
		}
	}

	// Comparación con ayer
	$ayer = date('Y-m-d', strtotime('-1 day'));
	$queryAyer = "SELECT COALESCE(SUM(total), 0) as total
                  FROM ventas 
                  WHERE DATE(fecha_hora) = ?";

	$resultAyer = executeQuery($queryAyer, 's', [$ayer]);
	$ventasAyer = $resultAyer ? $resultAyer->fetch_assoc()['total'] : 0;

	$diferenciaAyer = $ventasAyer > 0
		? (($ventasHoy - $ventasAyer) / $ventasAyer) * 100
		: 0;

	// Respuesta
	successResponse([
		'ventas_hoy' => floatval($ventasHoy),
		'ventas_mes' => floatval($ventasMes),
		'num_ventas_hoy' => intval($countHoy),
		'ticket_promedio' => floatval($ticketPromedio),
		'ventas_7_dias' => $ventas7Dias,
		'comparacion' => [
			'ventas_ayer' => floatval($ventasAyer),
			'diferencia_porcentaje' => round($diferenciaAyer, 2),
			'tendencia' => $diferenciaAyer >= 0 ? 'up' : 'down'
		]
	]);
} catch (Exception $e) {
	error_log("Error obteniendo estadísticas de ventas: " . $e->getMessage());
	errorResponse('Error al obtener estadísticas de ventas', 500);
}
