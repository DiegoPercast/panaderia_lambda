<?php

/**
 * api/productos/actualizar.php
 * Actualiza un producto existente (con opción de cambiar imagen)
 * POST/PUT: multipart/form-data
 */

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../includes/guards.php';

setCorsHeaders();
requireMethod(['POST', 'PUT']);
requireAdmin();

try {
	// Validar ID del producto
	if (!isset($_POST['id_producto']) || empty($_POST['id_producto'])) {
		errorResponse('ID de producto requerido', 400);
	}

	$productoId = intval($_POST['id_producto']);

	// Verificar que el producto existe
	$checkQuery = "SELECT id_producto FROM productos WHERE id_producto = ? LIMIT 1";
	$checkResult = executeQuery($checkQuery, 'i', [$productoId]);

	if (!$checkResult || $checkResult->num_rows === 0) {
		errorResponse('Producto no encontrado', 404);
	}

	// Preparar datos a actualizar
	$updates = [];
	$params = [];
	$types = '';

	// Código (opcional, debe ser único)
	if (isset($_POST['codigo']) && !empty($_POST['codigo'])) {
		$codigo = sanitizeString($_POST['codigo']);

		// Verificar que no exista otro producto con ese código
		$checkCodigoQuery = "SELECT id_producto FROM productos 
                             WHERE codigo = ? AND id_producto != ? 
                             LIMIT 1";
		$checkCodigoResult = executeQuery($checkCodigoQuery, 'si', [$codigo, $productoId]);

		if ($checkCodigoResult && $checkCodigoResult->num_rows > 0) {
			errorResponse('El código ya está en uso por otro producto', 400);
		}

		$updates[] = "codigo = ?";
		$params[] = $codigo;
		$types .= 's';
	}

	// Nombre
	if (isset($_POST['nombre']) && !empty($_POST['nombre'])) {
		$updates[] = "nombre = ?";
		$params[] = sanitizeString($_POST['nombre']);
		$types .= 's';
	}

	// Precio
	if (isset($_POST['precio'])) {
		$precio = floatval($_POST['precio']);
		if ($precio < 0) {
			errorResponse('El precio no puede ser negativo', 400);
		}
		$updates[] = "precio = ?";
		$params[] = $precio;
		$types .= 'd';
	}

	// Descripción
	if (isset($_POST['descripcion'])) {
		$updates[] = "descripcion = ?";
		$params[] = sanitizeString($_POST['descripcion']);
		$types .= 's';
	}

	// Activo
	if (isset($_POST['activo'])) {
		$updates[] = "activo = ?";
		$params[] = ($_POST['activo'] == '1' || $_POST['activo'] === 'true') ? 1 : 0;
		$types .= 'i';
	}

	// Si no hay campos para actualizar
	if (empty($updates)) {
		errorResponse('No hay campos para actualizar', 400);
	}

	// Iniciar transacción
	beginTransaction();

	// Actualizar producto
	$updates[] = "fecha_actualizacion = NOW()";
	$updateQuery = "UPDATE productos SET " . implode(', ', $updates) . " WHERE id_producto = ?";
	$params[] = $productoId;
	$types .= 'i';

	$updateResult = executeQuery($updateQuery, $types, $params);

	if (!$updateResult) {
		rollbackTransaction();
		throw new Exception('Error al actualizar producto');
	}

	// Procesar nueva imagen si se envió
	if (isset($_FILES['imagen']) && $_FILES['imagen']['error'] === UPLOAD_ERR_OK) {
		$imagen = $_FILES['imagen'];

		// Validar tipo de archivo
		$allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
		$finfo = finfo_open(FILEINFO_MIME_TYPE);
		$mimeType = finfo_file($finfo, $imagen['tmp_name']);
		finfo_close($finfo);

		if (!in_array($mimeType, $allowedTypes)) {
			rollbackTransaction();
			errorResponse('Tipo de archivo no permitido. Use JPG, PNG, GIF o WebP', 400);
		}

		// Validar tamaño (máximo 5MB)
		if ($imagen['size'] > 5 * 1024 * 1024) {
			rollbackTransaction();
			errorResponse('La imagen no debe superar 5MB', 400);
		}

		// Leer archivo como binario
		$imagenData = file_get_contents($imagen['tmp_name']);

		if ($imagenData === false) {
			rollbackTransaction();
			throw new Exception('Error al leer la imagen');
		}

		// Verificar si ya tiene imagen principal
		$checkImagenQuery = "SELECT id FROM imagenes_producto 
                            WHERE producto_id = ? AND es_principal = 1 
                            LIMIT 1";
		$checkImagenResult = executeQuery($checkImagenQuery, 'i', [$productoId]);

		if ($checkImagenResult && $checkImagenResult->num_rows > 0) {
			// Actualizar imagen existente
			$imagenId = $checkImagenResult->fetch_assoc()['id'];

			$conn = getConnection();
			$stmt = $conn->prepare(
				"UPDATE imagenes_producto 
                 SET imagen = ?, mime_type = ? 
                 WHERE id = ?"
			);

			if (!$stmt) {
				rollbackTransaction();
				throw new Exception('Error preparando query de actualización de imagen');
			}

			$stmt->bind_param('ssi', $imagenData, $mimeType, $imagenId);

			if (!$stmt->execute()) {
				$stmt->close();
				rollbackTransaction();
				throw new Exception('Error al actualizar imagen');
			}

			$stmt->close();
		} else {
			// Insertar nueva imagen
			$conn = getConnection();
			$stmt = $conn->prepare(
				"INSERT INTO imagenes_producto (producto_id, imagen, mime_type, es_principal) 
                 VALUES (?, ?, ?, 1)"
			);

			if (!$stmt) {
				rollbackTransaction();
				throw new Exception('Error preparando query de imagen');
			}

			$stmt->bind_param('iss', $productoId, $imagenData, $mimeType);

			if (!$stmt->execute()) {
				$stmt->close();
				rollbackTransaction();
				throw new Exception('Error al guardar imagen');
			}

			$stmt->close();
		}
	}

	// Confirmar transacción
	commitTransaction();

	// Obtener producto actualizado
	$getProductoQuery = "SELECT 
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
                         WHERE p.id_producto = ?
                         LIMIT 1";

	$productoResult = executeQuery($getProductoQuery, 'i', [$productoId]);
	$producto = $productoResult->fetch_assoc();

	// Agregar URL de imagen
	$producto['url_imagen'] = $producto['imagen_principal_id']
		? "/api/img.php?id=" . $producto['imagen_principal_id']
		: null;

	// Registrar actividad
	logActivity('actualizar_producto', "Producto actualizado: ID {$productoId}");

	// Respuesta
	successResponse($producto, 'Producto actualizado exitosamente');
} catch (Exception $e) {
	if (beginTransaction()) {
		rollbackTransaction();
	}
	error_log("Error actualizando producto: " . $e->getMessage());
	errorResponse('Error al actualizar producto: ' . $e->getMessage(), 500);
}
