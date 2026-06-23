<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
header('Access-Control-Allow-Origin: http://localhost:4200');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') exit();

// Nota: Asegúrate de que las rutas a config.php y autoload.php sean correctas
// según la estructura de tu proyecto. He mantenido las originales.
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../vendor/autoload.php';

use Dompdf\Dompdf;
use Dompdf\Options;

// -------------------------------------------------------------------
// FUNCIONES AUXILIARES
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
// DATOS DE LA BD (Simulados para que el script no falle si falta PDO)
// -------------------------------------------------------------------
// En producción, asegúrate de que $pdo esté definido en config.php
if (!isset($pdo)) {
    // Esto es solo para pruebas locales si no tienes la BD configurada
    // die('Error: Conexión a base de datos no definida.');
    
    // DEMO MODE: Comenta esto en producción
    $pedidos = [
        ['id' => 123, 'kilos' => 500, 'fecha_viaje' => '2023-10-27', 'precio_venta' => 15.50, 'total_venta' => 7750.00, 'cliente_nombre' => 'Cliente Demo', 'telefono' => '2221234567'],
        ['id' => 124, 'kilos' => 300, 'fecha_viaje' => '2023-10-28', 'precio_venta' => 16.00, 'total_venta' => 4800.00, 'cliente_nombre' => 'Cliente Demo', 'telefono' => '2221234567']
    ];
    $ids_array = [123, 124];
} else {
    $ids = $_GET['ids'] ?? '';
    if (empty($ids)) die('No se seleccionaron pedidos');
    $ids_array = array_map('intval', explode(',', $ids));

    $placeholders = implode(',', array_fill(0, count($ids_array), '?'));
    $stmt = $pdo->prepare("SELECT v.*, u.name as cliente_nombre, u.telefono 
                           FROM viajes_vip v
                           JOIN users u ON v.cliente_id = u.id
                           WHERE v.id IN ($placeholders) AND v.tipo = 2");
    $stmt->execute($ids_array);
    $pedidos = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (empty($pedidos)) die('Pedidos no encontrados');
}

$cliente_nombre = htmlspecialchars($pedidos[0]['cliente_nombre']);
$cliente_telefono = htmlspecialchars($pedidos[0]['telefono'] ?? '');
$fecha_emision = date('d-m-Y');
$total = array_sum(array_column($pedidos, 'total_venta'));
$total_letras = numero_a_letras_moneda($total);

$filas = '';
foreach ($pedidos as $ped) {
    $kilos = number_format($ped['kilos'], 2);
    $concepto = 'Pedido #' . $ped['id'] . ' - ' . date('d/m/Y', strtotime($ped['fecha_viaje']));
    $precio = number_format($ped['precio_venta'], 2);
    $importe = number_format($ped['total_venta'], 2);
    $filas .= '<tr>
        <td>' . $kilos . ' kg</td>
        <td>' . $concepto . '</td>
        <td class="text-right">$ ' . $precio . '</td>
        <td class="text-right">$ ' . $importe . '</td>
    </tr>';
}

// -------------------------------------------------------------------
// CARGAR IMÁGENES
// -------------------------------------------------------------------
$logo_base64 = imagen_a_base64('logoP.png');
$marca_base64 = imagen_a_base64('marca.png');

// SOLUCIÓN 3: Logo más grande (max-width aumentado de 100px a 150px)
$logo_html = $logo_base64 ? '<img src="' . $logo_base64 . '" alt="Logo" style="max-width:300px; border:none;">' : '🍍';
$marca_html = $marca_base64 ? '<img src="' . $marca_base64 . '" alt="Marca de agua">' : '';

// -------------------------------------------------------------------
// HTML CORREGIDO Y MEJORADO CON MARCA DE AGUA OVALADA Y CENTRADA
// -------------------------------------------------------------------
$html = '<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Nota de Venta - CRIS</title>
    <style>
       
@page { margin: 0; }
        * { margin: 0; padding: 0; box-sizing: border-box; }       
 body {
            font-family: Helvetica, Arial, sans-serif;
            font-size: 10pt;
            background: #ffffff;
            color: #333;
        }
       .container { 
            position: relative; 
            width: 100%; 
            /* Quitamos overflow: hidden para que no corte la marca de agua */
            overflow: visible; 
        }

        /* 2. MARCA DE AGUA: GIGANTE Y CENTRADA */
        .watermark {
            position: fixed;
            top: 50%;
            left: 50%;
            /* Tamaño masivo */
            width: 1000px; 
            height: 1000px;
            margin-top: -500px;
            margin-left: -500px;
            
            z-index: -1; 
            opacity: 0.30; /* Opacidad muy baja para no estorbar */
            
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: visible; 
        }
        
        .watermark img {
            width: 100%;
            height: 100%;
            object-fit: contain;
            /* Eliminamos cualquier borde o sombra que pueda venir del renderizado */
            border: none;
            outline: none;
        }

        .content { 
            position: relative; 
            z-index: 1; 
            padding: 40px; 
            /* Si la tabla es muy larga, esto permite que fluya */
            overflow: visible;
        }


        
        /* Estilos de tablas */
      .header-table {
            width: 100%;
            margin-bottom: 20px;
            background: rgba(133, 20, 43, 0.03);
            border-bottom: 3px solid #85142b;
            border-collapse: collapse;
        }
       .header-table td {
            padding: 5px 0; /* Reducimos padding vertical al mínimo */
            vertical-align: middle;
        }
.logo-box { 
            width: 220px; /* Reducimos el ancho de la celda */
            text-align: left;
            overflow: hidden; /* Corta cualquier excedente invisible */
        }        title-box { 
            text-align: center;
            padding-left: 0; /* Eliminamos padding para que se acerque más al logo */
        }

        .title-box h1 {
            color: #85142b;
            font-size: 19pt;
            margin: 0;
            line-height: 1.1; /* Estrecha las líneas del título */
        }
            .logo-box img {
            max-width: 260px; /* El logo es grande */
            height: auto;
            display: block;
            /* MARGENES NEGATIVOS: Esto elimina el espacio vacío de la imagen */
            margin-left: -20px;  /* Mueve el logo a la izquierda para pegar al borde */
            margin-right: -40px; /* "Corta" el espacio derecho para acercar el texto */
            margin-top: -15px;   /* Reduce espacio superior */
            margin-bottom: -15px;/* Reduce espacio inferior */
        }
        .title-box p { font-size: 9pt; margin: 2px 0; color: #555; }
        .folio-box {
            width: 130px;
            text-align: right;
            font-size: 9pt;
            color: #85142b;
        }

        .section-title {
            color: #85142b;
            font-weight: bold;
            padding: 10px 0 5px 0;
            margin-top: 20px;
            font-size: 10pt;
            border-bottom: 1px solid #85142b;
            text-transform: uppercase;
        }
        .info-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 5px;
            background: transparent;
        }
        .info-table td {
            padding: 8px 0;
        }
        .info-table td:first-child {
            font-weight: bold;
            width: 25%;
            color: #555;
        }

        .payment-banner {
            width: 100%;
            margin: 30px 0;
            border-top: 2px solid #85142b;
            border-bottom: 2px solid #85142b;
            background: rgba(255, 255, 255, 0.6); /* Fondo sutil para legibilidad */
            border-collapse: collapse;
        }
        .payment-banner td { padding: 15px; }
        .total-amount {
            font-size: 26pt;
            font-weight: bold;
            color: #85142b;
        }

        .items-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
        }
        .items-table th {
            background: #85142b;
            color: white;
            padding: 12px 8px;
            text-align: left;
            font-size: 9pt;
        }
        .items-table td {
            padding: 8px 8px;
            border-bottom: 1px solid #eee;
        }
        .text-right { text-align: right; }
        
        .footer {
            position: absolute;
            bottom: 40px;
            left: 40px;
            right: 40px;
            font-size: 8pt;
            color: #666;
            border-top: 1px solid #ccc;
            padding-top: 10px;
            background: rgba(255, 255, 255, 0.6); /* Fondo sutil */
        }
        .barcode-simulado {
            font-family: monospace;
            background: #f0f0f0;
            padding: 4px 10px;
            display: inline-block;
            color: #000;
            border: 1px solid #ccc;
        }
    </style>
