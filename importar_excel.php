<?php
// ==================================================================
// importar_excel.php - Versión corregida (índices de fila correctos)
// ==================================================================

// -------------------- CORS --------------------
header("Access-Control-Allow-Origin: http://localhost:4200");
header("Access-Control-Allow-Methods: POST, GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, X-Requested-With");
header("Access-Control-Allow-Credentials: true");

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    http_response_code(200);
    exit();
}

// -------------------- Configuración --------------------
ob_start();
ob_clean();
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;

header('Content-Type: application/json');
$respuesta = ['success' => false, 'mensaje' => '', 'data' => []];

// Validar método y archivo
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $respuesta['mensaje'] = "Método no permitido. Use POST.";
    echo json_encode($respuesta);
    exit;
}
if (!isset($_FILES['excel_file'])) {
    $respuesta['mensaje'] = "No se recibió el archivo (campo 'excel_file').";
    echo json_encode($respuesta);
    exit;
}
$archivo = $_FILES['excel_file'];
if ($archivo['error'] !== UPLOAD_ERR_OK) {
    $respuesta['mensaje'] = "Error al subir archivo. Código: " . $archivo['error'];
    echo json_encode($respuesta);
    exit;
}
$tiposPermitidos = ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/vnd.ms-excel'];
if (!in_array($archivo['type'], $tiposPermitidos)) {
    $respuesta['mensaje'] = "Formato no válido. Use .xlsx o .xls.";
    echo json_encode($respuesta);
    exit;
}

