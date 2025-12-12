<?php

/**
 * prints/reporte.php
 * Genera reportes imprimibles en formato A4/Letter
 * GET: ?tipo=inventario|ventas|compras&formato=html|pdf&[parámetros específicos]
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../includes/guards.php';

// Verificar autenticación
requireAuth();

// Obtener parámetros
$tipo = isset($_GET['tipo']) ? $_GET['tipo'] : 'inventario';
$formato = isset($_GET['formato']) ? $_GET['formato'] : 'html';

// Cargar datos según tipo de reporte
switch ($tipo) {
	case 'inventario':
		$datos = obtenerDatosInventario();
		break;
	case 'ventas':
		$datos = obtenerDatosVentas();
		break;
	case 'compras':
		$datos = obtenerDatosCompras();
		break;
	default:
		die('Tipo de reporte no válido');
}

// Renderizar según formato
if ($formato === 'pdf') {
	// TODO: Implementar generación de PDF con una librería como TCPDF o mPDF
	die('Generación de PDF en desarrollo');
} else {
	renderizarHTML($tipo, $datos);
}

/**
 * Obtiene datos para reporte de inventario
 */
function obtenerDatosInventario()
{
	$search = isset($_GET['q']) ? sanitizeString($_GET['q']) : '';
	$activo = isset($_GET['activo']) ? $_GET['activo'] : '1';

	$whereConditions = [];
	$params = [];
	$types = '';

	if (!empty($search)) {
		$whereConditions[] = "(p.codigo LIKE ? OR p.nombre LIKE ?)";
		$searchParam = "%{$search}%";
		$params[] = $searchParam;
		$params[] = $searchParam;
		$types .= 'ss';
	}

	if ($activo !== 'all') {
		$whereConditions[] = "p.activo = ?";
		$params[] = ($activo == '1') ? 1 : 0;
		$types .= 'i';
	}

	$whereClause = !empty($whereConditions)
		? 'WHERE ' . implode(' AND ', $whereConditions)
		: '';

	$query = "SELECT 
                p.codigo,
                p.nombre,
                p.precio,
                COALESCE(e.cantidad, 0) as existencia,
                p.activo
              FROM productos p
              LEFT JOIN existencias e ON p.id_producto = e.producto_id
              $whereClause
              ORDER BY p.nombre ASC";

	$result = executeQuery($query, $types, $params);

	$productos = [];
	$totales = [
		'total_productos' => 0,
		'suma_existencias' => 0
	];

	if ($result) {
		while ($row = $result->fetch_assoc()) {
			$productos[] = $row;
			$totales['total_productos']++;
			$totales['suma_existencias'] += intval($row['existencia']);
		}
	}

	return [
		'titulo' => 'Reporte de Inventario Actual',
		'productos' => $productos,
		'totales' => $totales,
		'filtros' => [
			'busqueda' => $search ?: 'Ninguno',
			'estado' => $activo === 'all' ? 'Todos' : ($activo == '1' ? 'Solo activos' : 'Solo inactivos')
		]
	];
}

/**
 * Obtiene datos para reporte de ventas
 */
function obtenerDatosVentas()
{
	$fechaInicio = isset($_GET['fecha_inicio']) ? $_GET['fecha_inicio'] : date('Y-m-01');
	$fechaFin = isset($_GET['fecha_fin']) ? $_GET['fecha_fin'] : date('Y-m-d');

	$query = "SELECT 
                v.folio,
                v.fecha_hora,
                u.nombre_completo as cajero,
                u.username as cajero_username,
                v.subtotal,
                v.iva,
                v.total
              FROM ventas v
              INNER JOIN usuarios u ON v.usuario_id = u.id_usuario
              WHERE DATE(v.fecha_hora) BETWEEN ? AND ?
              ORDER BY v.fecha_hora DESC";

	$result = executeQuery($query, 'ss', [$fechaInicio, $fechaFin]);

	$ventas = [];
	$totales = [
		'importe_total' => 0,
		'numero_tickets' => 0
	];

	if ($result) {
		while ($row = $result->fetch_assoc()) {
			$row['cajero'] = $row['cajero'] ?: $row['cajero_username'];
			unset($row['cajero_username']);
			$ventas[] = $row;
			$totales['importe_total'] += floatval($row['total']);
			$totales['numero_tickets']++;
		}
	}

	$totales['ticket_promedio'] = $totales['numero_tickets'] > 0
		? $totales['importe_total'] / $totales['numero_tickets']
		: 0;

	return [
		'titulo' => 'Reporte de Ventas',
		'ventas' => $ventas,
		'totales' => $totales,
		'filtros' => [
			'fecha_inicio' => $fechaInicio,
			'fecha_fin' => $fechaFin
		]
	];
}

