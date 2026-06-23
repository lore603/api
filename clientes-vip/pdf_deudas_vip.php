<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
header('Access-Control-Allow-Origin: http://localhost:4200');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') exit();

// 1. CARGA DE DEPENDENCIAS Y CONFIGURACIÓN
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../vendor/autoload.php';

use Dompdf\Dompdf;
use Dompdf\Options;

// 2. FUNCIONES AUXILIARES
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

// 3. CAPTURA Y VALIDACIÓN DE ID
$id = $_GET['id'] ?? null;
if (!$id) die('No se seleccionó ningún viaje');
$id = (int)$id;

// 4. PERSISTENCIA DE DATOS (Omitido para brevedad en respuesta, mantener el código anterior aquí)
// ... (Aquí va tu bloque try-catch de persistencia)

// 5. LECTURA DE DATOS PARA EL PDF
if (!isset($pdo)) {
    $viaje = [
        'id' => $id, 'cliente_nombre' => 'Cliente Demo', 'telefono' => '2221234567',
        'fecha_viaje' => '2025-01-15', 'kilos' => 500, 'precio_venta' => 15.50,
        'total_venta' => 7750.00, 'total_costo' => 5000.00, 'saldo_pendiente' => 2000.00,
        'ganancia' => 2750.00, 'estado' => 'parcial'
    ];
} else {
    $stmt = $pdo->prepare("SELECT v.*, u.name as cliente_nombre, u.telefono FROM viajes_vip v JOIN users u ON v.cliente_id = u.id WHERE v.id = ?");
    $stmt->execute([$id]);
    $viaje = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$viaje) die('Viaje no encontrado');
}

// 6. PREPARACIÓN DE COMPONENTES
$cliente_nombre = htmlspecialchars($viaje['cliente_nombre']);
$fecha_emision = date('d-m-Y');
$total_venta = (float)$viaje['total_venta'];
$saldo_pendiente = (float)$viaje['saldo_pendiente'];
$total_letras = numero_a_letras_moneda($saldo_pendiente);

$logo_base64 = imagen_a_base64('logoP.png');
$marca_base64 = imagen_a_base64('marca.png');
$logo_html = $logo_base64 ? '<img src="' . $logo_base64 . '" alt="Logo">' : '<h1>CRIS</h1>';
$marca_html = $marca_base64 ? '<img src="' . $marca_base64 . '" alt="Marca de agua">' : '';

// 7. ESTRUCTURA HTML (IMITACIÓN DE DISEÑO)
$html = '<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <style>
        @page { margin: 30px; }
        body { font-family: "Helvetica", Arial, sans-serif; font-size: 9pt; color: #333; line-height: 1.4; }
        .header-container { width: 100%; margin-bottom: 20px; }
        .logo-section { width: 40%; vertical-align: top; }
        .logo-section img { max-width: 180px; }
        .meta-section { width: 60%; text-align: right; vertical-align: top; }
        .meta-section h2 { color: #666; font-size: 18pt; margin: 0; font-weight: normal; }
        .orange-line { border-top: 2px solid #f39c12; margin: 5px 0; }
        .info-box { width: 100%; border-collapse: collapse; margin-bottom: 15px; }
        .info-box td { padding: 3px 0; }
        .label { color: #888; width: 100px; }
        .total-banner { background: #333; color: #fff; padding: 10px; text-align: right; margin: 15px 0; }
        .total-banner span { font-size: 14pt; font-weight: bold; }
        .data-table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        .data-table th { border-bottom: 1px solid #ccc; padding: 8px; text-align: left; color: #666; font-size: 8pt; text-transform: uppercase; }
        .data-table td { padding: 8px; border-bottom: 1px dotted #eee; }
        .footer { position: fixed; bottom: 0; width: 100%; font-size: 7pt; color: #999; text-align: center; border-top: 1px solid #eee; padding-top: 5px; }
        .section-header { background: #f8f8f8; padding: 5px 8px; font-weight: bold; color: #555; margin-top: 20px; border-left: 3px solid #f39c12; }
    </style>
</head>
<body>
    <div class="watermark" style="position:fixed; top:20%; left:10%; opacity:0.05; z-index:-1;">' . $marca_html . '</div>

    <table class="header-container">
        <tr>
            <td class="logo-section">' . $logo_html . '</td>
            <td class="meta-section">
                <h2>Estado de Cuenta</h2>
                <div class="orange-line"></div>
                <table style="width:100%; text-align:right;">
                    <tr><td class="label">Fecha:</td><td>' . $fecha_emision . '</td></tr>
                    <tr><td class="label">Viaje ID:</td><td>#' . $viaje['id'] . '</td></tr>
                    <tr><td class="label">Elaboró:</td><td>Comercializadora CRIS</td></tr>
                </table>
            </td>
        </tr>
    </table>

    <table class="info-box">
        <tr><td class="label">Cliente:</td><td style="border-bottom: 1px solid #f39c12; font-weight:bold;">' . $cliente_nombre . '</td></tr>
    </table>

    <div class="total-banner">
        Total Viaje: MXN <span>$' . number_format($total_venta, 2) . '</span>
    </div>

    <div class="section-header">DETALLE DE SERVICIO</div>
    <table class="data-table">
        <thead>
            <tr>
                <th>Concepto</th>
                <th>Fecha</th>
                <th>Cantidad / Peso</th>
                <th style="text-align:right;">Precio U.</th>
                <th style="text-align:right;">Subtotal</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>Viaje de Piña #' . $viaje['id'] . '</td>
                <td>' . date('d/m/Y', strtotime($viaje['fecha_viaje'])) . '</td>
                <td>' . number_format($viaje['kilos'], 2) . ' kg</td>
                <td style="text-align:right;">$' . number_format($viaje['precio_venta'], 2) . '</td>
                <td style="text-align:right;">$' . number_format($total_venta, 2) . '</td>
            </tr>
        </tbody>
    </table>

    <table style="width:100%; margin-top:20px;">
        <tr>
            <td style="vertical-align:top; width:60%;">
                <div style="font-size:8pt; color:#888;">IMPUESTO Y LETRA:</div>
                <div style="font-weight:bold;">' . $total_letras . '</div>
            </td>
            <td style="vertical-align:top;">
                <table style="width:100%; background:#f9f9f9; padding:10px;">
                    <tr><td style="color:#888;">Total abonos:</td><td style="text-align:right;">$0.00</td></tr>
                    <tr style="font-size:11pt; font-weight:bold;">
                        <td>Saldo Actual:</td>
                        <td style="text-align:right; color:#d35400;">$' . number_format($saldo_pendiente, 2) . '</td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    <div class="footer">
        Comercializadora CRIS | Central de Abastos Puebla, Bodega C-14 | RFC: TIMC000825UL7<br>
        Este documento es una representación impresa de un estado de cuenta interno.
    </div>
</body>
</html>';

// 8. GENERACIÓN DEL PDF
if (ob_get_length()) ob_end_clean();
$options = new Options();
$options->set('isRemoteEnabled', true);
$options->set('defaultFont', 'Helvetica');

$dompdf = new Dompdf($options);
$dompdf->loadHtml($html);
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();

$dompdf->stream("Estado_Cuenta_" . $viaje['id'] . ".pdf", ["Attachment" => true]);
exit;