<?php

/**
 * api/dashboard/actividad-reciente.php
 * Obtiene la actividad reciente del sistema
 * GET: ?limit=10
 */

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../includes/guards.php';

setCorsHeaders();
requireMethod('GET');
requireAdmin();

try {
	$limit = isset($_GET['limit']) ? min(50, max(1, intval($_GET['limit']))) : 10;

	$actividades = [];

	// Obtener ventas recientes
	$queryVentas = "SELECT 
                     'venta' as tipo,
                     v.folio as referencia,
                     v.fecha_hora,
                     v.total,
                     u.nombre_completo as usuario,
                     u.username
                    FROM ventas v
                    INNER JOIN usuarios u ON v.usuario_id = u.id_usuario
                    ORDER BY v.fecha_hora DESC
                    LIMIT ?";

	$resultVentas = executeQuery($queryVentas, 'i', [$limit]);

	if ($resultVentas) {
		while ($row = $resultVentas->fetch_assoc()) {
			$actividades[] = [
				'tipo' => 'venta',
				'icono' => '💰',
				'titulo' => "Venta {$row['referencia']}",
				'descripcion' => "Total: $" . number_format($row['total'], 2) .
					" - " . ($row['usuario'] ?: $row['username']),
				'fecha_hora' => $row['fecha_hora'],
				'tiempo' => formatearTiempoRelativo($row['fecha_hora']),
				'usuario' => $row['usuario'] ?: $row['username']
			];
		}
	}

	// Obtener compras recientes
	$queryCompras = "SELECT 
                      'compra' as tipo,
                      c.folio as referencia,
                      c.fecha,
                      c.total,
                      c.proveedor,
                      u.nombre_completo as usuario,
                      u.username
                     FROM compras c
                     INNER JOIN usuarios u ON c.usuario_id = u.id_usuario
                     ORDER BY c.fecha DESC
                     LIMIT ?";

	$resultCompras = executeQuery($queryCompras, 'i', [5]);

	if ($resultCompras) {
		while ($row = $resultCompras->fetch_assoc()) {
			$actividades[] = [
				'tipo' => 'compra',
				'icono' => '📦',
				'titulo' => "Compra {$row['referencia']}",
				'descripcion' => "Proveedor: {$row['proveedor']} - Total: $" .
					number_format($row['total'], 2),
				'fecha_hora' => $row['fecha'],
				'tiempo' => formatearTiempoRelativo($row['fecha']),
				'usuario' => $row['usuario'] ?: $row['username']
			];
		}
	}

	// Obtener devoluciones recientes
	$queryDevoluciones = "SELECT 
                           'd' as tipo,
                           dev.fecha,
                           dev.cantidad_dev,
                           dev.motivos,
                           p.nombre as producto,
                           v.folio as venta_folio,
                           u.nombre_completo as usuario,
                           u.username
                          FROM devoluciones dev
                          INNER JOIN detalles_ventas dv ON dev.dv_id = dv.id_dv
                          INNER JOIN productos p ON dv.producto_id = p.id_producto
                          INNER JOIN ventas v ON dv.venta_id = v.id_ventas
                          INNER JOIN usuarios u ON dev.usuario_id = u.id_usuario
                          ORDER BY dev.fecha DESC
                          LIMIT 5";

	$resultDevoluciones = executeQuery($queryDevoluciones);

	if ($resultDevoluciones) {
		while ($row = $resultDevoluciones->fetch_assoc()) {
			$actividades[] = [
				'tipo' => 'devolucion',
				'icono' => '↩️',
				'titulo' => "Devolución - {$row['producto']}",
				'descripcion' => "Venta: {$row['venta_folio']} - " .
					"Cantidad: {$row['cantidad_dev']} - " .
					"Motivo: {$row['motivos']}",
				'fecha_hora' => $row['fecha'],
				'tiempo' => formatearTiempoRelativo($row['fecha']),
				'usuario' => $row['usuario'] ?: $row['username']
			];
		}
	}

	// Ordenar todas las actividades por fecha
	usort($actividades, function ($a, $b) {
		return strtotime($b['fecha_hora']) - strtotime($a['fecha_hora']);
	});

	// Limitar al número solicitado
	$actividades = array_slice($actividades, 0, $limit);

	// Respuesta
	successResponse([
		'actividades' => $actividades,
		'total' => count($actividades)
	]);
} catch (Exception $e) {
	error_log("Error obteniendo actividad reciente: " . $e->getMessage());
	errorResponse('Error al obtener actividad reciente', 500);
}

/**
 * Formatea una fecha a tiempo relativo
 */
function formatearTiempoRelativo($fechaStr)
{
	$fecha = strtotime($fechaStr);
	$ahora = time();
	$diff = $ahora - $fecha;

	if ($diff < 60) return 'Justo ahora';
	if ($diff < 3600) return floor($diff / 60) . ' min';
	if ($diff < 86400) return floor($diff / 3600) . 'h';
	if ($diff < 604800) return floor($diff / 86400) . ' días';

	return date('d M', $fecha);
}
