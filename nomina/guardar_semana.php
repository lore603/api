<?php
require_once '../config.php';
header('Content-Type: application/json');

// Recibir datos
$input = json_decode(file_get_contents('php://input'), true);
$semana = $input['semana'] ?? '';
$trabajadores = $input['trabajadores'] ?? [];

if (!$semana || !is_array($trabajadores)) {
    http_response_code(400);
    echo json_encode(['error' => 'Datos inválidos']);
    exit;
}

$dias = ['L', 'M', 'X', 'J', 'V', 'S', 'D'];

try {
    $pdo->beginTransaction();
    $actualizados = 0;

    foreach ($trabajadores as $t) {
        $user_id = $t['id'] ?? null;
        $nombre = $t['nombre'] ?? '';
        $pagoPorDia = floatval($t['pagoPorDia'] ?? 0);
        $aumento = floatval($t['aumento'] ?? 0);
        $asistencias = $t['asistencias'] ?? [];
        $notas = $t['notas'] ?? '';

        // Si no hay user_id, buscar o crear
        if (!$user_id && $nombre) {
            $stmt = $pdo->prepare("SELECT id FROM users WHERE name = ? AND role = 3");
            $stmt->execute([$nombre]);
            $row = $stmt->fetch();
            if ($row) {
                $user_id = $row['id'];
            } else {
                $email = strtolower(str_replace(' ', '', $nombre)) . '@nomina.local';
                $password = password_hash('123456', PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, 3)");
                $stmt->execute([$nombre, $email, $password]);
                $user_id = $pdo->lastInsertId();
            }
        }

        if (!$user_id) continue;

        // Convertir asistencias a faltas (días que NO asistió)
        $faltas = [];
        for ($i = 0; $i < 7; $i++) {
            if (!$asistencias[$i]) {
                $faltas[] = $dias[$i];
            }
        }
        $faltasStr = implode(',', $faltas);

        // Preparar la consulta con ON DUPLICATE KEY UPDATE
        $stmt = $pdo->prepare("
            INSERT INTO asistencias 
                (user_id, semana, faltas, aumento, notas, pago_por_dia)
            VALUES (?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                faltas = VALUES(faltas),
                aumento = VALUES(aumento),
                notas = VALUES(notas),
                pago_por_dia = VALUES(pago_por_dia)
        ");
        $stmt->execute([$user_id, $semana, $faltasStr, $aumento, $notas, $pagoPorDia]);
        $actualizados++;
    }

    $pdo->commit();
    echo json_encode(['success' => true, 'actualizados' => $actualizados]);
} catch (Exception $e) {
    $pdo->rollBack();
    http_response_code(500);
    echo json_encode(['error' => 'Error en base de datos: ' . $e->getMessage()]);
}
?>