<?php
session_start(); // ⬅️ PRIMERA LÍNEA
require_once 'config.php';

header('Content-Type: application/json');
header("Access-Control-Allow-Origin: *");
$data = json_decode(file_get_contents('php://input'), true);
$email = trim($data['email'] ?? '');
$password = $data['password'] ?? '';

if (!$email || !$password) {
    echo json_encode(['error' => 'Email y password requeridos']);
    exit;
}

try {
    $stmt = $pdo->prepare("SELECT id, name, email, password, role, sucursal FROM users WHERE email = ?");
    $stmt->execute([$email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($user && password_verify($password, $user['password'])) {
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['role'] = $user['role'];
        $_SESSION['sucursal'] = $user['sucursal'];
        $_SESSION['name'] = $user['name']; // ✅ Agrega el nombre también es útil

        // ✅ Elimina estas líneas (no son necesarias y pueden causar problemas)
        // session_write_close();
        // session_start();

        unset($user['password']);
        echo json_encode(['success' => true, 'user' => $user]);
    } else {
        echo json_encode(['error' => 'Credenciales inválidas']);
    }
} catch (Exception $e) {
    echo json_encode(['error' => $e->getMessage()]);
}
?>