<?php
require_once '../config.php';
require_once '../vendor/autoload.php';

use Dompdf\Dompdf;
use Dompdf\Options;

// Obtener todos los clientes nuevos (role=5) con sus pedidos aprobados
$sql = "SELECT u.id, u.name, u.email, u.telefono, u.created_at, u.total_pagar,
               COUNT(p.id) as total_pedidos_aprobados,
               COALESCE(SUM(p.monto_total), 0) as suma_montos
        FROM users u
        LEFT JOIN pedidos_clientes p ON u.id = p.user_id AND p.estado = 'aprobado'
        WHERE u.role = 5 AND u.activo = 1
        GROUP BY u.id
        HAVING total_pedidos_aprobados > 0
        ORDER BY u.name ASC";
$stmt = $pdo->prepare($sql);
$stmt->execute();
$clientes = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Si no hay clientes, mostrar mensaje
if (empty($clientes)) {
    die('No hay clientes nuevos con pedidos aprobados.');
}

// Construir HTML del reporte
$html = '
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Reporte General - Clientes con Pedidos Aprobados</title>
    <style>
        body { font-family: "Segoe UI", Arial, sans-serif; margin: 20px; }
        h1 { color: #2E7D32; border-left: 5px solid #FFC107; padding-left: 15px; }
        .fecha { text-align: right; font-size: 12px; color: #666; margin-bottom: 20px; }
        table { width: 100%; border-collapse: collapse; margin-top: 15px; }
        th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
        th { background: #2E7D32; color: white; }
        .total-row { background: #f2f2f2; font-weight: bold; }
        .footer { margin-top: 30px; text-align: center; font-size: 11px; color: #888; }
    </style>
</head>
<body>
    <h1>Reporte de Clientes Nuevos con Pedidos Aprobados</h1>
    <div class="fecha">Generado: ' . date('d/m/Y H:i:s') . '</div>
    <table>
        <thead>
            <tr>
                <th>Nombre</th><th>Email</th><th>Teléfono</th><th>Fecha registro</th>
                <th>Pedidos aprobados</th><th>Monto total (MXN)</th><th>Saldo actual (MXN)</th>
            </tr>
        </thead>
        <tbody>';

$totalPedidosGlobal = 0;
$totalMontoGlobal = 0;
$totalSaldoGlobal = 0;

foreach ($clientes as $c) {
    $totalPedidosGlobal += $c['total_pedidos_aprobados'];
    $totalMontoGlobal += $c['suma_montos'];
    $totalSaldoGlobal += $c['total_pagar'];
    $html .= '<tr>
        <td>' . htmlspecialchars($c['name']) . '</td>
        <td>' . htmlspecialchars($c['email'] ?: '—') . '</td>
        <td>' . htmlspecialchars($c['telefono'] ?: '—') . '</td>
        <td>' . date('d/m/Y', strtotime($c['created_at'])) . '</td>
        <td style="text-align:center">' . $c['total_pedidos_aprobados'] . '</td>
        <td style="text-align:right">$ ' . number_format($c['suma_montos'], 2) . '</td>
        <td style="text-align:right">$ ' . number_format($c['total_pagar'], 2) . '</td>
    </tr>';
}

$html .= '<tr class="total-row">
    <td colspan="4"><strong>TOTALES</strong></td>
    <td style="text-align:center"><strong>' . $totalPedidosGlobal . '</strong></td>
    <td style="text-align:right"><strong>$ ' . number_format($totalMontoGlobal, 2) . '</strong></td>
    <td style="text-align:right"><strong>$ ' . number_format($totalSaldoGlobal, 2) . '</strong></td>
</tr>';

$html .= '</tbody>
    </table>
    <div class="footer">Reporte generado automáticamente por el sistema.</div>
</body>
</html>';

// Configurar Dompdf
$options = new Options();
$options->set('isRemoteEnabled', true);
$options->set('defaultFont', 'Arial');
$dompdf = new Dompdf($options);
$dompdf->loadHtml($html);
$dompdf->setPaper('A4', 'landscape'); // Horizontal para más columnas
$dompdf->render();

// Descargar el PDF
$dompdf->stream("reporte_general_clientes_" . date('Ymd_His') . ".pdf", array("Attachment" => true));
exit;
?>