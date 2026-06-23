<?php
require_once '../config.php';

// Recibir datos del formulario (incluyendo archivo)
$id = intval($_POST['id'] ?? 0);
if (!$id) {
    echo json_encode(['success' => false, 'error' => 'ID requerido']);
    exit;
}

$producto_nombre = $_POST['producto_nombre'] ?? '';
$cantidad = floatval($_POST['cantidad'] ?? 0);
$precio_unitario = floatval($_POST['precio_unitario'] ?? 0);
$monto_total = floatval($_POST['monto_total'] ?? 0);
$fecha_recogida = $_POST['fecha_recogida'] ?? null;
$pago_inicial = floatval($_POST['pago_inicial'] ?? 0);
$admin_comentario = $_POST['admin_comentario'] ?? '';

try {
    $pdo->beginTransaction();

    // Obtener comprobante actual
    $stmt = $pdo->prepare("SELECT comprobante_ruta FROM pedidos_clientes WHERE id = ?");
    $stmt->execute([$id]);
    $actual = $stmt->fetch();
    $comprobante_ruta = $actual['comprobante_ruta'] ?? null;

    // Procesar nuevo comprobante si se subió
    if (isset($_FILES['comprobante']) && $_FILES['comprobante']['error'] === UPLOAD_ERR_OK) {
        $uploadDir = '../uploads/comprobantes_pedidos/';
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);
        $extension = pathinfo($_FILES['comprobante']['name'], PATHINFO_EXTENSION);
        $nombreArchivo = 'pedido_' . $id . '_' . time() . '.' . $extension;
        $rutaCompleta = $uploadDir . $nombreArchivo;
        if (move_uploaded_file($_FILES['comprobante']['tmp_name'], $rutaCompleta)) {
            $comprobante_ruta = 'uploads/comprobantes_pedidos/' . $nombreArchivo;
        } else {
            throw new Exception('Error al guardar el comprobante');
        }
    }

    // Actualizar pedido
    $stmtUpd = $pdo->prepare("UPDATE pedidos_clientes 
        SET producto_nombre=?, cantidad=?, precio_unitario=?, monto_total=?, 
            fecha_recogida=?, pago_inicial=?, admin_comentario=?, 
            estado='pendiente', comprobante_ruta=?
        WHERE id=?");
    $stmtUpd->execute([
        $producto_nombre, $cantidad, $precio_unitario, $monto_total,
        $fecha_recogida, $pago_inicial, $admin_comentario,
        $comprobante_ruta, $id
    ]);

    $pdo->commit();
    echo json_encode(['success' => true]);
} catch(Exception $e) {
    $pdo->rollBack();
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>