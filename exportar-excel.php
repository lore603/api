<?php
// exportar_proveedores_final.php
// Clasifica movimientos por palabras clave. Cada categoría (excepto COMPRA) genera una columna.
// Columnas: FECHA | CONCEPTO | KILOS | COSTO KG | COSTO TOTAL | [CATEGORÍAS] | ABONO | SALDO DESPUÉS

ob_start();
ob_clean();
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="proveedores_detalle_categorias.xlsx"');
header('Cache-Control: max-age=0');

// ============================================================
// DEFINE TUS CATEGORÍAS AQUÍ
// ============================================================
$categorias = [
    'ABONO'    => ['palabras' => ['ABONO'], 'columna' => 'ABONO'],
    'CORTE'    => ['palabras' => ['CORTE'], 'columna' => 'CORTE'],
    'PRESTAMO' => ['palabras' => ['PRESTAMO'], 'columna' => 'PRESTAMO'],
    'GASTOS'   => ['palabras' => ['GASTO', 'FLETE', 'ESTIVADA'], 'columna' => 'GASTOS'],
    'EXTRA'    => ['palabras' => ['EXTRA', 'BONO'], 'columna' => 'EXTRA'],   // ← NUEVA CATEGORÍA
    'COMPRA'   => ['palabras' => ['PIÑA', 'SANDIA', 'MIELES', 'MD', 'CRIOLLA', 'COMPRA', 'FRUTA'], 'columna' => 'COMPRA']
];

// ============================================================
// Generar dinámicamente las columnas adicionales (todas menos COMPRA)
// ABONO se fuerza al final
// ============================================================
$columnas_adicionales = array_keys(array_diff_key($categorias, ['COMPRA' => true]));
if (($key = array_search('ABONO', $columnas_adicionales)) !== false) {
    unset($columnas_adicionales[$key]);
    $columnas_adicionales = array_values($columnas_adicionales);
    $columnas_adicionales[] = 'ABONO';
}

// Función para clasificar un movimiento
function clasificarMovimiento($concepto, $detalles, $kilos, $costo_total, $categorias) {
    $texto = strtoupper($concepto . ' ' . ($detalles ?? ''));
    
    // 1. Prioridad: categorías que no son COMPRA
    foreach ($categorias as $cat => $cfg) {
        if ($cat == 'COMPRA') continue;
        foreach ($cfg['palabras'] as $palabra) {
            if (strpos($texto, $palabra) !== false) {
                return $cat;
            }
        }
    }
    
    // 2. Si tiene kilos y costo positivo -> COMPRA
    if ($kilos > 0 && $costo_total > 0) {
        return 'COMPRA';
    }
    
    // 3. Palabras de COMPRA
    foreach ($categorias['COMPRA']['palabras'] as $palabra) {
        if (strpos($texto, $palabra) !== false) {
            return 'COMPRA';
        }
    }
    
    // 4. Por defecto: GASTOS
    return 'GASTOS';
}

