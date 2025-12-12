<?php

/**
 * includes/guards.php
 * Guards para protección de rutas según rol
 * Panadería Lambda
 */

require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/database.php';

/**
 * Guard: Requiere que el usuario esté autenticado
 * Si no está autenticado, retorna error 401
 */
function requireAuth()
{
	if (!isLoggedIn() || !isSessionValid()) {
		errorResponse('No autenticado. Inicie sesión.', 401);
	}

	// Actualizar actividad
	updateSessionActivity();
}

/**
 * Guard: Requiere rol de administrador
 * Si no es admin, retorna error 403
 */
function requireAdmin()
{
	requireAuth();

	if (!isAdmin()) {
		errorResponse('Acceso denegado. Se requiere rol de administrador.', 403);
	}
}

/**
 * Guard: Requiere rol de operador o superior
 * Si no tiene acceso, retorna error 403
 */
function requireOperator()
{
	requireAuth();

	if (!isOperator() && !isAdmin()) {
		errorResponse('Acceso denegado. Se requiere rol de operador o superior.', 403);
	}
}

/**
 * Guard: Permite solo admin u operador (cualquiera de los dos)
 */
function requireAnyRole()
{
	requireAuth();
	// Si llegó aquí, ya está autenticado
}

/**
 * Verifica headers CORS para APIs
 */
function setCorsHeaders()
{
	// Permitir solicitudes desde el mismo origen
	header('Access-Control-Allow-Origin: *');
	header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
	header('Access-Control-Allow-Headers: Content-Type, Authorization');
	header('Access-Control-Allow-Credentials: true');

	// Manejar preflight requests
	if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
		http_response_code(200);
		exit;
	}
}

/**
 * Verifica el método HTTP de la solicitud
 * @param string|array $method Método(s) permitido(s)
 */
function requireMethod($method)
{
	$methods = is_array($method) ? $method : [$method];
	$currentMethod = $_SERVER['REQUEST_METHOD'];

	if (!in_array($currentMethod, $methods)) {
		errorResponse('Método no permitido', 405);
	}
}

/**
 * Obtiene el cuerpo de la solicitud como JSON
 * @return array|null Datos parseados o null si hay error
 */
function getJsonInput()
{
	$input = file_get_contents('php://input');

	if (empty($input)) {
		return null;
	}

	$data = json_decode($input, true);

	if (json_last_error() !== JSON_ERROR_NONE) {
		errorResponse('JSON inválido: ' . json_last_error_msg(), 400);
	}

	return $data;
}

/**
 * Valida que los campos requeridos existan en los datos
 * @param array $data Datos a validar
 * @param array $required Campos requeridos
 * @return bool True si todos los campos existen
 */
function validateRequired($data, $required)
{
	$missing = [];

	foreach ($required as $field) {
		if (!isset($data[$field]) || $data[$field] === '' || $data[$field] === null) {
			$missing[] = $field;
		}
	}

	if (!empty($missing)) {
		errorResponse('Campos requeridos faltantes: ' . implode(', ', $missing), 400);
	}

	return true;
}

/**
 * Sanitiza una cadena de texto
 * @param string $str Cadena a sanitizar
 * @return string Cadena sanitizada
 */
function sanitizeString($str)
{
	return htmlspecialchars(trim($str), ENT_QUOTES, 'UTF-8');
}

/**
 * Valida un email
 * @param string $email Email a validar
 * @return bool True si es válido
 */
function validateEmail($email)
{
	return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

/**
 * Valida un número entero positivo
 * @param mixed $num Número a validar
 * @return bool True si es válido
 */
function validatePositiveInt($num)
{
	return filter_var($num, FILTER_VALIDATE_INT) !== false && $num > 0;
}

/**
 * Valida un número decimal positivo
 * @param mixed $num Número a validar
 * @return bool True si es válido
 */
function validatePositiveDecimal($num)
{
	return is_numeric($num) && $num > 0;
}

/**
 * Registra un log de actividad
 * @param string $action Acción realizada
 * @param string $details Detalles opcionales
 */
function logActivity($action, $details = '')
{
	$user = getSessionUser();
	$userId = $user['id'] ?? null;
	$username = $user['username'] ?? 'sistema';

	$logEntry = sprintf(
		"[%s] Usuario: %s (ID: %s) - Acción: %s - Detalles: %s\n",
		date('Y-m-d H:i:s'),
		$username,
		$userId,
		$action,
		$details
	);

	// Escribir en archivo de log
	$logFile = __DIR__ . '/../logs/activity.log';
	$logDir = dirname($logFile);

	if (!is_dir($logDir)) {
		mkdir($logDir, 0755, true);
	}

	error_log($logEntry, 3, $logFile);
}
