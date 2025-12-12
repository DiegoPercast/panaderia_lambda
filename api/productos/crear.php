<?php

/**
 * api/productos/crear.php
 * Crea un nuevo producto con imagen en BLOB
 * POST: multipart/form-data con imagen
 */

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../includes/guards.php';

setCorsHeaders();
requireMethod('POST');
requireAdmin(); // Solo admin puede crear productos

try {
	// Validar datos requeridos
	$required = ['codigo', 'nombre', 'precio'];
	foreach ($required as $field) {
		if (!isset($_POST[$field]) || empty($_POST[$field])) {
			errorResponse("Campo requerido: $field", 400);
		}
	}

	$codigo = sanitizeString($_POST['codigo']);
	$nombre = sanitizeString($_POST['nombre']);
	$precio = floatval($_POST['precio']);
	$descripcion = isset($_POST['descripcion']) ? sanitizeString($_POST['descripcion']) : '';
	$existencia_inicial = isset($_POST['existencia']) ? intval($_POST['existencia']) : 0;

	// Validaciones
	if ($precio <= 0) {
		errorResponse('El precio debe ser mayor a 0', 400);
	}

	if ($existencia_inicial < 0) {
		errorResponse('La existencia no puede ser negativa', 400);
	}

	// Verificar que el código no exista
	$checkQuery = "SELECT id_producto FROM productos WHERE codigo = ? LIMIT 1";
	$checkResult = executeQuery($checkQuery, 's', [$codigo]);

	if ($checkResult && $checkResult->num_rows > 0) {
		errorResponse('El código de producto ya existe', 400);
	}

	// Iniciar transacción
	beginTransaction();

	// Insertar producto
	$insertQuery = "INSERT INTO productos (codigo, nombre, precio, descripcion, stock, activo) 
                    VALUES (?, ?, ?, ?, ?, 1)";

	$result = executeQuery($insertQuery, 'ssdsi', [
		$codigo,
		$nombre,
		$precio,
		$descripcion,
		$existencia_inicial
	]);

	if (!$result) {
		rollbackTransaction();
		throw new Exception('Error al insertar producto');
	}

	$productoId = getLastInsertId();

	// Insertar en existencias
	$existenciasQuery = "INSERT INTO existencias (producto_id, cantidad) VALUES (?, ?)";
	$existenciasResult = executeQuery($existenciasQuery, 'ii', [$productoId, $existencia_inicial]);

	if (!$existenciasResult) {
		rollbackTransaction();
		throw new Exception('Error al crear registro de existencias');
	}

	// Procesar imagen si se envió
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

		// Insertar imagen en BLOB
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

	// Confirmar transacción
	commitTransaction();

	// Registrar actividad
	logActivity('crear_producto', "Producto creado: $codigo - $nombre");

	// Respuesta
	successResponse([
		'id' => $productoId,
		'codigo' => $codigo,
		'nombre' => $nombre,
		'precio' => $precio,
		'existencia' => $existencia_inicial
	], 'Producto creado exitosamente');
} catch (Exception $e) {
	if (beginTransaction()) {
		rollbackTransaction();
	}
	error_log("Error creando producto: " . $e->getMessage());
	errorResponse('Error al crear producto: ' . $e->getMessage(), 500);
}
