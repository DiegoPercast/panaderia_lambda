<?php

/**
 * api/dashboard/productos-stats.php
 * Obtiene estadísticas de productos para el dashboard
 * GET: Sin parámetros
 */

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../includes/guards.php';

setCorsHeaders();
requireMethod('GET');
requireAdmin();

try {
	// Total de productos activos
	$queryActivos = "SELECT COUNT(*) as count FROM productos WHERE activo = 1";
	$resultActivos = executeQuery($queryActivos);
	$totalActivos = $resultActivos ? $resultActivos->fetch_assoc()['count'] : 0;

	// Total de productos inactivos
	$queryInactivos = "SELECT COUNT(*) as count FROM productos WHERE activo = 0";
	$resultInactivos = executeQuery($queryInactivos);
	$totalInactivos = $resultInactivos ? $resultInactivos->fetch_assoc()['count'] : 0;

	// Productos con bajo stock (menos de 10 unidades)
	$queryBajoStock = "SELECT COUNT(*) as count 
                       FROM productos p
                       INNER JOIN existencias e ON p.id_producto = e.producto_id
                       WHERE p.activo = 1 AND e.cantidad < 10 AND e.cantidad > 0";

	$resultBajoStock = executeQuery($queryBajoStock);
	$bajoStock = $resultBajoStock ? $resultBajoStock->fetch_assoc()['count'] : 0;

	// Productos sin stock
	$querySinStock = "SELECT COUNT(*) as count 
                      FROM productos p
                      INNER JOIN existencias e ON p.id_producto = e.producto_id
                      WHERE p.activo = 1 AND e.cantidad = 0";

	$resultSinStock = executeQuery($querySinStock);
	$sinStock = $resultSinStock ? $resultSinStock->fetch_assoc()['count'] : 0;

	// Valor total del inventario
	$queryValorInventario = "SELECT 
                              COALESCE(SUM(p.precio * e.cantidad), 0) as valor_total
                             FROM productos p
                             INNER JOIN existencias e ON p.id_producto = e.producto_id
                             WHERE p.activo = 1";

	$resultValor = executeQuery($queryValorInventario);
	$valorInventario = $resultValor ? $resultValor->fetch_assoc()['valor_total'] : 0;

	// Top 5 productos más vendidos (del mes)
	$mesActual = date('Y-m');
	$queryTopProductos = "SELECT 
                           p.id_producto,
                           p.nombre,
                           p.codigo,
                           SUM(dv.cantidad) as total_vendido,
                           SUM(dv.total) as total_ingresos
                          FROM detalles_ventas dv
                          INNER JOIN productos p ON dv.producto_id = p.id_producto
                          INNER JOIN ventas v ON dv.venta_id = v.id_ventas
                          WHERE DATE_FORMAT(v.fecha_hora, '%Y-%m') = ?
                          GROUP BY p.id_producto
                          ORDER BY total_vendido DESC
                          LIMIT 5";

	$resultTop = executeQuery($queryTopProductos, 's', [$mesActual]);
	$topProductos = [];

	if ($resultTop) {
		while ($row = $resultTop->fetch_assoc()) {
			$topProductos[] = [
				'id' => intval($row['id_producto']),
				'nombre' => $row['nombre'],
				'codigo' => $row['codigo'],
				'cantidad_vendida' => intval($row['total_vendido']),
				'ingresos' => floatval($row['total_ingresos'])
			];
		}
	}

	// Productos críticos (sin stock y activos)
	$queryProductosCriticos = "SELECT 
                                p.id_producto,
                                p.nombre,
                                p.codigo,
                                e.cantidad
                               FROM productos p
                               INNER JOIN existencias e ON p.id_producto = e.producto_id
                               WHERE p.activo = 1 AND e.cantidad = 0
                               ORDER BY p.nombre
                               LIMIT 10";

	$resultCriticos = executeQuery($queryProductosCriticos);
	$productosCriticos = [];

	if ($resultCriticos) {
		while ($row = $resultCriticos->fetch_assoc()) {
			$productosCriticos[] = [
				'id' => intval($row['id_producto']),
				'nombre' => $row['nombre'],
				'codigo' => $row['codigo'],
				'cantidad' => intval($row['cantidad'])
			];
		}
	}

	// Respuesta
	successResponse([
		'total_activos' => intval($totalActivos),
		'total_inactivos' => intval($totalInactivos),
		'bajo_stock' => intval($bajoStock),
		'sin_stock' => intval($sinStock),
		'valor_inventario' => floatval($valorInventario),
		'top_productos' => $topProductos,
		'productos_criticos' => $productosCriticos
	]);
} catch (Exception $e) {
	error_log("Error obteniendo estadísticas de productos: " . $e->getMessage());
	errorResponse('Error al obtener estadísticas de productos', 500);
}
