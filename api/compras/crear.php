<?php

/**
 * api/compras/crear.php
 * Registra una compra completa con transacción
 * POST: { proveedor, items: [{producto_id, cantidad, costo_unitario}], observaciones? }
 */

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../includes/guards.php';

setCorsHeaders();
requireMethod('POST');
requireAdmin(); // Solo admin puede registrar compras

try {
	$data = getJsonInput();

	// Validar datos requeridos
	validateRequired($data, ['proveedor', 'items']);

	if (empty($data['items']) || !is_array($data['items'])) {
		errorResponse('Debe incluir al menos un producto', 400);
	}

	$proveedor = sanitizeString($data['proveedor']);
	$items = $data['items'];
	$observaciones = isset($data['observaciones']) ? sanitizeString($data['observaciones']) : '';
	$usuarioId = getSessionUserId();

	// Validar cada item
	foreach ($items as $item) {
		if (!isset($item['producto_id']) || !isset($item['cantidad']) || !isset($item['costo_unitario'])) {
			errorResponse('Cada item debe tener: producto_id, cantidad, costo_unitario', 400);
		}

		if ($item['cantidad'] <= 0) {
			errorResponse('La cantidad debe ser mayor a 0', 400);
		}

		if ($item['costo_unitario'] < 0) {
			errorResponse('El costo unitario no puede ser negativo', 400);
		}
	}

	// Iniciar transacción
	beginTransaction();

	// Verificar que todos los productos existen
	foreach ($items as $item) {
		$checkQuery = "SELECT id_producto, nombre FROM productos WHERE id_producto = ? LIMIT 1";
		$checkResult = executeQuery($checkQuery, 'i', [$item['producto_id']]);

		if (!$checkResult || $checkResult->num_rows === 0) {
			rollbackTransaction();
			errorResponse('Producto no encontrado: ' . $item['producto_id'], 404);
		}
	}

	// Calcular total
	$total = 0;
	foreach ($items as $item) {
		$total += $item['cantidad'] * $item['costo_unitario'];
	}

	// Generar folio único
	$fecha = date('Ymd');
	$folio = "C-{$fecha}-" . str_pad(rand(1, 9999), 4, '0', STR_PAD_LEFT);

	// Verificar que el folio no exista
	$checkFolioQuery = "SELECT id_compras FROM compras WHERE folio = ? LIMIT 1";
	$checkFolioResult = executeQuery($checkFolioQuery, 's', [$folio]);

	if ($checkFolioResult && $checkFolioResult->num_rows > 0) {
		// Regenerar folio
		$folio = "C-{$fecha}-" . str_pad(rand(10000, 99999), 5, '0', STR_PAD_LEFT);
	}

	// Insertar encabezado de compra
	$insertCompraQuery = "INSERT INTO compras 
                         (folio, fecha, proveedor, usuario_id, total, observaciones) 
                         VALUES (?, NOW(), ?, ?, ?, ?)";

	$compraResult = executeQuery($insertCompraQuery, 'ssids', [
		$folio,
		$proveedor,
		$usuarioId,
		$total,
		$observaciones
	]);

	if (!$compraResult) {
		rollbackTransaction();
		throw new Exception('Error al insertar encabezado de compra');
	}

	$compraId = getLastInsertId();

	// Insertar detalles y actualizar existencias
	foreach ($items as $item) {
		$importe = $item['cantidad'] * $item['costo_unitario'];

		// Insertar detalle
		$insertDetalleQuery = "INSERT INTO detalles_compras 
                              (compra_id, producto_id, cantidad, costo_unitario, importe) 
                              VALUES (?, ?, ?, ?, ?)";

		$detalleResult = executeQuery($insertDetalleQuery, 'iiidd', [
			$compraId,
			$item['producto_id'],
			$item['cantidad'],
			$item['costo_unitario'],
			$importe
		]);

		if (!$detalleResult) {
			rollbackTransaction();
			throw new Exception('Error al insertar detalle de compra');
		}

		// Actualizar existencias (SUMAR)
		// Primero verificar si existe el registro de existencias
		$checkExistenciasQuery = "SELECT id FROM existencias WHERE producto_id = ? LIMIT 1";
		$checkExistenciasResult = executeQuery($checkExistenciasQuery, 'i', [$item['producto_id']]);

		if ($checkExistenciasResult && $checkExistenciasResult->num_rows > 0) {
			// Actualizar existencia existente
			$updateExistenciasQuery = "UPDATE existencias 
                                      SET cantidad = cantidad + ? 
                                      WHERE producto_id = ?";

			$updateResult = executeQuery($updateExistenciasQuery, 'ii', [
				$item['cantidad'],
				$item['producto_id']
			]);

			if (!$updateResult) {
				rollbackTransaction();
				throw new Exception('Error al actualizar existencias');
			}
		} else {
			// Crear nuevo registro de existencias
			$insertExistenciasQuery = "INSERT INTO existencias (producto_id, cantidad) 
                                      VALUES (?, ?)";

			$insertExistResult = executeQuery($insertExistenciasQuery, 'ii', [
				$item['producto_id'],
				$item['cantidad']
			]);

			if (!$insertExistResult) {
				rollbackTransaction();
				throw new Exception('Error al crear registro de existencias');
			}
		}
	}

	// Confirmar transacción
	commitTransaction();

	// Registrar actividad
	logActivity('compra_creada', "Compra $folio - Proveedor: $proveedor - Total: $$total");

	// Respuesta
	successResponse([
		'compra_id' => $compraId,
		'folio' => $folio,
		'fecha' => date('Y-m-d H:i:s'),
		'proveedor' => $proveedor,
		'total' => $total,
		'items' => $items,
		'observaciones' => $observaciones
	], 'Compra registrada exitosamente');
} catch (Exception $e) {
	if (beginTransaction()) {
		rollbackTransaction();
	}
	error_log("Error registrando compra: " . $e->getMessage());
	errorResponse('Error al registrar compra: ' . $e->getMessage(), 500);
}
