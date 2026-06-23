<?php
require_once '../config.php';
header('Content-Type: application/vnd.ms-excel');
header('Content-Disposition: attachment; filename="pedidos_clientes_nuevos.xls"');

$cliente_id = intval($_GET['cliente_id'] ?? 0);
if ($cliente_id) {
    $stmt = $pdo->prepare("SELECT * FROM pedidos_clientes WHERE user_id = ? ORDER BY created_at DESC");
    $stmt->execute([$cliente_id]);
} else {
    $stmt = $pdo->query("SELECT * FROM pedidos_clientes ORDER BY created_at DESC");
}
$pedidos = $stmt->fetchAll();

echo "ID\tUsuario\tProducto\tCantidad\tPrecio\tTotal\tEstado\tFecha\n";
foreach ($pedidos as $p) {
    echo "{$p['id']}\t{$p['user_id']}\t{$p['producto_nombre']}\t{$p['cantidad']}\t{$p['precio_unitario']}\t{$p['monto_total']}\t{$p['estado']}\t{$p['created_at']}\n";
}
exit;
?>