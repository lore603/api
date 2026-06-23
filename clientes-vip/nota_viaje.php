<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
header('Access-Control-Allow-Origin: http://localhost:4200');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') exit();

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../vendor/autoload.php';

use Dompdf\Dompdf;
use Dompdf\Options;

// -------------------------------------------------------------------
// FUNCIONES AUXILIARES (imágenes, letras, etc.)
// -------------------------------------------------------------------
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
                    'gif' => 'image/gif',
                    default => 'image/png'
                };
                return 'data:' . $mime . ';base64,' . base64_encode($datos);
            }
        }
    }
    return '';
}

function convertir_entero_a_letras($numero) {
    $numero = (int)$numero;
    $unidades = ['', 'UN', 'DOS', 'TRES', 'CUATRO', 'CINCO', 'SEIS', 'SIETE', 'OCHO', 'NUEVE'];
    $decenas_especiales = [10 => 'DIEZ', 11 => 'ONCE', 12 => 'DOCE', 13 => 'TRECE', 14 => 'CATORCE', 15 => 'QUINCE', 16 => 'DIECISÉIS', 17 => 'DIECISIETE', 18 => 'DIECIOCHO', 19 => 'DIECINUEVE'];
    $decenas = [2 => 'VEINTE', 3 => 'TREINTA', 4 => 'CUARENTA', 5 => 'CINCUENTA', 6 => 'SESENTA', 7 => 'SETENTA', 8 => 'OCHENTA', 9 => 'NOVENTA'];
    $centenas = [100 => 'CIEN', 200 => 'DOSCIENTOS', 300 => 'TRESCIENTOS', 400 => 'CUATROCIENTOS', 500 => 'QUINIENTOS', 600 => 'SEISCIENTOS', 700 => 'SETECIENTOS', 800 => 'OCHOCIENTOS', 900 => 'NOVECIENTOS'];

    if ($numero == 0) return 'CERO';
    if ($numero < 0) return 'MENOS ' . convertir_entero_a_letras(-$numero);

    $letras = '';
    if ($numero >= 1000000) {
        $millones = floor($numero / 1000000);
        $resto = $numero % 1000000;
        $letras .= ($millones == 1 ? 'UN MILLÓN' : convertir_entero_a_letras($millones) . ' MILLONES');
        if ($resto > 0) $letras .= ' ';
        $numero = $resto;
    }
    if ($numero >= 1000) {
        $miles = floor($numero / 1000);
        $resto = $numero % 1000;
        $letras .= ($miles == 1 ? 'MIL' : convertir_entero_a_letras($miles) . ' MIL');
        if ($resto > 0) $letras .= ' ';
        $numero = $resto;
    }
    if ($numero >= 100) {
        $centena = floor($numero / 100) * 100;
        $resto = $numero % 100;
        if ($centena == 100 && $resto > 0) $letras .= 'CIENTO';
        else $letras .= $centenas[$centena];
        if ($resto > 0) $letras .= ' ';
        $numero = $resto;
    }
    if ($numero >= 20) {
        $decena = floor($numero / 10);
        $unidad = $numero % 10;
        $letras .= $decenas[$decena];
        if ($unidad > 0) $letras .= ' Y ' . $unidades[$unidad];
    } elseif ($numero >= 10) {
        $letras .= $decenas_especiales[$numero];
    } elseif ($numero > 0) {
        $letras .= $unidades[$numero];
    }
    return trim($letras);
}

function numero_a_letras_moneda($numero) {
    $numero = number_format($numero, 2, '.', '');
    $partes = explode('.', $numero);
    $enteros = (int)$partes[0];
    $centavos = str_pad($partes[1], 2, '0', STR_PAD_RIGHT);
    return convertir_entero_a_letras($enteros) . ' PESOS ' . $centavos . '/100 MXN';
}

// -------------------------------------------------------------------
// OBTENER IDs (múltiple o individual)
// -------------------------------------------------------------------
$ids_param = $_GET['ids'] ?? $_GET['id'] ?? null;
if (!$ids_param) die('No se seleccionó ningún viaje');

// Convertir a array de enteros
$ids = array_map('intval', explode(',', $ids_param));
$ids = array_filter($ids);
if (empty($ids)) die('IDs de viaje inválidos');