try {
    $stmt = $pdo->query("SELECT * FROM proveedores ORDER BY nombre");
    $proveedores = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (empty($proveedores)) die('No hay proveedores');

    $spreadsheet = new Spreadsheet();
    $spreadsheet->removeSheetByIndex(0);

    foreach ($proveedores as $proveedor) {
        $sheetName = substr($proveedor['nombre'], 0, 31);
        $sheet = new \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet($spreadsheet, $sheetName);
        $spreadsheet->addSheet($sheet);
        $sheet->setTitle($sheetName);

        $row = 1;
        // Datos del proveedor
        $sheet->setCellValue("A$row", 'NOMBRE')->setCellValue("B$row", $proveedor['nombre']); $row++;
        $sheet->setCellValue("A$row", 'EMAIL')->setCellValue("B$row", $proveedor['gmail'] ?? ''); $row++;
        $sheet->setCellValue("A$row", 'TELÉFONO')->setCellValue("B$row", $proveedor['telefono'] ?? ''); $row++;
        $sheet->setCellValue("A$row", 'FORMA PAGO')->setCellValue("B$row", $proveedor['forma_pago'] ?? 'Efectivo'); $row++;
        $sheet->setCellValue("A$row", 'CONCEPTO')->setCellValue("B$row", $proveedor['concepto'] ?? 'Piña'); $row++;
        $sheet->setCellValue("A$row", 'SALDO ACTUAL')->setCellValue("B$row", $proveedor['total_pagar']);
        $sheet->getStyle("B$row")->getNumberFormat()->setFormatCode('$#,##0.00');
        $row += 2;

        // Obtener movimientos ordenados
        $stmtMov = $pdo->prepare("SELECT * FROM historial_proveedores WHERE proveedor_id = ? ORDER BY fecha ASC, id ASC");
        $stmtMov->execute([$proveedor['id']]);
        $movimientos = $stmtMov->fetchAll(PDO::FETCH_ASSOC);

        if (empty($movimientos)) {
            $sheet->setCellValue("A$row", 'No hay movimientos');
            continue;
        }

        // Agrupar por fecha
        $agrupado = [];
        foreach ($movimientos as $mov) {
            $fecha = date('Y-m-d', strtotime($mov['fecha']));
            $kilos = floatval($mov['kilos']);
            $costo_total = floatval($mov['costo_total']);
            $categoria = clasificarMovimiento($mov['concepto'], $mov['detalles'], $kilos, $costo_total, $categorias);

            if (!isset($agrupado[$fecha])) {
                $agrupado[$fecha] = [
                    'compra_kilos'   => 0,
                    'compra_costo'   => 0,
                    'concepto_texto' => '',
                    'totales'        => []
                ];
                foreach (array_keys($categorias) as $cat) {
                    $agrupado[$fecha]['totales'][$cat] = 0;
                }
                $agrupado[$fecha]['totales']['OTRO'] = 0;
            }

            if ($categoria == 'COMPRA') {
                $agrupado[$fecha]['compra_kilos'] += $kilos;
                $agrupado[$fecha]['compra_costo'] += $costo_total;
                if (empty($agrupado[$fecha]['concepto_texto']) && !empty($mov['concepto'])) {
                    $agrupado[$fecha]['concepto_texto'] = $mov['concepto'];
                }
            } else {
                if (isset($agrupado[$fecha]['totales'][$categoria])) {
                    $agrupado[$fecha]['totales'][$categoria] += $costo_total;
                } else {
                    $agrupado[$fecha]['totales']['OTRO'] += $costo_total;
                }
                if (empty($agrupado[$fecha]['concepto_texto']) && !empty($mov['concepto'])) {
                    $agrupado[$fecha]['concepto_texto'] = $mov['concepto'];
                }
            }
        }
        ksort($agrupado);

        // Calcular saldos correctamente
        $saldoFinalReal = floatval($proveedor['total_pagar']);
        $fechas = array_keys($agrupado);
        $saldos = [];
        $saldoTemp = 0;
        foreach ($fechas as $fecha) {
            $vals = $agrupado[$fecha];
            $cargos = $vals['compra_costo'];
            foreach ($columnas_adicionales as $colCat) {
                if ($colCat != 'ABONO') {
                    $cargos += ($vals['totales'][$colCat] ?? 0);
                }
            }
            $cargos += ($vals['totales']['OTRO'] ?? 0);
            $abonos = $vals['totales']['ABONO'] ?? 0;
            $saldoTemp += $cargos - $abonos;
            $saldos[$fecha] = $saldoTemp;
        }
        $diferencia = $saldoFinalReal - end($saldos);
        $saldoCorriente = $diferencia;
        foreach ($fechas as $fecha) {
            $vals = $agrupado[$fecha];
            $cargos = $vals['compra_costo'];
            foreach ($columnas_adicionales as $colCat) {
                if ($colCat != 'ABONO') {
                    $cargos += ($vals['totales'][$colCat] ?? 0);
                }
            }
            $cargos += ($vals['totales']['OTRO'] ?? 0);
            $abonos = $vals['totales']['ABONO'] ?? 0;
            $saldoCorriente += $cargos - $abonos;
            $saldos[$fecha] = $saldoCorriente;
        }

        // Construir encabezados del Excel
        $headers = ['FECHA', 'CONCEPTO', 'KILOS', 'COSTO KG', 'COSTO TOTAL'];
        foreach ($columnas_adicionales as $colCat) {
            $headers[] = $categorias[$colCat]['columna'];
        }
        $headers[] = 'SALDO DESPUÉS';

        $col = 'A';
        foreach ($headers as $header) {
            $sheet->setCellValue($col++ . $row, $header);
        }
        $headerStyle = [
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '2E7D32']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]]
        ];
        $sheet->getStyle("A$row:" . $col . $row)->applyFromArray($headerStyle);
        $row++;

        // Llenar filas
        foreach ($fechas as $fecha) {
            $vals = $agrupado[$fecha];
            $costoKgPromedio = ($vals['compra_kilos'] > 0 && $vals['compra_costo'] > 0) 
                                ? $vals['compra_costo'] / $vals['compra_kilos'] 
                                : 0;

            // Determinar concepto mostrado en columna B (dinámico)
            $conceptoMostrar = '';
            if ($vals['compra_kilos'] > 0) {
                $conceptoMostrar = !empty($vals['concepto_texto']) ? $vals['concepto_texto'] : 'COMPRA';
            } else {
                foreach ($columnas_adicionales as $cat) {
                    if ($cat != 'ABONO' && ($vals['totales'][$cat] ?? 0) > 0) {
                        $conceptoMostrar = $categorias[$cat]['columna'];
                        break;
                    }
                }
            }

            // Escribir datos fijos
            $sheet->setCellValue("A$row", $fecha);
            $sheet->setCellValue("B$row", $conceptoMostrar);
            // KILOS
            if ($vals['compra_kilos'] > 0) {
                $sheet->setCellValue("C$row", $vals['compra_kilos']);
                $sheet->getStyle("C$row")->getNumberFormat()->setFormatCode('0.00');
            } else {
                $sheet->setCellValue("C$row", '');
            }
            // COSTO KG
            if ($costoKgPromedio > 0) {
                $sheet->setCellValue("D$row", round($costoKgPromedio, 2));
                $sheet->getStyle("D$row")->getNumberFormat()->setFormatCode('0.00');
            } else {
                $sheet->setCellValue("D$row", '');
            }
            // COSTO TOTAL
            if ($vals['compra_costo'] > 0) {
                $sheet->setCellValue("E$row", $vals['compra_costo']);
                $sheet->getStyle("E$row")->getNumberFormat()->setFormatCode('$#,##0.00');
            } else {
                $sheet->setCellValue("E$row", '');
            }

            // Columnas adicionales (todas las categorías en orden)
            $colIdx = 6; // Columna F
            foreach ($columnas_adicionales as $cat) {
                $monto = $vals['totales'][$cat] ?? 0;
                $sheet->setCellValue(chr(64 + $colIdx) . $row, $monto);
                $sheet->getStyle(chr(64 + $colIdx) . $row)->getNumberFormat()->setFormatCode('$#,##0.00');
                $colIdx++;
            }
            // SALDO
            $sheet->setCellValue(chr(64 + $colIdx) . $row, $saldos[$fecha]);
            $sheet->getStyle(chr(64 + $colIdx) . $row)->getNumberFormat()->setFormatCode('$#,##0.00');

            $row++;
        }

        // Ajustar ancho de columnas
        $ultimaLetra = chr(64 + $colIdx);
        foreach (range('A', $ultimaLetra) as $colLetter) {
            $sheet->getColumnDimension($colLetter)->setAutoSize(true);
        }
    }

    $writer = new Xlsx($spreadsheet);
    $writer->save('php://output');
    exit;

} catch (Exception $e) {
    header('Content-Type: text/plain');
    echo 'Error: ' . $e->getMessage();
}
?>