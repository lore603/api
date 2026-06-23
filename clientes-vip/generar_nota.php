<?php
// 1. Evitar corrupción del PDF por errores de PHP
error_reporting(E_ALL);
ini_set('display_errors', 0);
header('Access-Control-Allow-Origin: http://localhost:4200');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit(); }

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../vendor/autoload.php';

use Dompdf\Dompdf;
use Dompdf\Options;

// --- FUNCIONES AUXILIARES ---
function imagen_a_base64($nombreArchivo) {
    $rutas = [
        __DIR__ . '/../assets/' . $nombreArchivo,
        __DIR__ . '/assets/' . $nombreArchivo,
        $_SERVER['DOCUMENT_ROOT'] . '/assets/' . $nombreArchivo,
        $_SERVER['DOCUMENT_ROOT'] . '/cris/assets/' . $nombreArchivo,
        __DIR__ . '/../public/assets/' . $nombreArchivo
    ];
    foreach ($rutas as $ruta) {
        if (file_exists($ruta) && is_readable($ruta)) {
            $datos = file_get_contents($ruta);
            if ($datos !== false) {
                $ext = strtolower(pathinfo($ruta, PATHINFO_EXTENSION));
                $mime = match($ext) {
                    'png' => 'image/png',
                    'jpg', 'jpeg' => 'image/jpeg',
                    default => 'image/png'
                };
                return 'data:' . $mime . ';base64,' . base64_encode($datos);
            }
        }
    }
    return '';
}

// --- LÓGICA DE DATOS ---
$pago_id = intval($_GET['id'] ?? 0);
if (!$pago_id) die('ID de pago no válido');

$stmt = $pdo->prepare("SELECT * FROM pagos_viaje WHERE id = ?");
$stmt->execute([$pago_id]);
$pago = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$pago) die('Pago no encontrado');

$items = [];
$cliente_nombre = '';
$cliente_email = '';
$cliente_telefono = '';
$tipo_pago = '';
$subtotal = 0;
$abono = $pago['monto'];

if (!empty($pago['viaje_id'])) {
    $tipo_pago = 'viaje';
    $stmt = $pdo->prepare("SELECT v.*, u.name as cliente_nombre, u.email, u.telefono FROM viajes_vip v JOIN users u ON v.cliente_id = u.id WHERE v.id = ?");
    $stmt->execute([$pago['viaje_id']]);
    $mov = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$mov) die('Movimiento no encontrado');
    $cliente_nombre = $mov['cliente_nombre'];
    $cliente_email = $mov['email'] ?? '';
    $cliente_telefono = $mov['telefono'] ?? '';
    $tipo_item = ($mov['tipo'] == 1) ? 'Viaje' : 'Pedido';
    $items[] = [
        'concepto' => $tipo_item . ' #' . $mov['id'] . ' - ' . $mov['fecha_viaje'],
        'kilos' => $mov['kilos'],
        'precio_unitario' => $mov['precio_venta'],
        'importe' => $mov['total_venta']
    ];
    $subtotal = $mov['total_venta'];
} elseif (!empty($pago['pedidos_ids'])) {
    $tipo_pago = 'pedidos';
    $pedidos_ids = json_decode($pago['pedidos_ids'], true);
    if (empty($pedidos_ids)) die('Lista de pedidos vacía');
    $placeholders = implode(',', array_fill(0, count($pedidos_ids), '?'));
    $stmt = $pdo->prepare("SELECT v.*, u.name as cliente_nombre, u.email, u.telefono FROM viajes_vip v JOIN users u ON v.cliente_id = u.id WHERE v.id IN ($placeholders) AND v.tipo = 2");
    $stmt->execute($pedidos_ids);
    $pedidos = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (count($pedidos) !== count($pedidos_ids)) die('Algunos pedidos no existen');
    $cliente_nombre = $pedidos[0]['cliente_nombre'];
    $cliente_email = $pedidos[0]['email'] ?? '';
    $cliente_telefono = $pedidos[0]['telefono'] ?? '';
    foreach ($pedidos as $ped) {
        $items[] = [
            'concepto' => 'Pedido #' . $ped['id'] . ' - ' . $ped['fecha_viaje'],
            'kilos' => $ped['kilos'],
            'precio_unitario' => $ped['precio_venta'],
            'importe' => $ped['total_venta']
        ];
        $subtotal += $ped['total_venta'];
    }
}

