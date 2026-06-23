<?php
require_once '../config.php';
require_once '../vendor/autoload.php';

use Dompdf\Dompdf;
use Dompdf\Options;

// Activar reporte de errores
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Obtener ID del cliente
$clienteId = intval($_GET['id'] ?? 0);

if (!$clienteId) {
    die("ERROR: ID de cliente no especificado");
}

try {
    // 1. Obtener datos de clientes
    $stmtCliente = $pdo->prepare("SELECT id, nombre, telefono, created_at FROM clientes WHERE id = ?");
    $stmtCliente->execute([$clienteId]);
    $cliente = $stmtCliente->fetch(PDO::FETCH_ASSOC);

    if (!$cliente) {
        die("ERROR: Cliente no encontrado en tabla clientes. ID: " . $clienteId);
    }

    // 2. Obtener datos de users
    $stmtUser = $pdo->prepare("SELECT id, name, email, activo, role, total_pagar FROM users WHERE id = ?");
    $stmtUser->execute([$clienteId]);
    $userData = $stmtUser->fetch(PDO::FETCH_ASSOC);

    $nombre = $cliente['nombre'];
    $email = $userData ? $userData['email'] : 'No registrado';
    $telefono = $cliente['telefono'] ?? 'No registrado';
    $totalPagar = $userData ? floatval($userData['total_pagar']) : 0;

    // 3. Obtener movimientos en orden ASC para calcular saldos correctamente
    $stmtMov = $pdo->prepare("SELECT id, fecha, concepto, kilos, costo_por_kilo, costo_total 
                              FROM historial_clientes 
                              WHERE cliente_id = ? 
                              ORDER BY fecha ASC, id ASC");
    $stmtMov->execute([$clienteId]);
    $movimientosASC = $stmtMov->fetchAll(PDO::FETCH_ASSOC);

    if (empty($movimientosASC)) {
        die("ERROR: No hay movimientos para el cliente ID: " . $clienteId);
    }

    // Calcular totales
    $totalCargos = 0;
    $totalAbonos = 0;
    foreach ($movimientosASC as $mov) {
        $monto = floatval($mov['costo_total']);
        $esAbono = (stripos(trim($mov['concepto']), 'abono') !== false);
        if ($esAbono) {
            $totalAbonos += abs($monto);
        } else {
            $totalCargos += $monto;
        }
    }

    // Calcular saldo acumulado después de cada movimiento en orden ASC
    $saldoAcumulado = 0;
    for ($i = 0; $i < count($movimientosASC); $i++) {
        $monto = floatval($movimientosASC[$i]['costo_total']);
        $esAbono = (stripos(trim($movimientosASC[$i]['concepto']), 'abono') !== false);
        if ($esAbono) {
            $saldoAcumulado -= abs($monto);
        } else {
            $saldoAcumulado += $monto;
        }
        $movimientosASC[$i]['saldo_despues'] = $saldoAcumulado;
    }

    $saldoFinal = $saldoAcumulado;

    // INVERTIR el orden para mostrar del más RECIENTE al más ANTIGUO
    $movimientosMostrar = array_reverse($movimientosASC);

    // Fechas del periodo
    $fechaInicio = $movimientosASC[0]['fecha'];
    $fechaFin = $movimientosASC[count($movimientosASC)-1]['fecha'];
    $periodoStr = date('d/m/Y', strtotime($fechaInicio)) . ' al ' . date('d/m/Y', strtotime($fechaFin));
    $fechaEmision = date('d/m/Y H:i:s');

    // Generar HTML del PDF
    $html = '<!DOCTYPE html>
    <html lang="es">
    <head>
        <meta charset="UTF-8">
        <title>Estado de Cuenta - ' . htmlspecialchars($nombre) . '</title>
        <style>
            body {
                font-family: Arial, sans-serif;
                margin: 20px;
                font-size: 11px;
            }
            .header {
                text-align: center;
                margin-bottom: 20px;
                border-bottom: 2px solid #2e7d32;
                padding-bottom: 10px;
            }
            .header h1 {
                color: #2e7d32;
                margin: 0;
                font-size: 20px;
            }
            .header h3 {
                color: #666;
                margin: 5px 0 0;
                font-size: 14px;
            }
            .info-cliente {
                margin-bottom: 15px;
                padding: 8px;
                background: #f5f5f5;
                border-radius: 5px;
                font-size: 10px;
            }
            .info-cliente table {
                width: 100%;
            }
            .info-cliente td {
                padding: 3px;
            }
            .resumen {
                display: flex;
                justify-content: space-between;
                margin-bottom: 15px;
                gap: 8px;
            }
            .resumen-card {
                flex: 1;
                padding: 8px;
                background: #e8f5e9;
                border-radius: 5px;
                text-align: center;
            }
            .resumen-card h4 {
                margin: 0 0 3px;
                color: #2e7d32;
                font-size: 10px;
            }
            .resumen-card .monto {
                font-size: 14px;
                font-weight: bold;
            }
            .resumen-card.verde .monto { color: #2e7d32; }
            .resumen-card.rojo .monto { color: #c62828; }
            .resumen-card.naranja .monto { color: #f9a825; }
            table {
                width: 100%;
                border-collapse: collapse;
                margin-top: 8px;
                font-size: 9px;
            }
            th {
                background: #2e7d32;
                color: white;
                padding: 5px;
                text-align: left;
            }
            td {
                padding: 4px;
                border-bottom: 1px solid #ddd;
            }
            .text-right {
                text-align: right;
            }
            .badge {
                display: inline-block;
                padding: 2px 6px;
                border-radius: 10px;
                font-size: 8px;
                font-weight: bold;
            }
            
            .saldo-col {
                background-color: #f0f8ff;
                font-weight: bold;
            }
            .abono-text { color: #2e7d32; font-weight: bold; }
            .cargo-text { color: #c62828; font-weight: bold; }
        </style>
    </head>
    <body>

    <div class="header">
        <h1>Cistian Tizapanzit</h1>
        <h3>ESTADO DE CUENTA</h3>
        <p style="font-size: 10px;">' . $periodoStr . '</p>
    </div>

    <div class="info-cliente">
        <table>
            <tr>
                <td><strong>Cliente:</strong> ' . htmlspecialchars($nombre) . '</td>
                <td><strong>ID:</strong> ' . str_pad($clienteId, 6, '0', STR_PAD_LEFT) . '</td>
            </tr>
            <tr>
                <td><strong>Correo:</strong> ' . htmlspecialchars($email) . '</td>
                <td><strong>Teléfono:</strong> ' . htmlspecialchars($telefono) . '</td>
            </tr>
            <tr>
                <td><strong>Fecha emisión:</strong> ' . $fechaEmision . '</td>
            </tr>
        </table>
    </div>

    <div class="resumen">
        <div class="resumen-card verde">
            <h4>TOTAL ABONOS</h4>
            <div class="monto">$ ' . number_format($totalAbonos, 2) . '</div>
        </div>
        <div class="resumen-card rojo">
            <h4>TOTAL VIAJES</h4>
            <div class="monto">$ ' . number_format($totalCargos, 2) . '</div>
        </div>
        <div class="resumen-card naranja">
            <h4>SALDO ACTUAL</h4>
            <div class="monto">$ ' . number_format($saldoFinal, 2) . '</div>
        </div>
    </div>

    <h3 style="font-size: 11px; margin: 10px 0 5px;">DETALLE DE MOVIMIENTOS</h3>
    <p style="font-size: 8px; margin: 0 0 5px;"><small>(Ordenados del más reciente al más antiguo)</small></p>
    <table>
        <thead>
            <tr>
                <th>FECHA</th>
                <th>CONCEPTO</th>
                <th class="text-right">KILOS</th>
                <th class="text-right">$/KG</th>
                <th class="text-right">VIAJES (-)</th>
                <th class="text-right">ABONOS (+)</th>
                <th class="text-right">SALDO</th>
            </tr>
        </thead>
        <tbody>';

    // Recorrer movimientos en orden DESC (del más reciente al más antiguo)
    foreach ($movimientosMostrar as $mov) {
        $fecha = date('d/m/Y', strtotime($mov['fecha']));
        $esAbono = (stripos(trim($mov['concepto']), 'abono') !== false);
        $monto = floatval($mov['costo_total']);
        
        $kilos = isset($mov['kilos']) ? floatval($mov['kilos']) : 0;
        $costoPorKilo = isset($mov['costo_por_kilo']) ? floatval($mov['costo_por_kilo']) : 0;
        
        if ($esAbono) {
            $abonos = '$ ' . number_format(abs($monto), 2);
            $cargos = '';
            $kilosMostrar = '—';
            $costoKiloMostrar = '—';
            $conceptoHtml = '<span class="abono-text">✓ ' . htmlspecialchars($mov['concepto']) . '</span>';
        } else {
            $cargos = '$ ' . number_format($monto, 2);
            $abonos = '';
            $kilosMostrar = number_format($kilos, 2);
            $costoKiloMostrar = '$ ' . number_format($costoPorKilo, 2);
            $conceptoHtml = '<span class="cargo-text">✗ ' . htmlspecialchars($mov['concepto']) . '</span>';
        }

        $saldoMostrar = '$ ' . number_format($mov['saldo_despues'], 2);

        $html .= '<tr>
            <td>' . $fecha . '</td>
            <td>' . $conceptoHtml . '</td>
            <td class="text-right">' . $kilosMostrar . '</td>
            <td class="text-right">' . $costoKiloMostrar . '</td>
            <td class="text-right">' . $cargos . '</td>
            <td class="text-right">' . $abonos . '</td>
            <td class="text-right saldo-col"><strong>' . $saldoMostrar . '</strong></td>
        </tr>';
    }

    $html .= '</tbody>
    </table>

    <footer>
        Documento generado automáticamente por el Sistema de Gestión<br>
        Este reporte refleja todos los movimientos registrados hasta la fecha.
    </footer>

    </body>
    </html>';

    // Crear instancia de Dompdf
    $options = new Options();
    $options->set('isRemoteEnabled', false);
    $options->set('defaultFont', 'Arial');
    $options->set('isHtml5ParserEnabled', true);
    
    $dompdf = new Dompdf($options);
    $dompdf->loadHtml($html);
    $dompdf->setPaper('A4', 'portrait'); // Cambiado a VERTICAL
    $dompdf->render();

    // Enviar el PDF al navegador para DESCARGAR AUTOMÁTICAMENTE
    $filename = "estado_cuenta_" . $clienteId . "_" . preg_replace('/[^a-zA-Z0-9]/', '_', $nombre) . ".pdf";
    $dompdf->stream($filename, array("Attachment" => true)); // Attachment true = descarga automática
    exit;
    
} catch (Exception $e) {
    die("ERROR en el script: " . $e->getMessage());
}
?>