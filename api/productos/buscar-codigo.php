<?php

/**
 * api/productos/buscar-codigo.php
 * Busca un producto por código de barras (para escáner)
 * GET: ?codigo=7501234567890
 */

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../includes/guards.php';

setCorsHeaders();
requireMethod('GET');
requireAuth();

try {
	// Validar código
	if (!isset($_GET['codigo']) || empty($_GET['codigo'])) {
		errorResponse('Código requerido', 400);
	}

	$codigo = sanitizeString($_GET['codigo']);

	// Buscar primero en productos.codigo
	$query = "SELECT 
                p.id_producto,
                p.codigo,
                p.nombre,
                p.precio,
                p.descripcion,
                p.activo,
                COALESCE(e.cantidad, 0) as existencia,
                (SELECT ip.id FROM imagenes_producto ip 
                 WHERE ip.producto_id = p.id_producto AND ip.es_principal = 1 
                 LIMIT 1) as imagen_principal_id
              FROM productos p
              LEFT JOIN existencias e ON p.id_producto = e.producto_id
              WHERE p.codigo = ? AND p.activo = 1
              LIMIT 1";

	$result = executeQuery($query, 's', [$codigo]);

	// Si no se encuentra, buscar en items_barcodes
	if (!$result || $result->num_rows === 0) {
		$query = "SELECT 
                    p.id_producto,
                    p.codigo,
                    p.nombre,
                    p.precio,
                    p.descripcion,
                    p.activo,
                    COALESCE(e.cantidad, 0) as existencia,
                    (SELECT ip.id FROM imagenes_producto ip 
                     WHERE ip.producto_id = p.id_producto AND ip.es_principal = 1 
                     LIMIT 1) as imagen_principal_id
                  FROM items_barcodes ib
                  INNER JOIN productos p ON ib.producto_id = p.id_producto
                  LEFT JOIN existencias e ON p.id_producto = e.producto_id
                  WHERE ib.barcode = ? AND ib.activo = 1 AND p.activo = 1
                  LIMIT 1";

		$result = executeQuery($query, 's', [$codigo]);
	}

	if (!$result || $result->num_rows === 0) {
		errorResponse('Producto no encontrado', 404);
	}

	$producto = $result->fetch_assoc();

	// Agregar URL de imagen
	$producto['url_imagen'] = $producto['imagen_principal_id']
		? "/api/img.php?id=" . $producto['imagen_principal_id']
		: null;

	// Verificar existencia
	if ($producto['existencia'] <= 0) {
		successResponse([
			'producto' => $producto,
			'warning' => 'Producto sin existencia disponible'
		]);
	} else {
		successResponse([
			'producto' => $producto
		]);
	}
} catch (Exception $e) {
	error_log("Error buscando producto por código: " . $e->getMessage());
	errorResponse('Error al buscar producto', 500);
}
