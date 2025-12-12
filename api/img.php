<?php

/**
 * api/img.php
 * Sirve imágenes almacenadas en BLOB
 * GET: ?id=123
 */

require_once __DIR__ . '/../config/database.php';

// No requiere autenticación para poder mostrar imágenes en reportes públicos
// pero puedes agregar requireAuth() si lo necesitas

try {
	// Validar ID
	if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
		http_response_code(400);
		die('ID de imagen inválido');
	}

	$imageId = intval($_GET['id']);

	// Obtener imagen de la base de datos
	$query = "SELECT imagen, mime_type FROM imagenes_producto WHERE id = ? LIMIT 1";
	$result = executeQuery($query, 'i', [$imageId]);

	if (!$result || $result->num_rows === 0) {
		http_response_code(404);
		die('Imagen no encontrada');
	}

	$row = $result->fetch_assoc();
	$imagenData = $row['imagen'];
	$mimeType = $row['mime_type'];

	// Verificar que haya datos
	if (empty($imagenData)) {
		http_response_code(404);
		die('Imagen vacía');
	}

	// Configurar headers para imagen
	header('Content-Type: ' . $mimeType);
	header('Content-Length: ' . strlen($imagenData));
	header('Cache-Control: max-age=3600'); // Cache por 1 hora
	header('Pragma: cache');

	// Enviar imagen
	echo $imagenData;
} catch (Exception $e) {
	error_log("Error sirviendo imagen: " . $e->getMessage());
	http_response_code(500);
	die('Error al cargar imagen');
}