// -------------------------------------------------------------------
// SI VIENE PARÁMETRO 'detalle' (guardar) - solo si quieres conservar esta funcionalidad
// (normalmente el guardado se hace en guardar_detalle.php, pero lo dejamos)
if (isset($_GET['detalle'])) {
    // ... (aquí puedes incluir el código de guardado múltiple si lo deseas, pero no es necesario para la nota)
    // Por simplicidad, no lo reproducimos aquí. Usa guardar_detalle.php para guardar.
}

// -------------------------------------------------------------------
// LEER DATOS DE TODOS LOS VIAJES SELECCIONADOS
// -------------------------------------------------------------------
$viajes_data = [];
$cliente_info = null; // Se tomará del primer viaje, asumiendo que todos son del mismo cliente
$primer_id = null;

foreach ($ids as $id) {
    // Obtener datos del viaje
    $stmt = $pdo->prepare("SELECT v.*, u.name as cliente_nombre, u.telefono 
                           FROM viajes_vip v JOIN users u ON v.cliente_id = u.id WHERE v.id = ?");
    $stmt->execute([$id]);
    $viaje = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$viaje) continue; // Saltar IDs que no existan

    if ($primer_id === null) {
        $primer_id = $id;
        $cliente_info = [
            'nombre' => $viaje['cliente_nombre'],
            'telefono' => $viaje['telefono'] ?? ''
        ];
    }

    // Gastos extra
    $stmt = $pdo->prepare("SELECT concepto, monto FROM gastos_extra WHERE viaje_id = ?");
    $stmt->execute([$id]);
    $gastos_extra = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $total_gastos = array_sum(array_column($gastos_extra, 'monto'));

    // Detalle piñas
    $stmt = $pdo->prepare("SELECT concepto, cantidad, alto, ancho, filas, promedios_array 
                           FROM detalle_pinas_viaje WHERE viaje_id = ?");
    $stmt->execute([$id]);
    $detalle_pinas = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Transporte
    $stmt = $pdo->prepare("SELECT chofer, placa, telefono FROM transporte_viaje WHERE viaje_id = ?");
    $stmt->execute([$id]);
    $transporte = $stmt->fetch(PDO::FETCH_ASSOC);

    $viajes_data[] = [
        'id' => $id,
        'viaje' => $viaje,
        'gastos_extra' => $gastos_extra,
        'total_gastos' => $total_gastos,
        'detalle_pinas' => $detalle_pinas,
        'transporte' => $transporte
    ];
}

if (empty($viajes_data)) die('No se encontraron datos de los viajes seleccionados');

// Tomar datos del cliente (del primer viaje)
$cliente_nombre = htmlspecialchars($cliente_info['nombre']);
$cliente_telefono = htmlspecialchars($cliente_info['telefono']);
$fecha_emision = date('d-m-Y');

// Imágenes
$logo_base64 = imagen_a_base64('logoP.png');
$marca_base64 = imagen_a_base64('marca.png');
$logo_html = $logo_base64 ? '<img src="' . $logo_base64 . '" alt="Logo" style="max-width:260px; border:none;">' : '🍍';
$marca_html = $marca_base64 ? '<img src="' . $marca_base64 . '" alt="Marca de agua">' : '';

// -------------------------------------------------------------------
// CONSTRUIR HTML PARA CADA VIAJE
// -------------------------------------------------------------------
$html_viajes = '';

foreach ($viajes_data as $item) {
    $viaje = $item['viaje'];
    $gastos_extra = $item['gastos_extra'];
    $total_gastos = $item['total_gastos'];
    $detalle_pinas = $item['detalle_pinas'];
    $transporte = $item['transporte'];

    $total_venta = (float)$viaje['total_venta'];
    $saldo_pendiente = (float)$viaje['saldo_pendiente'];
    $total_letras = numero_a_letras_moneda($saldo_pendiente);

    // Tabla de piñas
    $html_detalle = '';
    if (!empty($detalle_pinas)) {
        $filas = '';
        foreach ($detalle_pinas as $p) {
            $dimensiones = ($p['alto'] ? number_format((float)$p['alto'], 2) : '—') . ' × ' . 
                           ($p['ancho'] ? number_format((float)$p['ancho'], 2) : '—') . ' × ' . 
                           ($p['filas'] ? (int)$p['filas'] : '—') . ' filas';
            $promedios = '—';
            if (!empty($p['promedios_array'])) {
                $arr = is_string($p['promedios_array']) ? json_decode($p['promedios_array'], true) : $p['promedios_array'];
                if (is_array($arr)) $promedios = implode(', ', array_map('floatval', $arr));
            }
            $filas .= '<tr>
                <td style="padding:6px;">' . htmlspecialchars($p['concepto'] ?? '') . '</td>
                <td style="padding:6px;">' . $dimensiones . '</td>
                <td style="padding:6px; text-align:center;">' . htmlspecialchars($p['cantidad'] ?? '') . '</td>
                <td style="padding:6px; text-align:center;">' . $promedios . '</td>
            </tr>';
        }
        $html_detalle = '<div class="section-title" style="margin-top:20px;">📦 DESCRIPCIÓN DEL PEDIDO (PIÑAS)</div>
            <table style="width:100%; border-collapse:collapse; font-size:8pt;">
                <thead><tr style="background:#f4f4f4;"><th>CONCEPTO</th><th>DIMENSIONES</th><th>CANTIDAD</th><th>PROMEDIOS (kg/piña)</th></tr></thead>
                <tbody>' . $filas . '</tbody>
            </table>';
    }

    // Gastos
    $html_gastos = '';
    if (!empty($gastos_extra)) {
        $filas_gastos = '';
        foreach ($gastos_extra as $g) {
            $filas_gastos .= '<tr><td colspan="3">' . htmlspecialchars($g['concepto']) . '</td><td class="text-right">$ ' . number_format((float)$g['monto'], 2) . '</td></tr>';
        }
        $html_gastos = '<div class="section-title" style="margin-top:20px;">💰 GASTOS EXTRA</div>
            <table style="width:100%; border-collapse:collapse;">
                <tbody>' . $filas_gastos . '
                <tr style="background:#f9f2f4;"><td colspan="3"><strong>TOTAL GASTOS:</strong></td><td class="text-right"><strong>$ ' . number_format($total_gastos, 2) . '</strong></td></tr>
                </tbody>
            </table>';
    }

    // Transporte
    $html_transporte = '';
    if ($transporte && (array_filter($transporte))) {
        $html_transporte = '<div class="section-title" style="margin-top:20px;">🚛 DATOS DEL TRANSPORTE</div>
            <table style="width:100%;">
                <tr><td style="width:25%;"><strong>CHOFER:</strong></td><td>' . htmlspecialchars($transporte['chofer'] ?? '') . '</td></tr>
                <tr><td><strong>PLACA:</strong></td><td>' . htmlspecialchars($transporte['placa'] ?? '') . '</td></tr>
                <tr><td><strong>TELÉFONO:</strong></td><td>' . htmlspecialchars($transporte['telefono'] ?? '') . '</td></tr>
            </table>';
    }

    // Fila principal del viaje (kilos, fecha, precio, total)
    $fila_principal = '<tr>
        <td>' . number_format($viaje['kilos'], 2) . ' kg</td>
        <td>Viaje #' . $viaje['id'] . ' - ' . date('d/m/Y', strtotime($viaje['fecha_viaje'])) . '</td>
        <td class="text-right">$ ' . number_format($viaje['precio_venta'], 2) . '</td>
        <td class="text-right">$ ' . number_format($total_venta, 2) . '</td>
    </tr>';

    $html_viajes .= '
        <div style="page-break-after: always; margin-bottom: 30px;">
            <div class="section-title" style="margin-top:10px;">VIAJE #' . $viaje['id'] . '</div>
            <table style="width:100%; border-collapse:collapse; margin-top:5px;">
                <thead><tr><th width="15%">CANTIDAD</th><th width="45%">CONCEPTO / FECHA VIAJE</th><th width="20%" class="text-right">PRECIO U.</th><th width="20%" class="text-right">IMPORTE</th></tr></thead>
                <tbody>' . $fila_principal . '</tbody>
                <tfoot><tr><td colspan="3" class="text-right"><strong>SUBTOTAL VENTA:</strong></td><td class="text-right"><strong>$ ' . number_format($total_venta, 2) . '</strong></td></tr></tfoot>
            </table>
            ' . $html_gastos . '
            ' . $html_detalle . '
            ' . $html_transporte . '
            <div style="display:flex; justify-content:space-between; background:#fef7e0; padding:10px; margin-top:20px; border:1px solid #e6c300; border-radius:8px;">
                <div><strong>TOTAL NETO A PAGAR (con letra)</strong><br><span style="font-size:10pt;">' . $total_letras . '</span></div>
                <div class="text-right"><strong>SALDO PENDIENTE</strong><br><span style="font-size:18pt; font-weight:bold;">$ ' . number_format($saldo_pendiente, 2) . '</span></div>
            </div>
        </div>
    ';
}

// -------------------------------------------------------------------
// HTML COMPLETO DEL PDF
// -------------------------------------------------------------------
$html = '<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Nota de Viaje - CRIS</title>
    <style>
        @page { margin: 1.5cm; }
        body { font-family: Helvetica, Arial, sans-serif; font-size: 10pt; background: #fff; color: #333; }
        .watermark { position: fixed; top: 50%; left: 50%; opacity: 0.3; transform: translate(-50%, -50%); z-index: -1; }
        .header-table { width:100%; border-bottom:3px solid #85142b; margin-bottom:20px; }
        .header-table td { vertical-align: middle; }
        .logo-box { width: 220px; }
        .logo-box img { max-width: 200px; }
        .title-box { text-align: center; }
        .title-box h1 { color: #85142b; font-size: 19pt; margin: 0; line-height: 1.1; }
        .folio-box { text-align: right; font-size: 9pt; color: #85142b; }
        .section-title { color: #85142b; font-weight: bold; border-bottom: 1px solid #85142b; margin: 20px 0 10px; text-transform: uppercase; }
        .info-table { width:100%; margin-bottom:10px; }
        .info-table td { padding: 6px 0; }
        .text-right { text-align: right; }
        table { width:100%; border-collapse: collapse; }
        th, td { padding: 8px; border-bottom: 1px solid #95252555; text-align: left; }
        th { background: #f4f4f4; }
        .footer { margin-top: 30px; font-size: 8pt; text-align: center; border-top: 1px solid #ccc; padding-top: 10px; }
        .barcode-simulado { font-family: monospace; background: #f0f0f0; padding: 4px 10px; display: inline-block; }
    </style>
</head>
<body>

<div class="watermark">' . $marca_html . '</div>

<div class="content">
    <table class="header-table">
        <tr>
            <td class="logo-box">' . $logo_html . '</td>
            <td class="title-box">
                <span style="font-size:8pt; color:#85142b; font-weight:bold;">NOTA DE VIAJE / ORDEN DE COBRO</span>
                <h1>COMERCIALIZADORA "CRIS"</h1>
                <p>PIÑAS Y SANDÍAS DE CALIDAD URGEL</p>
                <p>CENTRAL DE ABASTOS PUEBLA | BODEGA C-14</p>
            </td>
            <td class="folio-box">Folio de Control:<br><span style="font-size:14pt; font-weight:bold;">' . implode(',', $ids) . '</span></td>
        </tr>
    </table>

    <div class="section-title">Datos del Emisor</div>
    <table class="info-table"><tr><td style="width:25%;"><strong>Propietario:</strong></td><td>CRISTIAN DANIEL TIZAPANTZI (RESICO)</td></tr>
    <tr><td><strong>RFC:</strong></td><td>TIMC000825UL7</td></tr>
    </table>

    <div class="section-title">Información del Cliente</div>
    <table class="info-table">
        <tr><td style="width:25%;"><strong>Cliente:</strong></td><td><strong>' . $cliente_nombre . '</strong></td></tr>
        <tr><td><strong>Teléfono:</strong></td><td>' . $cliente_telefono . '</td></tr>
        <tr><td><strong>Fecha de Emisión:</strong></td><td>' . $fecha_emision . '</td></tr>
    </table>

    ' . $html_viajes . '

    <div class="footer">
        <div style="float:left; width:70%;">
            <strong>NOTAS Y CONDICIONES:</strong><br>
            • Verificar mercancía al momento de la entrega.<br>
            • Métodos de pago: Efectivo o Transferencia SPEI.<br>
            • Gracias por su preferencia!
        </div>
        <div style="float:right; width:30%; text-align:right;">
            <div class="barcode-simulado">CRIS-' . date('Ymd') . '-' . implode('-', $ids) . '</div><br>
            <span style="font-size:7pt;">ID Autenticidad Digital</span>
        </div>
        <div style="clear:both;"></div>
    </div>
</div>

</body>
</html>';

// 8. GENERACIÓN DEL PDF
if (ob_get_length()) ob_end_clean();
$options = new Options();
$options->set('isRemoteEnabled', false);
$options->set('defaultFont', 'Helvetica');
$options->set('dpi', 120);

$dompdf = new Dompdf($options);
$dompdf->loadHtml($html);
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();

$nombreArchivo = "Nota_viaje_" . implode('-', $ids) . "_" . date('Ymd') . ".pdf";
$dompdf->stream($nombreArchivo, ["Attachment" => true]);
exit;
?>