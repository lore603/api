<?php
// Deshabilitar la visualización de errores en la salida
ini_set('display_errors', 0);
error_reporting(E_ALL);
// Limpiar cualquier salida previa (por si acaso)
if (ob_get_level()) ob_clean();

header('Content-Type: application/json');

require_once '../config.php';

// Verificar que $conn existe y es válida
if (!isset($conn) || $conn->connect_error) {
    echo json_encode(['success' => false, 'error' => 'Conexión a base de datos fallida']);
    exit;
}

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($id <= 0) {
    echo json_encode(['success' => false, 'error' => 'ID no válido']);
    exit;
}

// Iniciar transacción
$conn->begin_transaction();

try {
    // Eliminar movimientos relacionados (ajusta los nombres de columna si es necesario)
    $tablas = [
        'gastos_extra' => 'cliente_id',
        'viajes_vip' => 'cliente_id',
        'pagos_viaje' => 'cliente_id',
        'pedidos_cliente' => 'cliente_id'
    ];
    
    foreach ($tablas as $tabla => $columna) {
        $stmt = $conn->prepare("DELETE FROM $tabla WHERE $columna = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $stmt->close();
    }
    
    // Eliminar el usuario VIP
    $stmt = $conn->prepare("DELETE FROM users WHERE id = ? AND role = 6");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $eliminados = $stmt->affected_rows;
    $stmt->close();
    
    if ($eliminados === 0) {
        throw new Exception("No se encontró el usuario con ID $id o no es VIP (role 6)");
    }
    
    $conn->commit();
    echo json_encode(['success' => true, 'message' => 'Cliente VIP y sus movimientos eliminados']);
    
} catch (Exception $e) {
    $conn->rollback();
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}

$conn->close();
?>