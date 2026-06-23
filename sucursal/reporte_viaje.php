<?php
// ==================== CABECERAS (EXACTAMENTE IGUAL) ====================
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/pdf");

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../vendor/autoload.php';

use Dompdf\Dompdf;
use Dompdf\Options;

// ==================== FUNCIÓN PARA IMAGEN A BASE64 ====================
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

// ==================== OBTENER DATOS (EXACTAMENTE IGUAL) ====================
$viajeId = isset($_GET['id']) ? intval($_GET['id']) : 0;
if (!$viajeId) die('ID no válido');

try {
    $stmt = $pdo->prepare("SELECT * FROM viajes WHERE id = ?");
    $stmt->execute([$viajeId]);
    $viaje = $stmt->fetch(PDO::FETCH_ASSOC);
    
    $stmtMov = $pdo->prepare("
        SELECT DATE(fecha) as dia,
        CASE 
            WHEN concepto LIKE 'VENTA%' THEN 'VENTA'
            WHEN concepto LIKE 'FIADO%' THEN 'FIADO'
            WHEN concepto LIKE 'PIÑAS%' OR concepto LIKE 'CRIS%' THEN 'PIÑAS_CRIS'
            WHEN concepto LIKE 'SOBRANTE%' THEN 'SOBRANTE'
            ELSE 'OTROS'
        END as tipo_concepto,
        SUM(monto) as total
        FROM movimientos WHERE viaje_id = ?
        GROUP BY dia, tipo_concepto ORDER BY dia ASC
    ");
    $stmtMov->execute([$viajeId]);
    $rows = $stmtMov->fetchAll(PDO::FETCH_ASSOC);

    $dias = [];
    $categorias = ['VENTA', 'FIADO', 'PIÑAS_CRIS', 'SOBRANTE'];
    $totalesConceptos = array_fill_keys($categorias, 0);
    $maxTotalDia = 0;
    
    foreach ($rows as $row) {
        $dia = $row['dia'];
        $tipo = $row['tipo_concepto'];
        $monto = floatval($row['total']);
        if (!isset($dias[$dia])) {
            $dias[$dia] = array_fill_keys($categorias, 0);
        }
        if (in_array($tipo, $categorias)) {
            $dias[$dia][$tipo] = $monto;
            $totalesConceptos[$tipo] += $monto;
        }
        $totalDia = array_sum($dias[$dia]);
        if ($totalDia > $maxTotalDia) $maxTotalDia = $totalDia;
    }

    $inversion = $viaje['inversion_total'] ?? 0;
    $ventas = $viaje['ventas_total'] ?? 0;
    $ganancia = $viaje['ganancia'] ?? 0;
    $porcentajeFiado = ($ventas > 0) ? ($totalesConceptos['FIADO'] / $ventas) * 100 : 0;

    $logoBase64 = imagen_a_base64('logoP.png');
    $marcaBase64 = imagen_a_base64('marca.png');

} catch (Exception $e) { die($e->getMessage()); }

// Altura máxima de las barras (la misma que tenías)
$maxBarHeight = 85;
function barHeight($value, $maxValue) {
    global $maxBarHeight;
    if ($maxValue <= 0) return 5;
    return max(5, ($value / $maxValue) * $maxBarHeight);
}

function formatBarValue($value) {
    if ($value >= 1000) {
        return '$' . number_format($value/1000, 1) . 'k';
    }
    return '$' . number_format($value, 0);
}

// ==================== HTML (IDÉNTICO EXCEPTO LA SECCIÓN DE EVOLUCIÓN DIARIA) ====================
$html = '
<!DOCTYPE html>
<html>
<head>
    <style>
        @page { size: A4; margin: 0.6cm; }
        body { font-family: "Helvetica", sans-serif; color: #333; background: #fff; margin: 0; position: relative; }
        .watermark { position: fixed; top: 50%; left: 50%; transform: translate(-50%, -50%); opacity: 0.12; z-index: -1; width: 450px; text-align: center; }
        .watermark img { width: 100%; }
        
        /* Encabezado (igual) */
        .header-table { width: 100%; border-bottom: 2px solid #2c3e50; margin-bottom: 15px; }
        .logo-cell { width: 120px; vertical-align: middle; }
        .logo-cell img { max-height: 50px; }
        .title-cell { text-align: center; }
        .title { font-size: 20pt; font-weight: bold; color: #2c3e50; margin: 0; }
        .info-viaje { font-size: 8pt; color: #555; margin-top: 4px; }
        .status { text-align: right; font-weight: bold; color: #27ae60; text-transform: uppercase; font-size: 9pt; }

        /* KPIs (igual) */
        .kpi-table { width: 100%; margin-bottom: 18px; }
        .kpi-box { border: 1px solid #ddd; padding: 10px; text-align: center; background: transparent; border-radius: 6px; }
        .kpi-label { font-size: 8pt; color: #7f8c8d; text-transform: uppercase; }
        .kpi-price { font-size: 16pt; font-weight: bold; color: #2c3e50; margin-top: 4px; }

        /* Gráficos de resumen (igual) */
        .chart-table { width: 100%; margin-bottom: 18px; }
        .chart-container { border: 1px solid #eee; padding: 8px; border-radius: 8px; background: transparent; }
        .chart-title { font-size: 10pt; font-weight: bold; color: #2c3e50; margin-bottom: 8px; border-bottom: 1px solid #eee; padding-bottom: 3px; }
        .bar-area { height: 110px; text-align: center; vertical-align: bottom; padding-bottom: 5px; }
        .bar-item { display: inline-block; width: 45px; margin: 0 8px; vertical-align: bottom; position: relative; }
        .bar-fill { width: 100%; border-radius: 3px 3px 0 0; }
        .bar-tag { position: absolute; top: -16px; width: 100%; font-size: 7pt; font-weight: bold; }
        .bar-label { font-size: 8pt; margin-top: 4px; }

        /* === SECCIÓN EVOLUCIÓN DIARIA (NUEVO DISEÑO - SOLO ESTO CAMBIA) === */
        .evolution-container {
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 12px 8px;
            background: transparent;
            margin-bottom: 18px;
        }
        .evolution-title {
            font-size: 11pt;
            font-weight: bold;
            color: #1e4668;
            margin-bottom: 18px;
            border-left: 4px solid #e67e22;
            padding-left: 10px;
        }
        .scroll-wrapper {
            overflow-x: auto;
            margin-bottom: 10px;
        }
        .days-container {
            display: flex;
            gap: 20px;
            min-width: max-content;
            padding: 4px 0 8px 0;
        }
        .day-card {
            flex: 0 0 auto;
            width: 150px;
            text-align: center;
            background: #fdfdfd;
            border-radius: 8px;
            padding: 10px 6px;
            border: 1px solid #f0f2f5;
        }
        .day-label {
            font-size: 9pt;
            font-weight: bold;
            background: #eef2f7;
            display: inline-block;
            padding: 4px 10px;
            border-radius: 30px;
            margin-bottom: 12px;
        }
        .bars-group {
            display: flex;
            justify-content: center;
            gap: 8px;
            align-items: flex-end;
            height: 95px;
            margin-bottom: 8px;
        }
        .daily-bar {
            width: 26px;
            border-radius: 4px 4px 0 0;
            position: relative;
        }
        .daily-bar .bar-value {
            position: absolute;
            top: -20px;
            left: 50%;
            transform: translateX(-50%);
            font-size: 7pt;
            font-weight: bold;
            white-space: nowrap;
            background: rgba(255,255,255,0.8);
            padding: 1px 3px;
            border-radius: 4px;
        }
        .day-total {
            font-size: 8pt;
            font-weight: bold;
            margin-top: 8px;
            color: #1e4668;
            border-top: 1px dashed #dee2e6;
            padding-top: 5px;
        }
        .bg-venta { background-color: #27ae60; }
        .bg-fiado { background-color: #e67e22; }
        .bg-pinas { background-color: #3498db; }
        .bg-sobrante { background-color: #9b59b6; }
        
        .legend {
            margin-top: 12px;
            text-align: center;
            font-size: 8pt;
        }
        .legend-item { display: inline-block; margin: 0 8px; }
        .dot { height: 8px; width: 8px; display: inline-block; border-radius: 50%; margin-right: 4px; }

        /* Tabla de desglose (igual) */
        .data-table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        .data-table th { background: #f8f9fa; color: #2c3e50; padding: 6px 4px; text-align: left; border-bottom: 1px solid #dee2e6; font-size: 8pt; }
        .data-table td { padding: 5px 4px; border-bottom: 1px solid #eee; font-size: 8pt; }
        .total-row { background: #f8f9fa; font-weight: bold; }

        .bg-inv { background-color: #e67e22; }
        .bg-vta { background-color: #27ae60; }
        .bg-gan { background-color: #2980b9; }

        .footer {
            text-align: center;
            font-size: 7pt;
            color: #95a5a6;
            margin-top: 15px;
            border-top: 1px solid #eee;
            padding-top: 5px;
        }
    </style>
</head>
<body>

<div class="watermark"><img src="' . $marcaBase64 . '"></div>

<!-- Encabezado (igual) -->
<table class="header-table" cellpadding="4">
    <tr>
        <td class="logo-cell"><img src="' . $logoBase64 . '"></td>
        <td class="title-cell">
            <div class="title">REPORTE FINANCIERO DE VIAJE</div>
            <div class="info-viaje">
                ID: ' . $viajeId . ' | Inicio: ' . date('d/m/Y', strtotime($viaje['fecha_inicio'])) . ' |
                ' . ($viaje['fecha_cierre'] ? 'Cierre: ' . date('d/m/Y', strtotime($viaje['fecha_cierre'])) : 'Viaje activo') . ' |
                Estado: ' . ucfirst($viaje['estado']) . '
            </div>
        </td>
        <td class="status">' . strtoupper($viaje['estado']) . '</td>
    </tr>
</table>

<!-- KPIs (igual) -->
<table class="kpi-table" cellspacing="6">
    <tr>
        <td class="kpi-box" style="border-left: 3px solid #e67e22;"><div class="kpi-label">Inversión</div><div class="kpi-price">$' . number_format($inversion, 2) . '</div></td>
        <td class="kpi-box" style="border-left: 3px solid #27ae60;"><div class="kpi-label">Ventas</div><div class="kpi-price">$' . number_format($ventas, 2) . '</div></td>
        <td class="kpi-box" style="border-left: 3px solid #2980b9;"><div class="kpi-label">Ganancia</div><div class="kpi-price">$' . number_format($ganancia, 2) . '</div></td>
    </tr>
</table>

<!-- Gráficos resumen (igual) -->
<table class="chart-table" cellspacing="6">
    <tr>
        <td class="chart-container" width="50%">
            <div class="chart-title">Balance de Capital</div>
            <div class="bar-area">
                <div class="bar-item"><div class="bar-tag">$' . number_format($inversion/1000,1) . 'k</div><div class="bar-fill bg-inv" style="height:' . max(12, min(80, ($inversion/$ventas)*80)) . 'px;"></div><div class="bar-label">Inversión</div></div>
                <div class="bar-item"><div class="bar-tag">$' . number_format($ventas/1000,1) . 'k</div><div class="bar-fill bg-vta" style="height:80px;"></div><div class="bar-label">Ventas</div></div>
                <div class="bar-item"><div class="bar-tag">$' . number_format($ganancia/1000,1) . 'k</div><div class="bar-fill bg-gan" style="height:' . max(12, min(80, ($ganancia/$ventas)*80)) . 'px;"></div><div class="bar-label">Ganancia</div></div>
            </div>
        </td>
        <td class="chart-container">
            <div class="chart-title">Análisis de Cobranza</div>
            <div style="padding-top:8px;">
                <div style="margin-bottom:8px;"><span style="font-size:8pt;">Efectivo (Directo): <strong>$' . number_format($ventas - $totalesConceptos['FIADO'], 2) . '</strong></span>
                    <div style="width:100%; background:#eee; height:8px; border-radius:6px; margin-top:2px;"><div style="width:' . (100 - $porcentajeFiado) . '%; background:#27ae60; height:8px; border-radius:6px;"></div></div>
                </div>
                <div><span style="font-size:8pt;">Pendiente (Fiado): <strong>$' . number_format($totalesConceptos['FIADO'], 2) . '</strong></span>
                    <div style="width:100%; background:#eee; height:8px; border-radius:6px; margin-top:2px;"><div style="width:' . $porcentajeFiado . '%; background:#e67e22; height:8px; border-radius:6px;"></div></div>
                </div>
            </div>
        </td>
    </tr>
</table>

<!-- === NUEVA SECCIÓN: EVOLUCIÓN DIARIA (REDISEÑADA, MÁS ORDENADA) === -->
<div class="evolution-container">
    <div class="evolution-title">📊 EVOLUCIÓN DIARIA POR CONCEPTO</div>
    <div class="scroll-wrapper">
        <div class="days-container">';

foreach ($dias as $fecha => $valores) {
    $diaLabel = date('d/m', strtotime($fecha));
    $ventaDia = $valores['VENTA'] ?? 0;
    $fiadoDia = $valores['FIADO'] ?? 0;
    $pinasDia = $valores['PIÑAS_CRIS'] ?? 0;
    $sobranteDia = $valores['SOBRANTE'] ?? 0;
    $totalDia = $ventaDia + $fiadoDia + $pinasDia + $sobranteDia;
    
    $html .= '<div class="day-card">
                <div class="day-label">' . $diaLabel . '</div>
                <div class="bars-group">
                    <div class="daily-bar bg-venta" style="height: ' . barHeight($ventaDia, $maxTotalDia) . 'px;">
                        <span class="bar-value">' . formatBarValue($ventaDia) . '</span>
                    </div>
                    <div class="daily-bar bg-fiado" style="height: ' . barHeight($fiadoDia, $maxTotalDia) . 'px;">
                        <span class="bar-value">' . formatBarValue($fiadoDia) . '</span>
                    </div>
                    <div class="daily-bar bg-pinas" style="height: ' . barHeight($pinasDia, $maxTotalDia) . 'px;">
                        <span class="bar-value">' . formatBarValue($pinasDia) . '</span>
                    </div>
                    <div class="daily-bar bg-sobrante" style="height: ' . barHeight($sobranteDia, $maxTotalDia) . 'px;">
                        <span class="bar-value">' . formatBarValue($sobranteDia) . '</span>
                    </div>
                </div>
                <div class="day-total">Total: $' . number_format($totalDia, 2) . '</div>
            </div>';
}

$html .= '</div>
    </div>
    <div class="legend">
        <span class="legend-item"><span class="dot bg-venta"></span> Venta Directa</span>
        <span class="legend-item"><span class="dot bg-fiado"></span> Fiado</span>
        <span class="legend-item"><span class="dot bg-pinas"></span> Piñas / Cris</span>
        <span class="legend-item"><span class="dot bg-sobrante"></span> Sobrante</span>
    </div>
</div>

<!-- Tabla de desglose diario (igual) -->
<div style="font-weight:bold; color:#2c3e50; margin-bottom:5px; font-size:9pt;">📋 DESGLOSE DIARIO DE OPERACIONES</div>
<table class="data-table">
    <thead>
        <tr>
            <th>Fecha</th>
            <th>Venta</th>
            <th>Fiado</th>
            <th>Piñas</th>
            <th>Sobrante</th>
            <th style="text-align:right;">Total</th>
        </tr>
    </thead>
    <tbody>';

foreach ($dias as $fecha => $vals) {
    $totalDia = array_sum($vals);
    $html .= '<tr>
        <td>' . date('d/m/Y', strtotime($fecha)) . '</td>
        <td>$' . number_format($vals['VENTA'] ?? 0, 2) . '</td>
        <td>$' . number_format($vals['FIADO'] ?? 0, 2) . '</td>
        <td>$' . number_format($vals['PIÑAS_CRIS'] ?? 0, 2) . '</td>
        <td>$' . number_format($vals['SOBRANTE'] ?? 0, 2) . '</td>
        <td style="text-align:right;"><strong>$' . number_format($totalDia, 2) . '</strong></td>
    </tr>';
}

$html .= '<tr class="total-row">
            <td><strong>TOTALES</strong></td>
            <td><strong>$' . number_format($totalesConceptos['VENTA'], 2) . '</strong></td>
            <td><strong>$' . number_format($totalesConceptos['FIADO'], 2) . '</strong></td>
            <td><strong>$' . number_format($totalesConceptos['PIÑAS_CRIS'], 2) . '</strong></td>
            <td><strong>$' . number_format($totalesConceptos['SOBRANTE'], 2) . '</strong></td>
            <td style="text-align:right;"><strong>$' . number_format($ventas, 2) . '</strong></td>
        </tr>
    </tbody>
</table>

<div class="footer">
    Generado por Comercializadora "CRIS" | ' . date('d/m/Y H:i:s') . '
</div>

</body>
</html>';

// ==================== GENERAR PDF (IGUAL) ====================
$options = new Options();
$options->set('isRemoteEnabled', true);
$options->set('defaultFont', 'Helvetica');
$dompdf = new Dompdf($options);
$dompdf->loadHtml($html);
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();

header("Content-Type: application/pdf");
header("Content-Disposition: inline; filename=Reporte_Viaje_$viajeId.pdf");
echo $dompdf->output();
exit;
?>