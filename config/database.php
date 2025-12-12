<?php
/**
 * config/database.php
 * Configuración de conexión a MySQL
 * Panadería Lambda
 */

// Configuración de la base de datos
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');  // Cambiar en producción
define('DB_NAME', 'panaderia_lambda');
define('DB_CHARSET', 'utf8mb4');

/**
 * Obtiene una conexión mysqli a la base de datos
 * @return mysqli|false Conexión o false en caso de error
 */
function getConnection() {
    static $conn = null;
    
    if ($conn === null) {
        // Crear conexión
        $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
        
        // Verificar conexión
        if ($conn->connect_error) {
            error_log("Error de conexión: " . $conn->connect_error);
            return false;
        }
        
        // Establecer charset
        if (!$conn->set_charset(DB_CHARSET)) {
            error_log("Error estableciendo charset: " . $conn->error);
            return false;
        }
    }
    
    return $conn;
}

/**
 * Cierra la conexión a la base de datos
 */
function closeConnection() {
    $conn = getConnection();
    if ($conn) {
        $conn->close();
    }
}

/**
 * Ejecuta una consulta preparada de manera segura
 * @param string $query Consulta SQL con marcadores ?
 * @param string $types Tipos de parámetros (i=int, d=double, s=string, b=blob)
 * @param array $params Parámetros para la consulta
 * @return mysqli_result|bool Resultado de la consulta o false
 */
function executeQuery($query, $types = '', $params = []) {
    $conn = getConnection();
    if (!$conn) {
        return false;
    }
    
    $stmt = $conn->prepare($query);
    if (!$stmt) {
        error_log("Error preparando consulta: " . $conn->error);
        return false;
    }
    
    // Vincular parámetros si existen
    if (!empty($types) && !empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    
    // Ejecutar
    if (!$stmt->execute()) {
        error_log("Error ejecutando consulta: " . $stmt->error);
        $stmt->close();
        return false;
    }
    
    // Obtener resultado
    $result = $stmt->get_result();
    $stmt->close();
    
    return $result;
}

/**
 * Inicia una transacción
 * @return bool True si se inició correctamente
 */
function beginTransaction() {
    $conn = getConnection();
    if (!$conn) {
        return false;
    }
    return $conn->begin_transaction();
}

/**
 * Confirma una transacción
 * @return bool True si se confirmó correctamente
 */
function commitTransaction() {
    $conn = getConnection();
    if (!$conn) {
        return false;
    }
    return $conn->commit();
}

/**
 * Revierte una transacción
 * @return bool True si se revirtió correctamente
 */
function rollbackTransaction() {
    $conn = getConnection();
    if (!$conn) {
        return false;
    }
    return $conn->rollback();
}

/**
 * Obtiene el último ID insertado
 * @return int ID insertado
 */
function getLastInsertId() {
    $conn = getConnection();
    if (!$conn) {
        return 0;
    }
    return $conn->insert_id;
}

/**
 * Escapa una cadena para SQL (usar solo cuando no se puedan usar preparadas)
 * @param string $str Cadena a escapar
 * @return string Cadena escapada
 */
function escapeString($str) {
    $conn = getConnection();
    if (!$conn) {
        return '';
    }
    return $conn->real_escape_string($str);
}

/**
 * Responde con JSON y termina la ejecución
 * @param array $data Datos a enviar
 * @param int $code Código HTTP
 */
function jsonResponse($data, $code = 200) {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Responde con un error JSON
 * @param string $message Mensaje de error
 * @param int $code Código HTTP
 */
function errorResponse($message, $code = 400) {
    jsonResponse([
        'success' => false,
        'error' => $message
    ], $code);
}

/**
 * Responde con éxito JSON
 * @param mixed $data Datos a enviar
 * @param string $message Mensaje opcional
 */
function successResponse($data = null, $message = 'Operación exitosa') {
    $response = [
        'success' => true,
        'message' => $message
    ];
    
    if ($data !== null) {
        $response['data'] = $data;
    }
    
    jsonResponse($response, 200);
}
?>