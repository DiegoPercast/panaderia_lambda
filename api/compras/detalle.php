<?php

/**
 * api/compras/detalle.php
 * Obtiene el detalle completo de una compra específica
 * GET: ?id=123
 */

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../includes/guards.php';

setCorsHeaders();
requireMethod('GET');
requireAdmin();

try {
	// Validar ID
	if (!isset($_GET['id']) || empty($_GET['id'])) {
		errorResponse('ID de compra requerido', 400);
	}

	$compraId = intval($_GET['id']);

	// Obtener encabezado de compra
	$compraQuery = "SELECT 
                     c.id_compras,
                     c.folio,
                     c.fecha,
                     c.proveedor,
                     c.total,
                     c.observaciones,
                     u.username as usuario,
                     u.nombre_completo as usuario_nombre
                    FROM compras c
                    INNER JOIN usuarios u ON c.usuario_id = u.id_usuario
                    WHERE c.id_compras = ?
                    LIMIT 1";

	$compraResult = executeQuery($compraQuery, 'i', [$compraId]);

	if (!$compraResult || $compraResult->num_rows === 0) {
		errorResponse('Compra no encontrada', 404);
	}

	$compra = $compraResult->fetch_assoc();
	$compra['id_compras'] = intval($compra['id_compras']);
	$compra['total'] = floatval($compra['total']);
	$compra['usuario'] = $compra['usuario_nombre'] ?: $compra['usuario'];
	unset($compra['usuario_nombre']);

	// Obtener detalles
	$detallesQuery = "SELECT 
                       dc.id_dc,
                       dc.cantidad,
                       dc.costo_unitario,
                       dc.importe,
                       p.id_producto,
                       p.codigo,
                       p.nombre
                      FROM detalles_compras dc
                      INNER JOIN productos p ON dc.producto_id = p.id_producto
                      WHERE dc.compra_id = ?
                      ORDER BY p.nombre";

	$detallesResult = executeQuery($detallesQuery, 'i', [$compraId]);

	$detalles = [];
	if ($detallesResult) {
		while ($row = $detallesResult->fetch_assoc()) {
			$detalles[] = [
				'id_dc' => intval($row['id_dc']),
				'producto_id' => intval($row['id_producto']),
				'codigo' => $row['codigo'],
				'nombre' => $row['nombre'],
				'cantidad' => intval($row['cantidad']),
				'costo_unitario' => floatval($row['costo_unitario']),
				'importe' => floatval($row['importe'])
			];
		}
	}

	$compra['detalles'] = $detalles;

	successResponse($compra);
} catch (Exception $e) {
	error_log("Error obteniendo detalle de compra: " . $e->getMessage());
	errorResponse('Error al obtener detalle de compra', 500);
}
