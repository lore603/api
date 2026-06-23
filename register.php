<?php
require_once 'config.php';

$data = json_decode(file_get_contents('php://input'), true);

if (!$data) {
    echo json_encode(['error' => 'No data received']);
    exit;
}

$name = trim($data['name'] ?? '');
$email = trim($data['email'] ?? '');
$password = $data['password'] ?? '';

if (empty($name) || empty($email) || empty($password)) {
    echo json_encode(['error' => 'All fields are required']);
    exit;
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['error' => 'Invalid email format']);
    exit;
}

// Verificar si el email ya existe
$stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
$stmt->execute([$email]);
if ($stmt->fetch()) {
    echo json_encode(['error' => 'Email already registered']);
    exit;
}

$hashedPassword = password_hash($password, PASSWORD_DEFAULT);

// Asignar rol según el email (solo para demo, puedes personalizar)
$role = 5; // cliente nuevo por defecto
if (strpos($email, 'admin') !== false) {
    $role = 1;
} elseif (strpos($email, 'admin2') !== false) {
    $role = 2;
} elseif (strpos($email, 'trabajador') !== false) {
    $role = 3;
} elseif (strpos($email, 'cliente') !== false) {
    $role = 4;
}

$stmt = $pdo->prepare("INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, ?)");
if ($stmt->execute([$name, $email, $hashedPassword, $role])) {
    echo json_encode([
        'success' => true,
        'message' => 'User registered successfully',
        'user' => [
            'id' => $pdo->lastInsertId(),
            'name' => $name,
            'email' => $email,
            'role' => $role
        ]
    ]);
} else {
    echo json_encode(['error' => 'Registration failed']);
}
?>