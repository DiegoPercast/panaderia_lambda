<?php

/**
 * api/productos/obtener.php
 * Obtiene los detalles de un producto específico
 * GET: ?id=123
 */

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../includes/guards.php';

setCorsHeaders();
requireMethod('GET');
requireAuth();

try {
	// Validar ID
	if (!isset($_GET['id']) || empty($_GET['id'])) {
		errorResponse('ID de producto requerido', 400);
	}

	$productoId = intval($_GET['id']);

	// Obtener producto
	$query = "SELECT 
                p.id_producto,
                p.codigo,
                p.nombre,
                p.precio,
                p.descripcion,
                p.activo,
                p.fecha_creacion,
                p.fecha_actualizacion,
                COALESCE(e.cantidad, 0) as existencia,
                (SELECT COUNT(*) FROM imagenes_producto ip 
                 WHERE ip.producto_id = p.id_producto) as total_imagenes,
                (SELECT ip.id FROM imagenes_producto ip 
                 WHERE ip.producto_id = p.id_producto AND ip.es_principal = 1 
                 LIMIT 1) as imagen_principal_id
              FROM productos p
              LEFT JOIN existencias e ON p.id_producto = e.producto_id
              WHERE p.id_producto = ?
              LIMIT 1";

	$result = executeQuery($query, 'i', [$productoId]);

	if (!$result || $result->num_rows === 0) {
		errorResponse('Producto no encontrado', 404);
	}

	$producto = $result->fetch_assoc();

	// Agregar URL de imagen
	$producto['url_imagen'] = $producto['imagen_principal_id']
		? "/api/img.php?id=" . $producto['imagen_principal_id']
		: null;

	// Obtener códigos de barras adicionales (si existen)
	$barcodesQuery = "SELECT id, barcode, tipo, activo 
                      FROM items_barcodes 
                      WHERE producto_id = ?
                      ORDER BY activo DESC, tipo";

	$barcodesResult = executeQuery($barcodesQuery, 'i', [$productoId]);
	$barcodes = [];

	if ($barcodesResult) {
		while ($row = $barcodesResult->fetch_assoc()) {
			$barcodes[] = $row;
		}
	}

	$producto['codigos_barras_adicionales'] = $barcodes;

	// Estadísticas del producto (opcional)
	if (isset($_GET['incluir_estadisticas']) && $_GET['incluir_estadisticas'] == '1') {
		// Total vendido
		$ventasQuery = "SELECT 
                         COALESCE(SUM(dv.cantidad), 0) as total_vendido,
                         COALESCE(SUM(dv.total), 0) as ingresos_generados
                        FROM detalles_ventas dv
                        WHERE dv.producto_id = ?";

		$ventasResult = executeQuery($ventasQuery, 'i', [$productoId]);
		$estadisticas = $ventasResult->fetch_assoc();

		// Total comprado
		$comprasQuery = "SELECT COALESCE(SUM(dc.cantidad), 0) as total_comprado
                        FROM detalles_compras dc
                        WHERE dc.producto_id = ?";

		$comprasResult = executeQuery($comprasQuery, 'i', [$productoId]);
		$estadisticas['total_comprado'] = $comprasResult->fetch_assoc()['total_comprado'];

		$producto['estadisticas'] = $estadisticas;
	}

	successResponse($producto);
} catch (Exception $e) {
	error_log("Error obteniendo producto: " . $e->getMessage());
	errorResponse('Error al obtener producto', 500);
}