/**
 * Obtiene datos para reporte de compras
 */
function obtenerDatosCompras()
{
	$fechaInicio = isset($_GET['fecha_inicio']) ? $_GET['fecha_inicio'] : date('Y-m-01');
	$fechaFin = isset($_GET['fecha_fin']) ? $_GET['fecha_fin'] : date('Y-m-d');

	$query = "SELECT 
                c.folio,
                c.fecha,
                c.proveedor,
                c.total,
                u.username as usuario,
                u.nombre_completo as usuario_nombre
              FROM compras c
              INNER JOIN usuarios u ON c.usuario_id = u.id_usuario
              WHERE DATE(c.fecha) BETWEEN ? AND ?
              ORDER BY c.fecha DESC";

	$result = executeQuery($query, 'ss', [$fechaInicio, $fechaFin]);

	$compras = [];
	$totalImporte = 0;

	if ($result) {
		while ($row = $result->fetch_assoc()) {
			$row['usuario'] = $row['usuario_nombre'] ?: $row['usuario'];
			unset($row['usuario_nombre']);
			$compras[] = $row;
			$totalImporte += floatval($row['total']);
		}
	}

	return [
		'titulo' => 'Reporte de Compras',
		'compras' => $compras,
		'totales' => [
			'importe_total' => $totalImporte,
			'numero_compras' => count($compras)
		],
		'filtros' => [
			'fecha_inicio' => $fechaInicio,
			'fecha_fin' => $fechaFin
		]
	];
}

/**
 * Renderiza el reporte en HTML
 */
