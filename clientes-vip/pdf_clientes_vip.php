<?php
require_once '../config.php';
require_once '../../libs/tcpdf/tcpdf.php';
$id = (int)$_GET['id'];

$cliente = $conn->query("SELECT name, email, telefono, total_pagar FROM users WHERE id = $id")->fetch_assoc();
$viajes = $conn->query("SELECT * FROM viajes_vip WHERE cliente_id = $id ORDER BY created_at");

$pdf = new TCPDF();
$pdf->AddPage();
$html = "<h1>Estado de Cuenta VIP: {$cliente['name']}</h1>";
$html .= "<p>Email: {$cliente['email']} | Tel: {$cliente['telefono']}</p>";
$html .= "<h3>Saldo Total: $".number_format($cliente['total_pagar'],2)."</h3>";
$html .= '<table border="1"><tr><th>Viaje</th><th>Kilos</th><th>Total Venta</th><th>Pagado</th><th>Pendiente</th></tr>';
while ($v = $viajes->fetch_assoc()) {
    $pagado = $v['total_venta'] - $v['saldo_pendiente'];
    $html .= "<tr><td>{$v['numero_viaje']}</td><td>{$v['kilos']}</td><td>$".number_format($v['total_venta'],2)."</td><td>$".number_format($pagado,2)."</td><td>$".number_format($v['saldo_pendiente'],2)."</td></tr>";
}
$html .= '</table>';
$pdf->writeHTML($html);
$pdf->Output("cliente_vip_$id.pdf", 'I');