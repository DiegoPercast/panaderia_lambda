<?php

/**
 * api/productos/eliminar.php
 * Elimina o desactiva un producto
 * DELETE: ?id=123&permanente=0
 */

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../includes/guards.php';

setCorsHeaders();
requireMethod('DELETE');
requireAdmin();

try {
	// Obtener ID del producto
	if (!isset($_GET['id']) || empty($_GET['id'])) {
		errorResponse('ID de producto requerido', 400);
	}

	$productoId = intval($_GET['id']);
	$permanente = isset($_GET['permanente']) && $_GET['permanente'] == '1';

	// Verificar que el producto existe
	$checkQuery = "SELECT p.id_producto, p.codigo, p.nombre, COALESCE(e.cantidad, 0) as existencia
                   FROM productos p
                   LEFT JOIN existencias e ON p.id_producto = e.producto_id
                   WHERE p.id_producto = ? 
                   LIMIT 1";

	$checkResult = executeQuery($checkQuery, 'i', [$productoId]);

	if (!$checkResult || $checkResult->num_rows === 0) {
		errorResponse('Producto no encontrado', 404);
	}

	$producto = $checkResult->fetch_assoc();

	// Verificar si el producto ha sido vendido
	$ventasQuery = "SELECT COUNT(*) as total 
                    FROM detalles_ventas 
                    WHERE producto_id = ?";

	$ventasResult = executeQuery($ventasQuery, 'i', [$productoId]);
	$hasVentas = $ventasResult->fetch_assoc()['total'] > 0;

	// Verificar si el producto tiene compras
	$comprasQuery = "SELECT COUNT(*) as total 
                     FROM detalles_compras 
                     WHERE producto_id = ?";

	$comprasResult = executeQuery($comprasQuery, 'i', [$productoId]);
	$hasCompras = $comprasResult->fetch_assoc()['total'] > 0;

	// Si el producto tiene historial, solo se puede desactivar (no eliminar permanentemente)
	if ($permanente && ($hasVentas || $hasCompras)) {
		errorResponse(
			'No se puede eliminar permanentemente. El producto tiene historial de ' .
				($hasVentas ? 'ventas' : 'compras') . '. ' .
				'Se recomienda desactivarlo en su lugar.',
			400
		);
	}

	// Advertencia si tiene existencias
	if ($producto['existencia'] > 0) {
		// Solo advertir, no bloquear
		logActivity(
			'eliminar_producto_warning',
			"Producto con existencia ({$producto['existencia']}) está siendo eliminado/desactivado: ID {$productoId}"
		);
	}

	if ($permanente) {
		// ELIMINACIÓN PERMANENTE (solo si no tiene historial)
		beginTransaction();

		// Eliminar imágenes
		$deleteImagenesQuery = "DELETE FROM imagenes_producto WHERE producto_id = ?";
		executeQuery($deleteImagenesQuery, 'i', [$productoId]);

		// Eliminar códigos de barras adicionales
		$deleteBarcodesQuery = "DELETE FROM items_barcodes WHERE producto_id = ?";
		executeQuery($deleteBarcodesQuery, 'i', [$productoId]);

		// Eliminar existencias
		$deleteExistenciasQuery = "DELETE FROM existencias WHERE producto_id = ?";
		executeQuery($deleteExistenciasQuery, 'i', [$productoId]);

		// Eliminar producto
		$deleteProductoQuery = "DELETE FROM productos WHERE id_producto = ?";
		$deleteResult = executeQuery($deleteProductoQuery, 'i', [$productoId]);

		if (!$deleteResult) {
			rollbackTransaction();
			throw new Exception('Error al eliminar producto');
		}

		commitTransaction();

		logActivity('eliminar_producto_permanente', "Producto eliminado: {$producto['codigo']} - {$producto['nombre']}");

		successResponse([
			'id' => $productoId,
			'tipo' => 'eliminacion_permanente'
		], 'Producto eliminado permanentemente');
	} else {
		// DESACTIVACIÓN (soft delete)
		$desactivarQuery = "UPDATE productos SET activo = 0 WHERE id_producto = ?";
		$desactivarResult = executeQuery($desactivarQuery, 'i', [$productoId]);

		if (!$desactivarResult) {
			throw new Exception('Error al desactivar producto');
		}

		logActivity('desactivar_producto', "Producto desactivado: {$producto['codigo']} - {$producto['nombre']}");

		successResponse([
			'id' => $productoId,
			'tipo' => 'desactivacion',
			'activo' => 0
		], 'Producto desactivado exitosamente');
	}
} catch (Exception $e) {
	if (isset($permanente) && $permanente) {
		rollbackTransaction();
	}
	error_log("Error eliminando producto: " . $e->getMessage());
	errorResponse('Error al eliminar producto: ' . $e->getMessage(), 500);
}