function renderizarHTML($tipo, $datos)
{
	$usuario = getSessionUsername();
	$fechaGeneracion = date('Y-m-d H:i:s');
?>
	<!DOCTYPE html>
	<html lang="es">

	<head>
		<meta charset="UTF-8">
		<meta name="viewport" content="width=device-width, initial-scale=1.0">
		<title><?= htmlspecialchars($datos['titulo']) ?> - Panadería Lambda</title>
		<style>
			@page {
				size: A4;
				margin: 15mm;
			}

			* {
				margin: 0;
				padding: 0;
				box-sizing: border-box;
			}

			body {
				font-family: Arial, sans-serif;
				font-size: 10pt;
				line-height: 1.4;
				color: #000;
			}

			.header {
				text-align: center;
				margin-bottom: 20px;
				border-bottom: 2px solid #333;
				padding-bottom: 15px;
			}

			.logo {
				font-size: 24pt;
				font-weight: bold;
				margin-bottom: 5px;
			}

			.report-title {
				font-size: 16pt;
				font-weight: bold;
				margin: 10px 0;
			}

			.report-info {
				background: #f5f5f5;
				padding: 10px;
				margin-bottom: 20px;
				border: 1px solid #ddd;
			}

			.report-info p {
				margin-bottom: 5px;
			}

			table {
				width: 100%;
				border-collapse: collapse;
				margin-bottom: 20px;
			}

			thead {
				background: #333;
				color: white;
			}

			th {
				padding: 8px;
				text-align: left;
				font-weight: bold;
				border: 1px solid #333;
			}

			td {
				padding: 6px 8px;
				border: 1px solid #ddd;
			}

			tbody tr:nth-child(even) {
				background: #f8f9fa;
			}

			.text-right {
				text-align: right;
			}

			.totals {
				background: #f0f0f0;
				padding: 15px;
				border: 2px solid #333;
				margin-top: 20px;
			}

			.totals h3 {
				margin-bottom: 10px;
				font-size: 12pt;
			}

			.totals p {
				margin-bottom: 5px;
			}

			.footer {
				margin-top: 30px;
				padding-top: 15px;
				border-top: 1px solid #ddd;
				font-size: 9pt;
				color: #666;
			}

			@media print {
				.no-print {
					display: none;
				}

				thead {
					display: table-header-group;
				}

				tr {
					page-break-inside: avoid;
				}
			}
		</style>
	</head>

	<body>
		<div class="header">
			<div class="logo">🥖 PANADERÍA LAMBDA</div>
			<div class="report-title"><?= htmlspecialchars($datos['titulo']) ?></div>
		</div>

		<div class="report-info">
			<p><strong>Fecha de generación:</strong> <?= $fechaGeneracion ?></p>
			<p><strong>Generado por:</strong> <?= htmlspecialchars($usuario) ?></p>
			<?php if (isset($datos['filtros'])): ?>
				<?php foreach ($datos['filtros'] as $key => $value): ?>
					<p><strong><?= ucfirst(str_replace('_', ' ', $key)) ?>:</strong> <?= htmlspecialchars($value) ?></p>
				<?php endforeach; ?>
			<?php endif; ?>
		</div>

		<?php if ($tipo === 'inventario'): ?>
			<table>
				<thead>
					<tr>
						<th>Código</th>
						<th>Nombre</th>
						<th class="text-right">Precio</th>
						<th class="text-right">Existencia</th>
						<th>Estado</th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($datos['productos'] as $p): ?>
						<tr>
							<td><?= htmlspecialchars($p['codigo']) ?></td>
							<td><?= htmlspecialchars($p['nombre']) ?></td>
							<td class="text-right">$<?= number_format($p['precio'], 2) ?></td>
							<td class="text-right"><?= $p['existencia'] ?></td>
							<td><?= $p['activo'] == 1 ? 'ACTIVO' : 'INACTIVO' ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<div class="totals">
				<h3>TOTALES</h3>
				<p><strong>Total de productos listados:</strong> <?= $datos['totales']['total_productos'] ?></p>
				<p><strong>Suma de existencias:</strong> <?= $datos['totales']['suma_existencias'] ?></p>
			</div>

		<?php elseif ($tipo === 'ventas'): ?>
			<table>
				<thead>
					<tr>
						<th>Folio</th>
						<th>Fecha/Hora</th>
						<th>Cajero</th>
						<th class="text-right">Subtotal</th>
						<th class="text-right">IVA</th>
						<th class="text-right">Total</th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($datos['ventas'] as $v): ?>
						<tr>
							<td><?= htmlspecialchars($v['folio']) ?></td>
							<td><?= date('d/m/Y H:i', strtotime($v['fecha_hora'])) ?></td>
							<td><?= htmlspecialchars($v['cajero']) ?></td>
							<td class="text-right">$<?= number_format($v['subtotal'], 2) ?></td>
							<td class="text-right">$<?= number_format($v['iva'], 2) ?></td>
							<td class="text-right"><strong>$<?= number_format($v['total'], 2) ?></strong></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<div class="totals">
				<h3>TOTALES</h3>
				<p><strong>Importe total facturado:</strong> $<?= number_format($datos['totales']['importe_total'], 2) ?></p>
				<p><strong>Número de tickets:</strong> <?= $datos['totales']['numero_tickets'] ?></p>
				<p><strong>Ticket promedio:</strong> $<?= number_format($datos['totales']['ticket_promedio'], 2) ?></p>
			</div>

		<?php elseif ($tipo === 'compras'): ?>
			<table>
				<thead>
					<tr>
						<th>Folio</th>
						<th>Fecha</th>
						<th>Proveedor</th>
						<th>Usuario</th>
						<th class="text-right">Total</th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($datos['compras'] as $c): ?>
						<tr>
							<td><?= htmlspecialchars($c['folio']) ?></td>
							<td><?= date('d/m/Y H:i', strtotime($c['fecha'])) ?></td>
							<td><?= htmlspecialchars($c['proveedor']) ?></td>
							<td><?= htmlspecialchars($c['usuario']) ?></td>
							<td class="text-right"><strong>$<?= number_format($c['total'], 2) ?></strong></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<div class="totals">
				<h3>TOTALES</h3>
				<p><strong>Número de compras:</strong> <?= $datos['totales']['numero_compras'] ?></p>
				<p><strong>Importe total comprado:</strong> $<?= number_format($datos['totales']['importe_total'], 2) ?></p>
			</div>
		<?php endif; ?>

		<div class="footer">
			<p><strong>Responsable:</strong> <?= htmlspecialchars($usuario) ?></p>
			<p><strong>Firma/Vo. Bo.:</strong> _______________________________</p>
			<p style="text-align: right;">Página 1 de 1</p>
		</div>

		<script class="no-print">
			window.onload = function() {
				window.print();
			};
		</script>
	</body>

	</html>
<?php
}
?>