</head>
<body>
<div class="container">
    <div class="watermark">' . $marca_html . '</div>
    <div class="content">
        <table class="header-table">
            <tr>
                <td class="logo-box">' . $logo_html . '</td>
                <td class="title-box">
                    <span style="font-size:8pt; color:#85142b; font-weight:bold;">NOTA DE VENTA / ORDEN DE COBRO</span>
                    <h1>COMERCIALIZADORA "CRIS"</h1>
                    <p>PIÑAS Y SANDÍAS DE CALIDAD URGEL</p>
                    <p>CENTRAL DE ABASTOS PUEBLA | BODEGA C-14</p>
                </td>
                <td class="folio-box">
                    Folio de Control:<br><span style="font-size:14pt; font-weight:bold;">' . implode('', $ids_array) . '</span>
                </td>
            </tr>
        </table>

        <div class="section-title">Datos del Emisor</div>
        <table class="info-table">
            <tr><td>Propietario:</td><td>CRISTIAN DANIEL TIZAPANTZI (RESICO)</td></tr>
            <tr><td>RFC:</td><td>TIMC000825UL7</td></tr>
        </table>

        <div class="section-title">Información del Cliente</div>
        <table class="info-table">
            <tr><td>Cliente:</td><td><strong>' . $cliente_nombre . '</strong></td></tr>
            <tr><td>Teléfono:</td><td>' . $cliente_telefono . '</td></tr>
            <tr><td>Fecha de Emisión:</td><td>' . $fecha_emision . '</td></tr>
        </table>

        <table class="payment-banner">
            <tr>
                <td width="60%">
                    <strong style="color:#85142b; font-size:8pt;">IMPORTE TOTAL CON LETRA</strong><br>
                    <span style="font-size:10pt; font-weight:bold;">' . $total_letras . '</span>
                </td>
                <td class="text-right">
                    <strong style="color:#85142b; font-size:8pt;">TOTAL NETO A PAGAR</strong><br>
                    <span class="total-amount">$ ' . number_format($total, 2) . '</span>
                </td>
            </tr>
        </table>

        <table class="items-table">
            <thead>
                <tr>
                    <th width="15%">CANTIDAD</th>
                    <th width="45%">CONCEPTO / FECHA VIAJE</th>
                    <th width="20%" class="text-right">PRECIO U.</th>
                    <th width="20%" class="text-right">IMPORTE</th>
                </tr>
            </thead>
            <tbody>
                ' . $filas . '
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="3" class="text-right" style="padding-top:20px; border:none;"><strong>TOTAL RESUMEN:</strong></td>
                    <td class="text-right" style="padding-top:20px; font-size:13pt; color:#85142b; border:none;"><strong>$ ' . number_format($total, 2) . '</strong></td>
                </tr>
            </tfoot>
        </table>

        <div class="footer">
            <table style="width:100%; border-collapse:collapse; background:transparent;">
                <tr>
                    <td width="70%" style="border:none;">
                        <strong>NOTAS Y CONDICIONES:</strong><br>
                        • Favor de verificar su mercancía al momento de la entrega. No se aceptan reclamaciones posteriores.<br>
                        • Métodos de pago: Efectivo o Transferencia Electrónica SPEI.<br>
                        • Esta nota no es un comprobante fiscal simplificado.<br>
                        • ¡Gracias por su preferencia!
                    </td>
                    <td class="text-right" style="border:none; vertical-align:middle;">
                        <div class="barcode-simulado">CRIS-' . date('Ymd') . '-' . implode('', $ids_array) . '</div><br>
                        <span style="font-size:7pt;">ID Autenticidad Digital</span>
                    </td>
                </tr>
            </table>
        </div>
    </div>
</div>
</body>
</html>';

// -------------------------------------------------------------------
// GENERAR PDF
// -------------------------------------------------------------------
// Limpiar cualquier salida previa para evitar PDFs corruptos
if (ob_get_length()) ob_end_clean();

$options = new Options();
// Importante: 'isRemoteEnabled' debe ser true si cargas imágenes por URL, 
// pero como usamos Base64, false es más seguro y rápido.
$options->set('isRemoteEnabled', false); 
$options->set('defaultFont', 'Helvetica');
// Aumentar DPI puede mejorar la calidad de impresión de textos y bordes sutiles
$options->set('dpi', 120); 

$dompdf = new Dompdf($options);
$dompdf->loadHtml($html);
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();

// Nombre del archivo con fecha y folio
$nombreArchivo = "Nota venta" . date('dmY') . "_" . implode('', $ids_array) . ".pdf";

// Visualizar en el navegador (Attachment => false)
$dompdf->stream($nombreArchivo, ["Attachment" => true]);
exit;