try {
    $spreadsheet = IOFactory::load($archivo['tmp_name']);
    $hojas = $spreadsheet->getAllSheets();
    if (empty($hojas)) throw new Exception("El archivo no contiene hojas.");

    $resultados = [];
    $pdo->beginTransaction();

    foreach ($hojas as $sheet) {
        $nombreHoja = $sheet->getTitle();
        // Convertir hoja a array asociativo con letras de columna
        $rows = $sheet->toArray(null, true, true, true);
        if (count($rows) < 8) {
            $resultados[] = "Hoja '$nombreHoja': muy pocas filas, se omite.";
            continue;
        }

        // --- Datos del proveedor (filas 1 a 6, columna B) ---
        // En el array $rows, el índice 0 es la fila 1 de Excel.
        $nombreProveedor = trim($rows[0]['B'] ?? '');
        $email           = trim($rows[1]['B'] ?? '');
        $telefono        = trim($rows[2]['B'] ?? '');
        $formaPago       = trim($rows[3]['B'] ?? 'Efectivo');
        $conceptoProv    = trim($rows[4]['B'] ?? 'Piña');
        // $saldoActual     = floatval($rows[5]['B'] ?? 0); // no se usa, se recalcula

        if (empty($nombreProveedor)) {
            $resultados[] = "Hoja '$nombreHoja': nombre de proveedor vacío, se omite.";
            continue;
        }

        // --- Buscar fila de encabezados (debe contener 'FECHA' en columna A) ---
        $headerRowIndex = null;
        foreach ($rows as $idx => $row) {
            if (!empty($row['A']) && strtoupper(trim($row['A'])) === 'FECHA') {
                $headerRowIndex = $idx;
                break;
            }
        }
        if ($headerRowIndex === null) {
            $resultados[] = "Hoja '$nombreHoja': no se encontró fila de encabezados (FECHA).";
            continue;
        }

        // Mapear columnas por letra según la fila de encabezados
        $headers = array_keys($rows[$headerRowIndex]); // letras A, B, C...
        $mapa = [];
        foreach ($headers as $colLetter) {
            $colName = trim($rows[$headerRowIndex][$colLetter] ?? '');
            $colUpper = strtoupper($colName);
            switch ($colUpper) {
                case 'FECHA': $mapa['fecha'] = $colLetter; break;
                case 'CONCEPTO': $mapa['concepto'] = $colLetter; break;
                case 'KILOS': $mapa['kilos'] = $colLetter; break;
                case 'COSTO KG': $mapa['costo_kg'] = $colLetter; break;
                case 'COSTO TOTAL': $mapa['costo_total'] = $colLetter; break;
                case 'CORTE': $mapa['corte'] = $colLetter; break;
                case 'PRESTAMO': $mapa['prestamo'] = $colLetter; break;
                case 'GASTOS':
                case 'ESTIVADA': $mapa['gastos'] = $colLetter; break;
                case 'EXTRA': $mapa['extra'] = $colLetter; break;
                case 'ABONO': $mapa['abono'] = $colLetter; break;
                case 'SALDO DESPUÉS': $mapa['saldo'] = $colLetter; break;
            }
        }
        if (!isset($mapa['fecha'])) {
            $resultados[] = "Hoja '$nombreHoja': falta columna FECHA.";
            continue;
        }

        // --- Leer movimientos desde la fila siguiente a los encabezados ---
        $movimientos = [];
        for ($i = $headerRowIndex + 1; $i < count($rows); $i++) {
            $filaData = $rows[$i];
            $fechaRaw = $filaData[$mapa['fecha']] ?? '';
            if (empty($fechaRaw)) continue;

            // Convertir fecha
            if (is_numeric($fechaRaw)) {
                $fecha = date('Y-m-d', Date::excelToTimestamp($fechaRaw));
            } else {
                $fecha = date('Y-m-d', strtotime($fechaRaw));
            }
            if (!$fecha) continue;

            // Función para obtener valor calculado de una celda (resuelve fórmulas)
            $getVal = function($colLetter) use ($sheet, $i) {
                if (!$colLetter) return 0;
                $celda = $sheet->getCell($colLetter . ($i + 1));
                return floatval($celda->getCalculatedValue());
            };

            $kilos      = $getVal($mapa['kilos'] ?? null);
            $costoTotal = $getVal($mapa['costo_total'] ?? null);
            $corte      = $getVal($mapa['corte'] ?? null);
            $prestamo   = $getVal($mapa['prestamo'] ?? null);
            $gastos     = $getVal($mapa['gastos'] ?? null);
            $extra      = $getVal($mapa['extra'] ?? null);
            $abono      = $getVal($mapa['abono'] ?? null);
            $conceptoFila = trim($filaData[$mapa['concepto']] ?? '');

            // Crear movimientos individuales por cada categoría
            if ($costoTotal != 0) {
                $movimientos[] = [
                    'fecha'       => $fecha,
                    'concepto'    => $conceptoFila ?: 'COMPRA',
                    'detalles'    => '',
                    'forma_pago'  => $formaPago,
                    'kilos'       => $kilos,
                    'costo_total' => $costoTotal
                ];
            }
            if ($corte != 0) {
                $movimientos[] = [
                    'fecha'       => $fecha,
                    'concepto'    => 'CORTE',
                    'detalles'    => "Corte: $corte",
                    'forma_pago'  => $formaPago,
                    'kilos'       => 0,
                    'costo_total' => $corte
                ];
            }
            if ($prestamo != 0) {
                $movimientos[] = [
                    'fecha'       => $fecha,
                    'concepto'    => 'PRESTAMO',
                    'detalles'    => "Préstamo: $prestamo",
                    'forma_pago'  => $formaPago,
                    'kilos'       => 0,
                    'costo_total' => $prestamo
                ];
            }
            if ($gastos != 0) {
                $movimientos[] = [
                    'fecha'       => $fecha,
                    'concepto'    => 'GASTOS',
                    'detalles'    => "Gasto: $gastos",
                    'forma_pago'  => $formaPago,
                    'kilos'       => 0,
                    'costo_total' => $gastos
                ];
            }
            if ($extra != 0) {
                $movimientos[] = [
                    'fecha'       => $fecha,
                    'concepto'    => 'EXTRA',
                    'detalles'    => "Extra: $extra",
                    'forma_pago'  => $formaPago,
                    'kilos'       => 0,
                    'costo_total' => $extra
                ];
            }
            if ($abono != 0) {
                $movimientos[] = [
                    'fecha'       => $fecha,
                    'concepto'    => 'ABONO',
                    'detalles'    => "Abono: $abono",
                    'forma_pago'  => $formaPago,
                    'kilos'       => 0,
                    'costo_total' => -$abono   // negativo para restar del saldo
                ];
            }
        }

        if (empty($movimientos)) {
            $resultados[] = "Hoja '$nombreHoja': sin movimientos válidos.";
            continue;
        }

        // Ordenar movimientos por fecha
        usort($movimientos, fn($a, $b) => strcmp($a['fecha'], $b['fecha']));

        // --- Guardar en base de datos ---
        $stmt = $pdo->prepare("SELECT id FROM proveedores WHERE nombre = ?");
        $stmt->execute([$nombreProveedor]);
        $proveedorId = $stmt->fetchColumn();

        if (!$proveedorId) {
            $stmt = $pdo->prepare("INSERT INTO proveedores (nombre, gmail, telefono, forma_pago, concepto, total_pagar) VALUES (?, ?, ?, ?, ?, 0)");
            $stmt->execute([$nombreProveedor, $email, $telefono, $formaPago, $conceptoProv]);
            $proveedorId = $pdo->lastInsertId();
        } else {
            // Eliminar historial anterior para reemplazarlo
            $stmt = $pdo->prepare("DELETE FROM historial_proveedores WHERE proveedor_id = ?");
            $stmt->execute([$proveedorId]);
        }

        $saldoFinal = 0;
        $stmtIns = $pdo->prepare("INSERT INTO historial_proveedores (proveedor_id, fecha, concepto, detalles, forma_pago, kilos, costo_total) VALUES (?, ?, ?, ?, ?, ?, ?)");
        foreach ($movimientos as $mov) {
            $stmtIns->execute([
                $proveedorId,
                $mov['fecha'],
                $mov['concepto'],
                $mov['detalles'],
                $mov['forma_pago'],
                $mov['kilos'],
                $mov['costo_total']
            ]);
            $saldoFinal += $mov['costo_total'];
        }

        $stmtUpd = $pdo->prepare("UPDATE proveedores SET total_pagar = ? WHERE id = ?");
        $stmtUpd->execute([$saldoFinal, $proveedorId]);

        $resultados[] = "✓ $nombreProveedor: " . count($movimientos) . " movimientos, saldo " . number_format($saldoFinal, 2);
    }

    $pdo->commit();
    $respuesta['success'] = true;
    $respuesta['mensaje'] = "Importación completada.\n" . implode("\n", $resultados);
    $respuesta['data'] = ['resultados' => $resultados];

} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $respuesta['mensaje'] = "Error: " . $e->getMessage();
    // Opcional: registrar el error en un log
    error_log($e->getMessage());
}

echo json_encode($respuesta);
exit;