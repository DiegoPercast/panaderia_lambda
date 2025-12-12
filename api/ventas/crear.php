<?php

/**
 * api/ventas/crear.php
 * Registra una venta completa con transacción
 * POST: { items: [{producto_id, cantidad, precio_unitario}], ... }
 */

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../includes/guards.php';

setCorsHeaders();
requireMethod('POST');
requireAuth(); // Operador o admin

try {
	$data = getJsonInput();

	// Validar datos requeridos
	validateRequired($data, ['items']);

	if (empty($data['items']) || !is_array($data['items'])) {
		errorResponse('Debe incluir al menos un producto', 400);
	}

	$items = $data['items'];
	$cajeroId = getSessionUserId();

	// Validar cada item
	foreach ($items as $item) {
		if (!isset($item['producto_id']) || !isset($item['cantidad']) || !isset($item['precio_unitario'])) {
			errorResponse('Cada item debe tener: producto_id, cantidad, precio_unitario', 400);
		}

		if ($item['cantidad'] <= 0) {
			errorResponse('La cantidad debe ser mayor a 0', 400);
		}

		if ($item['precio_unitario'] <= 0) {
			errorResponse('El precio debe ser mayor a 0', 400);
		}
	}

	// Iniciar transacción
	beginTransaction();

	// Verificar existencias ANTES de hacer nada
	foreach ($items as $item) {
		$checkQuery = "SELECT e.cantidad, p.nombre 
                       FROM existencias e
                       INNER JOIN productos p ON e.producto_id = p.id_producto
                       WHERE e.producto_id = ? 
                       LIMIT 1";

		$checkResult = executeQuery($checkQuery, 'i', [$item['producto_id']]);

		if (!$checkResult || $checkResult->num_rows === 0) {
			rollbackTransaction();
			errorResponse('Producto no encontrado: ' . $item['producto_id'], 404);
		}

		$stock = $checkResult->fetch_assoc();

		if ($stock['cantidad'] < $item['cantidad']) {
			rollbackTransaction();
			errorResponse(
				"Stock insuficiente para '{$stock['nombre']}'. " .
					"Disponible: {$stock['cantidad']}, Solicitado: {$item['cantidad']}",
				400
			);
		}
	}

	// Calcular totales
	$subtotal = 0;
	foreach ($items as $item) {
		$subtotal += $item['cantidad'] * $item['precio_unitario'];
	}

	$iva = round($subtotal * 0.16, 2); // IVA 16%
	$total = round($subtotal + $iva, 2);

	// Generar folio único
	$fecha = date('Ymd');
	$folio = "V-{$fecha}-" . str_pad(rand(1, 9999), 4, '0', STR_PAD_LEFT);

	// Verificar que el folio no exista (muy improbable, pero por seguridad)
	$checkFolioQuery = "SELECT id_ventas FROM ventas WHERE folio = ? LIMIT 1";
	$checkFolioResult = executeQuery($checkFolioQuery, 's', [$folio]);

	if ($checkFolioResult && $checkFolioResult->num_rows > 0) {
		// Regenerar folio
		$folio = "V-{$fecha}-" . str_pad(rand(10000, 99999), 5, '0', STR_PAD_LEFT);
	}

	// Insertar encabezado de venta
	$insertVentaQuery = "INSERT INTO ventas (folio, fecha_hora, usuario_id, subtotal, iva, total) 
                         VALUES (?, NOW(), ?, ?, ?, ?)";

	$ventaResult = executeQuery($insertVentaQuery, 'siddd', [
		$folio,
		$cajeroId,
		$subtotal,
		$iva,
		$total
	]);

	if (!$ventaResult) {
		rollbackTransaction();
		throw new Exception('Error al insertar encabezado de venta');
	}

	$ventaId = getLastInsertId();

	// Insertar detalles y actualizar existencias
	foreach ($items as $item) {
		$importe = $item['cantidad'] * $item['precio_unitario'];

		// Insertar detalle
		$insertDetalleQuery = "INSERT INTO detalles_ventas 
                               (venta_id, producto_id, cantidad, precio_unitario, total) 
                               VALUES (?, ?, ?, ?, ?)";

		$detalleResult = executeQuery($insertDetalleQuery, 'iiidd', [
			$ventaId,
			$item['producto_id'],
			$item['cantidad'],
			$item['precio_unitario'],
			$importe
		]);

		if (!$detalleResult) {
			rollbackTransaction();
			throw new Exception('Error al insertar detalle de venta');
		}

		// Actualizar existencias (RESTAR)
		$updateExistenciasQuery = "UPDATE existencias 
                                   SET cantidad = cantidad - ? 
                                   WHERE producto_id = ?";

		$updateResult = executeQuery($updateExistenciasQuery, 'ii', [
			$item['cantidad'],
			$item['producto_id']
		]);

		if (!$updateResult) {
			rollbackTransaction();
			throw new Exception('Error al actualizar existencias');
		}
	}

	// Confirmar transacción
	commitTransaction();

	// Registrar actividad
	logActivity('venta_creada', "Venta $folio - Total: $$total");

	// Respuesta con datos para el ticket
	successResponse([
		'venta_id' => $ventaId,
		'folio' => $folio,
		'fecha_hora' => date('Y-m-d H:i:s'),
		'cajero' => getSessionUsername(),
		'subtotal' => $subtotal,
		'iva' => $iva,
		'total' => $total,
		'items' => $items,
		'ticket_url' => "/prints/ticket.php?folio={$folio}"
	], 'Venta registrada exitosamente');
} catch (Exception $e) {
	if (beginTransaction()) {
		rollbackTransaction();
	}
	error_log("Error registrando venta: " . $e->getMessage());
	errorResponse('Error al registrar venta: ' . $e->getMessage(), 500);
}