$saldo_pendiente = $subtotal - $abono;
$folio = str_pad($pago['id'], 8, '0', STR_PAD_LEFT);
$fecha_pago_formateada = date('d/m/Y', strtotime($pago['fecha_pago']));

$logo_base64 = imagen_a_base64('logoP.png');
$marca_base64 = imagen_a_base64('marca.png');

// --- HTML Y CSS ---
$html = '
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <style>
        @page { margin: 0.8cm 1.2cm; }
        body { font-family: "Helvetica", sans-serif; color: #333; margin: 0; padding-bottom: 60px; position: relative; }
        
        /* Marca de agua centrada matemáticamente para Landscape */
        .watermark { 
            position: fixed; top: 50%; left: 50%; width: 800px; 
            opacity: 0.25; z-index: -1000; transform: translate(-50%, -50%);
        }
        .watermark img { width: 100%; }

        /* Sello PAGADO: Arriba a la derecha en zona blanca */
        .stamp {
            position: absolute; top: -10px; right: -10px;
            border: 4px solid #2d5a27; color: #2d5a27; padding: 6px 20px;
            font-size: 30px; font-weight: bold; opacity: 0.15; transform: rotate(10deg);
            z-index: 500; border-radius: 10px;
        }

        /* ENCABEZADO: Triple columna (Equilibrio para centrado real) */
        .header-table { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        .side-col { width: 280px; vertical-align: middle; }
        
        .info-td { 
            vertical-align: middle; 
            text-align: center; 
            color: #2d5a27; 
        }
        .info-td strong { font-size: 26px; display: block; margin-bottom: 2px; }
        .subtitle { font-size: 15px; letter-spacing: 2px; font-weight: bold; display: block; }
        .details { font-weight: normal; font-size: 11px; margin-top: 5px; line-height: 1.2; }

        /* Estilos de Contenido */
        .banner { background-color: #2d5a27; color: white; padding: 10px 20px; border-radius: 5px; margin-bottom: 15px; }
        .banner table { width: 100%; color: white; }
        .banner h1 { margin: 0; font-size: 20px; text-transform: uppercase; letter-spacing: 1px; }

        .info-cards { width: 100%; border-collapse: separate; border-spacing: 10px 0; margin-bottom: 20px; }
        .info-cards td { width: 50%; padding: 12px; background: #f1f8f0; border: 1px solid #c3d7c1; border-radius: 8px; vertical-align: top; font-size: 12px; }
        .label { font-size: 10px; color: #2d5a27; font-weight: bold; display: block; margin-bottom: 4px; }

        .items-table { width: 100%; border-collapse: collapse; }
        .items-table th { background: #2d5a27; color: white; padding: 10px; font-size: 11px; text-align: left; }
        .items-table td { padding: 10px; border-bottom: 1px solid #ddd; font-size: 12px; }

        .total-box { width: 320px; background: #2d5a27; color: white; padding: 15px; float: right; border-radius: 8px; margin-top: 20px; }

        .footer { 
            position: fixed; bottom: 0; left: 0; right: 0;
            height: 50px; font-size: 10px; color: #777; text-align: center; 
            border-top: 1px solid #ddd; padding-top: 8px;
        }
        .text-right { text-align: right; }
    </style>
</head>
<body>
    <div class="watermark"><img src="' . $marca_base64 . '"></div>
    <div class="stamp">PAGADO</div>

    <table class="header-table">
        <tr>
            <td class="side-col">
                <img src="' . $logo_base64 . '" style="width: 280px; margin-left: -20px;">
            </td>
            <td class="info-td">
                <strong>COMERCIALIZADORA "CRIS"</strong>
                <span class="subtitle">PIÑAS Y SANDÍAS DE CALIDAD</span>
                <div class="details">
                    CRISTIAN DANIEL TIZAPANTZI | RFC: TIMC000825UL7<br>
                    CENTRAL DE ABASTOS PUEBLA, PUE. BODEGA C-14 | CP. 72019
                </div>
            </td>
            <td class="side-col">
                </td>
        </tr>
    </table>

    <div class="banner">
        <table>
            <tr>
                <td><h1>Comprobante de Pago</h1></td>
                <td class="text-right">FOLIO: <strong>' . $folio . '</strong> | FECHA: ' . $fecha_pago_formateada . '</td>
            </tr>
        </table>
    </div>

    <table class="info-cards">
        <tr>
            <td>
                <span class="label">RECEPTOR / CLIENTE</span>
                <strong style="font-size:14px;">' . htmlspecialchars($cliente_nombre) . '</strong><br>
                ' . htmlspecialchars($cliente_email) . ' | Tel: ' . htmlspecialchars($cliente_telefono) . '
            </td>
            <td>
                <span class="label">DETALLES DE LA TRANSACCIÓN</span>
                <strong>Método de Pago:</strong> ' . strtoupper(htmlspecialchars($pago['forma_pago'])) . '<br>
                <strong>ID Registro:</strong> PAG-' . $pago['id'] . '
            </td>
        </tr>
    </table>

    <table class="items-table">
        <thead>
            <tr>
                <th>CONCEPTO / DESCRIPCIÓN</th>
                <th class="text-right">PESO (KG)</th>
                <th class="text-right">PRECIO UNIT.</th>
                <th class="text-right">IMPORTE TOTAL</th>
            </tr>
        </thead>
        <tbody>';
foreach ($items as $item) {
    $html .= '<tr>
                <td>' . htmlspecialchars($item['concepto']) . '</td>
                <td class="text-right">' . number_format($item['kilos'], 2) . '</td>
                <td class="text-right">$' . number_format($item['precio_unitario'], 2) . '</td>
                <td class="text-right"><strong>$' . number_format($item['importe'], 2) . '</strong></td>
            </tr>';
}
$html .= '</tbody>
    </table>

    <div class="total-box">
        <table style="width:100%; color: white;">
            <tr><td class="text-right">SUBTOTAL:</td><td class="text-right">$' . number_format($subtotal, 2) . '</td></tr>';

if ($tipo_pago === 'viaje' && $abono < $subtotal) {
    $html .= '<tr><td class="text-right">MONTO ABONADO:</td><td class="text-right">$' . number_format($abono, 2) . '</td></tr>
              <tr><td class="text-right" style="font-size:16px; font-weight:bold;">SALDO PENDIENTE:</td><td class="text-right" style="font-size:16px; font-weight:bold;">$' . number_format($saldo_pendiente, 2) . '</td></tr>';
} else {
    $html .= '<tr><td class="text-right" style="font-size:18px; font-weight:bold;">TOTAL PAGADO:</td><td class="text-right" style="font-size:18px; font-weight:bold;">$' . number_format($abono, 2) . '</td></tr>';
}

$html .= '  </table>
    </div>

    <div class="footer">
        Este documento es un comprobante de pago interno de Comercializadora "CRIS".<br>
        <strong>Fecha Sistema:</strong> ' . $pago['created_at'] . ' | <strong>Emisión:</strong> ' . date('d/m/Y H:i:s') . '
    </div>
</body>
</html>';

// --- PROCESO DE SALIDA ---
ob_start();
$options = new Options();
$options->set('isRemoteEnabled', true);
$dompdf = new Dompdf($options);
$dompdf->loadHtml($html);
$dompdf->setPaper('A4', 'landscape');
$dompdf->render();

if (ob_get_length()) ob_end_clean();

header("Content-type: application/pdf");
header("Content-Disposition: attachment; filename=pago_cris_{$pago_id}.pdf");
echo $dompdf->output();
exit;