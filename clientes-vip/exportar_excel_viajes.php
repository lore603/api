<?php
require_once '../config.php';
require_once('../vendor/autoload.php');

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

$cliente_id = $_GET['cliente_id'] ?? 0;
if (!$cliente_id) die('Cliente no especificado');

$stmt = $pdo->prepare("SELECT name FROM users WHERE id = ?");
$stmt->execute([$cliente_id]);
$cliente = $stmt->fetch();

$stmt = $pdo->prepare("SELECT created_at as fecha, numero_viaje, kilos, precio_venta, costo_compra, total_venta, ganancia, saldo_pendiente, estado 
                       FROM viajes_vip WHERE cliente_id = ? ORDER BY created_at DESC");
$stmt->execute([$cliente_id]);
$viajes = $stmt->fetchAll();

$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle('Viajes VIP');

$headers = ['Fecha', 'Nº Viaje', 'Kilos', 'Precio Venta', 'Costo Compra', 'Total Venta', 'Ganancia', 'Saldo Pend.', 'Estado'];
$sheet->fromArray($headers, NULL, 'A1');

$row = 2;
foreach ($viajes as $v) {
    $sheet->fromArray([
        $v['fecha'], $v['numero_viaje'], $v['kilos'], $v['precio_venta'], $v['costo_compra'],
        $v['total_venta'], $v['ganancia'], $v['saldo_pendiente'], $v['estado']
    ], NULL, 'A' . $row);
    $row++;
}

$writer = new Xlsx($spreadsheet);
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment;filename="viajes_vip_' . $cliente['name'] . '.xlsx"');
$writer->save('php://output');
?>