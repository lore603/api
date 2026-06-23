<?php
require_once '../config.php';
require_once '../vendor/autoload.php';

use Dompdf\Dompdf;
use Dompdf\Options;

$clienteId = intval($_GET['cliente_id'] ?? 0);
if (!$clienteId) {
    die('ID de cliente no especificado');
}

// Datos del cliente
$stmt = $pdo->prepare("SELECT id, name, email, telefono, total_pagar, created_at FROM users WHERE id = ? AND role = 5");
$stmt->execute([$clienteId]);
$cliente = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$cliente) {
    die('Cliente no encontrado');
}

// Obtener movimientos en orden ASC (para calcular saldos cronológicamente)
$stmtAsc = $pdo->prepare("SELECT id, fecha, concepto, kilos, costo_por_kilo, costo_total, comprobante 
                          FROM historial_clientesn 
                          WHERE cliente_id = ? 
                          ORDER BY fecha ASC, id ASC");
$stmtAsc->execute([$clienteId]);
$movAsc = $stmtAsc->fetchAll(PDO::FETCH_ASSOC);

if (empty($movAsc)) {
    die('No hay movimientos registrados para este cliente');
}

// Calcular totales de cargos y abonos (basado en concepto)
$totalCargos = 0;
$totalAbonos = 0;
foreach ($movAsc as $mov) {
    $monto = floatval($mov['costo_total']);
    $esAbono = (stripos(trim($mov['concepto']), 'abono') !== false);
    if ($esAbono) {
        $totalAbonos += abs($monto);
    } else {
        $totalCargos += $monto;
    }
}

$saldoFinal = floatval($cliente['total_pagar']);
$saldoAnterior = $saldoFinal + $totalAbonos - $totalCargos;

// Calcular saldo después de cada movimiento en orden ASC
$balance = $saldoAnterior;
for ($i = 0; $i < count($movAsc); $i++) {
    $monto = floatval($movAsc[$i]['costo_total']);
    $esAbono = (stripos(trim($movAsc[$i]['concepto']), 'abono') !== false);
    if ($esAbono) {
        $balance -= abs($monto);
    } else {
        $balance += $monto;
    }
    $movAsc[$i]['saldo_despues'] = $balance;
}

// Invertir para mostrar del más reciente al más antiguo
$movDesc = array_reverse($movAsc);

// Fechas del periodo
$fechaInicio = $movAsc[0]['fecha'];
$fechaFin = $movAsc[count($movAsc)-1]['fecha'];
$periodoStr = date('d/m/Y', strtotime($fechaInicio)) . ' al ' . date('d/m/Y', strtotime($fechaFin));
$diasPeriodo = (strtotime($fechaFin) - strtotime($fechaInicio)) / 86400 + 1;
$fechaEmision = date('d/m/Y');

// ================== HTML con diseño mejorado ==================
$html = '<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Estado de Cuenta - ' . htmlspecialchars($cliente['name']) . '</title>
    <style>
       body {
    font-family: "Courier New", Courier, monospace;
    line-height: 1.4;
    color: #1e2a3e;
    max-width: 900px;
    margin: 20px auto;
    border: 1px solid #d1d5db;
    border-radius: 16px;
    padding: 24px;
    font-size: 12px;
    background: #ffffff;
    box-shadow: 0 8px 20px rgba(0,0,0,0.05);
}

/* Encabezado con verde y rojo */
.header {
    display: flex;
    justify-content: space-between;
    align-items: flex-end;
    margin-bottom: 20px;
    border-bottom: 3px solid #2e7d32;
    padding-bottom: 12px;
}
.bank-name {
    font-size: 28px;
    font-weight: 800;
    font-family: "Courier New", Courier, monospace;
    background: linear-gradient(135deg, #2e7d32, #f9a825);
    -webkit-background-clip: text;
    background-clip: text;
    color: transparent;
    letter-spacing: -0.5px;
}
.header-right {
    text-align: right;
    font-weight: bold;
}
.header-right .title {
    font-size: 18px;
    letter-spacing: 2px;
    color: #c62828;
    border-bottom: 2px solid #c62828;
    display: inline-block;
    padding-bottom: 2px;
}

/* Info box con amarillo cálido */
.info-box {
    background: #fff8e7;
    margin-top: 12px;
    padding: 10px 16px;
    display: flex;
    justify-content: space-between;
    font-weight: bold;
    border-left: 5px solid #f9a825;
    border-radius: 0 12px 12px 0;
    font-size: 11px;
    color: #5d4037;
    box-shadow: 0 1px 2px rgba(0,0,0,0.05);
}

/* Títulos de sección con acento verde */
.section-title {
    background: linear-gradient(90deg, #e8f5e9, #ffffff);
    font-weight: bold;
    padding: 8px 16px;
    margin-top: 28px;
    margin-bottom: 12px;
    border-left: 6px solid #2e7d32;
    border-radius: 0 12px 12px 0;
    text-transform: uppercase;
    font-size: 13px;
    color: #1b5e20;
    letter-spacing: 1px;
}

/* Tablas con cabecera verde */
table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 5px;
    border-radius: 10px;
    overflow: hidden;
    box-shadow: 0 1px 3px rgba(0,0,0,0.05);
}
th {
    text-align: left;
    background-color: #2e7d32;
    color: white;
    padding: 8px 6px;
    font-size: 11px;
    font-weight: 600;
    border: none;
}
td {
    padding: 6px 4px;
    vertical-align: top;
    border-bottom: 1px solid #e9ecef;
    background-color: #fff;
}
tr:hover td {
    background-color: #fef9e7;
}
.text-right {
    text-align: right;
}

/* Tarjetas de resumen (dos columnas) con colores diferenciados */
.two-columns {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 16px;
    margin-top: 12px;
    margin-bottom: 8px;
}
.two-columns div {
    background: #ffffff;
    padding: 12px 16px;
    border-radius: 14px;
    border: 1px solid #edf2f7;
    box-shadow: 0 2px 6px rgba(0,0,0,0.05);
    transition: all 0.2s ease;
}
.two-columns div strong {
    display: block;
    font-size: 11px;
    text-transform: uppercase;
    letter-spacing: 1px;
    color: #6c757d;
    margin-bottom: 6px;
}
/* Verde para abonos, rojo para cargos, amarillo/dorado para saldo final */
.two-columns div:nth-child(1) strong { color: #2e7d32; }
.two-columns div:nth-child(2) strong { color: #c62828; }
.two-columns div:nth-child(3) strong { color: #f9a825; }

/* Tabla de datos del cliente sin bordes */
.cliente-table td {
    border: none;
    padding: 6px 8px;
    background: transparent;
}
.cliente-table tr td:first-child {
    font-weight: 600;
    color: #2e7d32;
}

/* Enlaces y texto auxiliar */
.small-text {
    font-size: 9px;
    color: #5d6d7e;
}
a {
    color: #c62828;
    text-decoration: none;
    font-weight: 500;
}
a:hover {
    text-decoration: underline;
    color: #2e7d32;
}
footer {
    margin-top: 28px;
    text-align: center;
    font-size: 9px;
    color: #95a5a6;
    border-top: 1px solid #e2e8f0;
    padding-top: 12px;
    font-style: italic;
}
    </style>
</head>
<body>

<!-- Encabezado principal -->
<div class="header">
    <div class="bank-name">Cistian Tizapanzit</div>
    <div class="header-right">
        <div class="title">ESTADO DE CUENTA</div>
        <div>PERIODO ' . $periodoStr . '</div>
    </div>
</div>

<!-- Datos del cliente en tabla de dos columnas (sin bordes) -->
<table class="cliente-table" style="width:100%; margin-bottom: 15px;">
    <tr>
        <td style="width:50%; vertical-align: top;">
            <strong>Nombre:</strong> ' . htmlspecialchars($cliente['name']) . '<br>
            <strong>Correo:</strong> ' . htmlspecialchars($cliente['email']) . '<br>
            <strong>Teléfono:</strong> ' . htmlspecialchars($cliente['telefono'] ?: 'No registrado') . '
        </td>
        <td style="width:50%; vertical-align: top; text-align: right;">
            <strong>No. Cuenta:</strong> ' . str_pad($cliente['id'], 10, '0', STR_PAD_LEFT) . '<br>
            <strong>No. Cliente:</strong> ' . $cliente['id'] . '<br>
            <strong>RFC:</strong> ----<br>
            <strong>Sucursal:</strong> Principal C-14 <br>
            <strong>Dirección:</strong> CENTRAL DE ABASTOS<br>
            <strong>Teléfono:</strong> 
        </td>
    </tr>
</table>
<div class="section-title">RESUMEN DE MOVIMIENTOS</div>
<div class="two-columns">
    <div><strong>DEPÓSITOS / ABONOS (+)</strong> $ ' . number_format($totalAbonos, 2) . '</div>
    <div><strong>PEDIDOS / VIAJES (-)</strong> $ ' . number_format($totalCargos, 2) . '</div>
    <div><strong>SALDO FINAL</strong> $ ' . number_format($saldoFinal, 2) . '</div>
</div>

<!-- Detalle de movimientos -->
<div class="section-title"> DETALLE DE MOVIMIENTOS</div>
<table>
    <thead>
        <tr>
            <th>FECHA</th>
            <th>CONCEPTO</th>
            <th class="text-right">KILOS</th>
            <th class="text-right">COSTO/KG</th>
            <th class="text-right">CARGOS</th>
            <th class="text-right">ABONOS</th>
            <th class="text-right">SALDO</th>
        </tr>
    </thead>
    <tbody>';

foreach ($movDesc as $mov) {
    $fecha = date('d/m/y', strtotime($mov['fecha']));
    $esAbono = (stripos(trim($mov['concepto']), 'abono') !== false);
    $monto = floatval($mov['costo_total']);
    $cargos = '';
    $abonos = '';
    $concepto = htmlspecialchars($mov['concepto']);
    
    $kilos = isset($mov['kilos']) ? floatval($mov['kilos']) : 0;
    $costoPorKilo = isset($mov['costo_por_kilo']) ? floatval($mov['costo_por_kilo']) : 0;
    
    if ($esAbono) {
        $abonos = '$ ' . number_format(abs($monto), 2);
        $kilosMostrar = '—';
        $costoKiloMostrar = '—';
    } else {
        $cargos = '$ ' . number_format($monto, 2);
        $kilosMostrar = number_format($kilos, 2);
        $costoKiloMostrar = '$ ' . number_format($costoPorKilo, 2);
    }

    if (!empty($mov['comprobante'])) {
        $concepto .= '<br><span class="small-text"><a href="' . htmlspecialchars($mov['comprobante']) . '">📎 Ver comprobante</a></span>';
    }

    $saldoMostrar = '$ ' . number_format($mov['saldo_despues'], 2);

    $html .= '<tr>
        <td>' . $fecha . '</td>
        <td>' . $concepto . '</td>
        <td class="text-right">' . $kilosMostrar . '</td>
        <td class="text-right">' . $costoKiloMostrar . '</td>
        <td class="text-right">' . $cargos . '</td>
        <td class="text-right">' . $abonos . '</td>
        <td class="text-right">' . $saldoMostrar . '</td>
    </tr>';
}

$html .= '</tbody>
</table>

<footer>
    Documento generado automáticamente · Este reporte refleja todos los movimientos registrados hasta la fecha.
    Desarrollador Web: Lorena Molina
<div class="info-box">
    <span>📅 FECHA DE EMISIÓN: ' . $fechaEmision . '</span>
</div>
</footer>

</body>
</html>';

// Generar PDF
$options = new Options();
$options->set('isRemoteEnabled', false);
$options->set('defaultFont', 'Courier');
$options->set('isHtml5ParserEnabled', true);
$dompdf = new Dompdf($options);
$dompdf->loadHtml($html);
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();

$filename = "estado_cuenta_" . $cliente['id'] . "_" . preg_replace('/[^a-zA-Z0-9]/', '_', $cliente['name']) . ".pdf";
$dompdf->stream($filename, array("Attachment" => true));
exit;
?>