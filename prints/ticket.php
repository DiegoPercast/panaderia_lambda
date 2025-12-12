<?php

/**
 * prints/ticket.php
 * Genera ticket de venta en formato 80x40mm
 * GET: ?folio=V-20241210-001
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/session.php';

// Obtener folio
if (!isset($_GET['folio'])) {
	die('Folio requerido');
}

$folio = sanitizeString($_GET['folio']);

// Consultar venta
$query = "SELECT 
            v.id_ventas,
            v.folio,
            v.fecha_hora,
            v.subtotal,
            v.iva,
            v.total,
            u.username as cajero,
            u.nombre_completo as cajero_nombre
          FROM ventas v
          INNER JOIN usuarios u ON v.usuario_id = u.id_usuario
          WHERE v.folio = ?
          LIMIT 1";

$result = executeQuery($query, 's', [$folio]);

if (!$result || $result->num_rows === 0) {
	die('Venta no encontrada');
}

$venta = $result->fetch_assoc();

// Consultar detalles
$detallesQuery = "SELECT 
                    dv.cantidad,
                    dv.precio_unitario,
                    dv.total as importe,
                    p.nombre as descripcion
                  FROM detalles_ventas dv
                  INNER JOIN productos p ON dv.producto_id = p.id_producto
                  WHERE dv.venta_id = ?";

$detallesResult = executeQuery($detallesQuery, 'i', [$venta['id_ventas']]);
$detalles = [];

while ($row = $detallesResult->fetch_assoc()) {
	$detalles[] = $row;
}

// Formatear fecha
$fechaHora = date('Y-m-d H:i', strtotime($venta['fecha_hora']));
$cajero = $venta['cajero_nombre'] ?: $venta['cajero'];
?>
<!DOCTYPE html>
<html lang="es">

<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>Ticket <?= htmlspecialchars($folio) ?></title>
	<style>
		@page {
			size: 80mm 40mm;
			margin: 0;
		}

		* {
			margin: 0;
			padding: 0;
			box-sizing: border-box;
		}

		body {
			font-family: 'Courier New', monospace;
			font-size: 10px;
			line-height: 1.3;
			padding: 3mm;
			width: 80mm;
		}

		.ticket-header {
			text-align: center;
			margin-bottom: 3mm;
			border-bottom: 1px dashed #000;
			padding-bottom: 2mm;
		}

		.logo {
			font-size: 18px;
			font-weight: bold;
			margin-bottom: 1mm;
		}

		.negocio {
			font-size: 11px;
			font-weight: bold;
		}

		.info {
			font-size: 9px;
		}

		.ticket-info {
			margin: 2mm 0;
			font-size: 9px;
		}

		.ticket-info-line {
			display: flex;
			justify-content: space-between;
			margin-bottom: 1mm;
		}

		.items {
			border-top: 1px dashed #000;
			border-bottom: 1px dashed #000;
			padding: 2mm 0;
			margin: 2mm 0;
		}

		.item {
			margin-bottom: 2mm;
		}

		.item-line1 {
			display: flex;
			justify-content: space-between;
			margin-bottom: 0.5mm;
		}

		.item-desc {
			flex: 1;
			overflow: hidden;
			text-overflow: ellipsis;
			white-space: nowrap;
		}

		.item-line2 {
			display: flex;
			justify-content: space-between;
			font-size: 9px;
			padding-left: 3mm;
		}

		.totales {
			margin: 2mm 0;
		}

		.total-line {
			display: flex;
			justify-content: space-between;
			margin-bottom: 1mm;
		}

		.total-line.final {
			font-size: 12px;
			font-weight: bold;
			border-top: 1px solid #000;
			padding-top: 1mm;
			margin-top: 2mm;
		}

		.footer {
			text-align: center;
			margin-top: 3mm;
			border-top: 1px dashed #000;
			padding-top: 2mm;
			font-size: 9px;
		}

		.footer p {
			margin-bottom: 1mm;
		}

		@media print {
			body {
				width: 80mm;
			}

			.no-print {
				display: none;
			}
		}
	</style>
</head>

<body>
	<div class="ticket-header">
		<div class="logo">PANADERÍA LAMBDA</div>
		<div class="negocio">Pan Artesanal y Repostería</div>
		<div class="info">RFC: PLA240101XXX</div>
		<div class="info">Av. Ejemplo #123, Mazatlán, SIN</div>
		<div class="info">Tel: (669) 123-4567</div>
	</div>

	<div class="ticket-info">
		<div class="ticket-info-line">
			<span>Folio:</span>
			<span><strong><?= htmlspecialchars($folio) ?></strong></span>
		</div>
		<div class="ticket-info-line">
			<span>Fecha:</span>
			<span><?= $fechaHora ?></span>
		</div>
		<div class="ticket-info-line">
			<span>Cajero:</span>
			<span><?= htmlspecialchars($cajero) ?></span>
		</div>
	</div>

	<div class="items">
		<?php foreach ($detalles as $item): ?>
			<div class="item">
				<div class="item-line1">
					<span class="item-desc"><?= htmlspecialchars($item['descripcion']) ?></span>
				</div>
				<div class="item-line2">
					<span><?= $item['cantidad'] ?> × $<?= number_format($item['precio_unitario'], 2) ?></span>
					<span>$<?= number_format($item['importe'], 2) ?></span>
				</div>
			</div>
		<?php endforeach; ?>
	</div>

	<div class="totales">
		<div class="total-line">
			<span>Subtotal:</span>
			<span>$<?= number_format($venta['subtotal'], 2) ?></span>
		</div>
		<div class="total-line">
			<span>IVA (16%):</span>
			<span>$<?= number_format($venta['iva'], 2) ?></span>
		</div>
		<div class="total-line final">
			<span>TOTAL:</span>
			<span>$<?= number_format($venta['total'], 2) ?></span>
		</div>
	</div>

	<div class="footer">
		<p><strong>¡Gracias por su compra!</strong></p>
		<p>Cambios solo con ticket en las próximas 24 hrs</p>
		<p>Precios con IVA incluido</p>
	</div>

	<script class="no-print">
		// Imprimir automáticamente al cargar
		window.onload = function() {
			window.print();
		};
	</script>
</body>

</html>