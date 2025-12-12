<?php
/**
 * api/compras/listar.php
 * Lista compras con paginación y filtros
 * GET: ?page=1&limit=20&fecha_inicio=2024-01-01&fecha_fin=2024-12-31&proveedor=nombre
 */

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../includes/guards.php';

setCorsHeaders();
requireMethod('GET');
requireAdmin(); // Solo admin puede ver compras

try {
    // Obtener parámetros
    $page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
    $limit = isset($_GET['limit']) ? max(1, min(100, intval($_GET['limit']))) : 20;
    $fechaInicio = isset($_GET['fecha_inicio']) ? $_GET['fecha_inicio'] : null;
    $fechaFin = isset($_GET['fecha_fin']) ? $_GET['fecha_fin'] : null;
    $proveedor = isset($_GET['proveedor']) ? sanitizeString($_GET['proveedor']) : null;
    $folio = isset($_GET['folio']) ? sanitizeString($_GET['folio']) : null;
    
    $offset = ($page - 1) * $limit;
    
    // Construir WHERE
    $whereConditions = [];
    $params = [];
    $types = '';
    
    // Filtro por rango de fechas
    if ($fechaInicio && $fechaFin) {
        $whereConditions[] = "DATE(c.fecha) BETWEEN ? AND ?";
        $params[] = $fechaInicio;
        $params[] = $fechaFin;
        $types .= 'ss';
    } elseif ($fechaInicio) {
        $whereConditions[] = "DATE(c.fecha) >= ?";
        $params[] = $fechaInicio;
        $types .= 's';
    } elseif ($fechaFin) {
        $whereConditions[] = "DATE(c.fecha) <= ?";
        $params[] = $fechaFin;
        $types .= 's';
    }
    
    // Filtro por proveedor
    if ($proveedor) {
        $whereConditions[] = "c.proveedor LIKE ?";
        $params[] = "%{$proveedor}%";
        $types .= 's';
    }
    
    // Filtro por folio
    if ($folio) {
        $whereConditions[] = "c.folio LIKE ?";
        $params[] = "%{$folio}%";
        $types .= 's';
    }
    
    $whereClause = !empty($whereConditions) 
        ? 'WHERE ' . implode(' AND ', $whereConditions) 
        : '';
    
    // Contar total
    $countQuery = "SELECT COUNT(*) as total FROM compras c $whereClause";
    $countResult = executeQuery($countQuery, $types, $params);
    $totalRecords = $countResult ? $countResult->fetch_assoc()['total'] : 0;
    $totalPages = ceil($totalRecords / $limit);
    
    // Obtener compras
    $query = "SELECT 
                c.id_compras,
                c.folio,
                c.fecha,
                c.proveedor,
                c.total,
                c.observaciones,
                u.username as usuario,
                u.nombre_completo as usuario_nombre,
                (SELECT COUNT(*) FROM detalles_compras dc 
                 WHERE dc.compra_id = c.id_compras) as num_items
              FROM compras c
              INNER JOIN usuarios u ON c.usuario_id = u.id_usuario
              $whereClause
              ORDER BY c.fecha DESC
              LIMIT ? OFFSET ?";
    
    $params[] = $limit;
    $params[] = $offset;
    $types .= 'ii';
    
    $result = executeQuery($query, $types, $params);
    
    if (!$result) {
        throw new Exception('Error al obtener compras');
    }
    
    $compras = [];
    while ($row = $result->fetch_assoc()) {
        $compras[] = [
            'id_compras' => intval($row['id_compras']),
            'folio' => $row['folio'],
            'fecha' => $row['fecha'],
            'proveedor' => $row['proveedor'],
            'total' => floatval($row['total']),
            'observaciones' => $row['observaciones'],
            'usuario' => $row['usuario_nombre'] ?: $row['usuario'],
            'num_items' => intval($row['num_items'])
        ];
    }
    
    // Calcular totales
    $totalComprado = array_sum(array_column($compras, 'total'));
    
    // Respuesta
    successResponse([
        'compras' => $compras,
        'pagination' => [
            'current_page' => $page,
            'total_pages' => $totalPages,
            'total_records' => $totalRecords,
            'limit' => $limit,
            'has_next' => $page < $totalPages,
            'has_prev' => $page > 1
        ],
        'totales' => [
            'total_comprado' => $totalComprado
        ]
    ]);
    
} catch (Exception $e) {
    error_log("Error listando compras: " . $e->getMessage());
    errorResponse('Error al obtener compras', 500);
}
?>