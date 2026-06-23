<?php
require_once '../config.php';

$data = json_decode(file_get_contents('php://input'), true);
$cliente_id = intval($data['cliente_id'] ?? 0);
if (!$cliente_id) exit(json_encode(['success' => false, 'error' => 'ID de cliente requerido']));

try {
    $pdo->beginTransaction();
    
    // Obtener datos del usuario
    $stmt = $pdo->prepare("SELECT id, name, email, telefono, total_pagar FROM users WHERE id = ? AND role = 5");
    $stmt->execute([$cliente_id]);
    $user = $stmt->fetch();
    if (!$user) throw new Exception('Cliente no encontrado o no es nuevo');
    
    // Verificar saldo cero
    if (floatval($user['total_pagar']) != 0) {
        throw new Exception('No se puede convertir porque tiene saldo pendiente: ' . $user['total_pagar']);
    }
    
    // Cambiar rol a 4 (cliente regular)
    $stmt2 = $pdo->prepare("UPDATE users SET role = 4 WHERE id = ?");
    $stmt2->execute([$cliente_id]);
    
    // Insertar en tabla clientes (ajusta columnas según tu esquema)
    $stmt3 = $pdo->prepare("INSERT INTO clientes (user_id, nombre, gmail, telefono, total_pagar, forma_pago, concepto, detalles, created_at) VALUES (?, ?, ?, ?, 0, 'Efectivo', 'Convertido desde nuevo', 'Cliente promovido a regular', NOW())");
    $stmt3->execute([$cliente_id, $user['name'], $user['email'], $user['telefono']]);
    
    $pdo->commit();
    echo json_encode(['success' => true]);
} catch(Exception $e) {
    $pdo->rollBack();
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>