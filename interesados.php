<?php
// Desactivar errores en pantalla
ini_set('display_errors', 0);
error_reporting(E_ALL);

// Headers CORS
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Manejar preflight OPTIONS
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Solo aceptar POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Método no permitido']);
    exit();
}

// Incluir configuración de base de datos
require_once 'config.php';

// Leer entrada JSON
$input = json_decode(file_get_contents('php://input'), true);
$email = filter_var($input['email'] ?? '', FILTER_VALIDATE_EMAIL);

if (!$email) {
    echo json_encode(['success' => false, 'message' => 'Correo inválido']);
    exit();
}

// Verificar si PHPMailer está instalado
$phpmailerAvailable = file_exists('../vendor/autoload.php');
if ($phpmailerAvailable) {
    require_once '../vendor/autoload.php';
}

try {
    // Verificar duplicado
    $stmt = $pdo->prepare("SELECT id FROM interesados WHERE email = ?");
    $stmt->execute([$email]);
    if ($stmt->fetch()) {
        echo json_encode(['success' => false, 'message' => 'Este correo ya está suscrito']);
        exit();
    }

    // Insertar en BD
    $stmt = $pdo->prepare("INSERT INTO interesados (email, fecha_registro) VALUES (?, NOW())");
    $stmt->execute([$email]);

    $emailSent = false;
    if ($phpmailerAvailable) {
        $mail = new PHPMailer\PHPMailer\PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host       = 'smtp.gmail.com';
            $mail->SMTPAuth   = true;
            $mail->Username   = 'lorenaoriente8595@gmail.com';
            $mail->Password   = 'dlpozibllgtbcqnk'; // Contraseña de aplicación (16 caracteres)
            $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port       = 587;
            $mail->setFrom('no-reply@frutadelicias.com', 'FrutaDelicias');
            $mail->addAddress($email);
            $mail->isHTML(true);
            $mail->setFrom('lorenaoriente8595@gmail.com', 'FrutaDelicias');
  $mail->Subject = "¡Bienvenido a FrutaDelicias, CRISTIAN TIZAPANTZI";

$mail->Body = '
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bienvenido a FrutaDelicias</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        body {
            margin: 0;
            padding: 0;
            background-color: #0A0A0A;
            font-family: "Inter", "Segoe UI", "Poppins", Arial, sans-serif;
        }
        /* Contenedor principal a ancho completo */
        .full-width {
            width: 100%;
            background: #0A0A0A;
        }
        /* Contenido centrado con max-width */
        .container {
            max-width: 700px;
            margin: 0 auto;
            padding: 0 20px;
        }
        /* Hero con fondo animado */
        .hero {
            background: linear-gradient(135deg, #FFD700, #FFA500, #FFD700);
            background-size: 200% 200%;
            animation: gradientMove 6s ease infinite;
            padding: 80px 20px;
            text-align: center;
            border-radius: 0 0 40px 40px;
            margin-bottom: 30px;
        }
        @keyframes gradientMove {
            0% { background-position: 0% 50%; }
            50% { background-position: 100% 50%; }
            100% { background-position: 0% 50%; }
        }
        .hero h1 {
            font-size: 3.5rem;
            font-weight: 900;
            letter-spacing: -2px;
            color: #0A0A0A;
            text-shadow: 3px 3px 0 rgba(255,255,255,0.3);
            margin-bottom: 10px;
            animation: glitchText 2s infinite;
        }
        /* Efecto pixelado / glitch en el texto */
        @keyframes glitchText {
            0%, 100% { text-shadow: 2px 0 0 rgba(255,0,0,0.5), -2px 0 0 rgba(0,255,0,0.5); transform: skew(0deg); }
            25% { text-shadow: -3px 1px 0 rgba(255,0,0,0.7), 3px -1px 0 rgba(0,255,0,0.7); transform: skew(1deg); }
            50% { text-shadow: 2px -2px 0 rgba(255,0,0,0.8), -2px 2px 0 rgba(0,255,0,0.8); transform: skew(-1deg); }
            75% { text-shadow: -1px 2px 0 rgba(255,0,0,0.6), 1px -2px 0 rgba(0,255,0,0.6); transform: skew(0.5deg); }
        }
        .hero p {
            font-size: 1.4rem;
            font-weight: 600;
            color: #1A1A1A;
            background: rgba(0,0,0,0.1);
            display: inline-block;
            padding: 8px 20px;
            border-radius: 50px;
            backdrop-filter: blur(4px);
        }
        /* Saludo personalizado con animación fade-up */
        .greeting {
            font-size: 1.8rem;
            font-weight: 700;
            color: #FFD700;
            text-align: center;
            margin: 30px 0 20px;
            animation: fadeUp 0.8s ease-out;
        }
        @keyframes fadeUp {
            from { opacity: 0; transform: translateY(30px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .description {
            font-size: 1.1rem;
            line-height: 1.6;
            color: #DDD;
            text-align: center;
            margin-bottom: 40px;
            animation: fadeUp 0.9s ease-out;
        }
        /* Tarjetas de beneficios con hover pixelado */
        .benefits {
            display: flex;
            flex-wrap: wrap;
            gap: 20px;
            margin: 40px 0;
        }
        .benefit-card {
            flex: 1;
            min-width: 180px;
            background: rgba(255,255,255,0.05);
            backdrop-filter: blur(10px);
            border-radius: 24px;
            padding: 25px 15px;
            text-align: center;
            border: 1px solid rgba(255,215,0,0.3);
            transition: all 0.4s cubic-bezier(0.2, 0.9, 0.4, 1.1);
            animation: fadeUp 1s ease-out;
        }
        .benefit-card:hover {
            transform: translateY(-8px);
            border-color: #FFD700;
            box-shadow: 0 10px 25px -5px rgba(255,215,0,0.3);
            filter: blur(0.5px) brightness(1.05); /* pequeño efecto pixelado/pixelado sutil */
        }
        .benefit-card i {
            font-size: 2.5rem;
            color: #FFD700;
            margin-bottom: 15px;
            display: inline-block;
            transition: transform 0.3s;
        }
        .benefit-card:hover i {
            transform: scale(1.1) rotate(3deg);
        }
        .benefit-card h4 {
            font-size: 1.3rem;
            font-weight: 700;
            color: #FFD700;
            margin-bottom: 10px;
        }
        .benefit-card p {
            font-size: 0.9rem;
            color: #CCC;
        }
        /* Botón principal con animación de pulso */
        .btn {
            display: inline-block;
            background: linear-gradient(135deg, #00E676, #69F0AE);
            color: #0A0A0A;
            font-weight: 800;
            text-decoration: none;
            padding: 16px 40px;
            border-radius: 60px;
            font-size: 1.2rem;
            margin: 20px 0 10px;
            transition: all 0.3s;
            box-shadow: 0 6px 14px rgba(0,230,118,0.4);
            animation: pulse 2s infinite;
        }
        @keyframes pulse {
            0% { transform: scale(1); box-shadow: 0 4px 12px rgba(0,230,118,0.4); }
            50% { transform: scale(1.03); box-shadow: 0 8px 20px rgba(0,230,118,0.6); }
            100% { transform: scale(1); box-shadow: 0 4px 12px rgba(0,230,118,0.4); }
        }
        .btn:hover {
            transform: scale(1.05);
            box-shadow: 0 12px 28px rgba(0,230,118,0.7);
            animation: none;
        }
        .small-note {
            font-size: 0.75rem;
            color: #888;
            text-align: center;
            margin-top: 20px;
        }
        /* Footer */
        .footer {
            background: #030303;
            padding: 30px 20px;
            text-align: center;
            margin-top: 40px;
            border-top: 1px solid rgba(255,215,0,0.2);
        }
        .social a {
            display: inline-block;
            margin: 0 15px;
            color: #FFD700;
            font-size: 1.5rem;
            transition: transform 0.2s;
            text-decoration: none;
        }
        .social a:hover {
            transform: translateY(-4px);
        }
        .footer-text {
            font-size: 0.75rem;
            color: #777;
            margin-top: 15px;
        }
        .footer-text a {
            color: #FFD700;
            text-decoration: none;
        }
        /* Media queries para móvil */
        @media (max-width: 600px) {
            .hero h1 {
                font-size: 2.2rem;
            }
            .hero p {
                font-size: 1rem;
            }
            .greeting {
                font-size: 1.4rem;
            }
            .description {
                font-size: 1rem;
            }
            .benefit-card {
                min-width: 100%;
            }
            .btn {
                padding: 12px 30px;
                font-size: 1rem;
            }
        }
    </style>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
</head>
<body>
    <div class="full-width">
        <div class="hero">
            <div class="container">
                <h1>🍍 FRUTADELICIAS 🍉</h1>
                <p>Piñas y sandías de la más alta calidad</p>
            </div>
        </div>
        <div class="container">
            <div class="greeting">
                ✨ ¡Bienvenido, <strong>' . htmlspecialchars($email) . '</strong>! ✨
            </div>
            <div class="description">
                Somos una empresa familiar con más de 20 años de experiencia. <br>
                Te invitamos a disfrutar de nuestras frutas frescas, sostenibles y llenas de sabor.
            </div>
            <div class="benefits">
                <div class="benefit-card">
                    <i class="fas fa-leaf"></i>
                    <h4>100% Natural</h4>
                    <p>Cultivadas con amor y responsabilidad</p>
                </div>
                <div class="benefit-card">
                    <i class="fas fa-truck-fast"></i>
                    <h4>Envíos rápidos</h4>
                    <p>A todo el país en 24h</p>
                </div>
                <div class="benefit-card">
                    <i class="fas fa-gem"></i>
                    <h4>Calidad premium</h4>
                    <p>Seleccionadas a mano</p>
                </div>
            </div>
            <div style="text-align: center;">
                <a href="https://sypcristian.com" class="btn">
                    🛒 DESCUBRE NUESTROS PRODUCTOS 🛒
                </a>
                <div class="small-note">
                    *Ofertas exclusivas solo para suscriptores
                </div>
            </div>
        </div>
        <div class="footer">
            <div class="social">
                <a href="#"><i class="fab fa-facebook-f"></i></a>
                <a href="#"><i class="fab fa-instagram"></i></a>
                <a href="#"><i class="fab fa-whatsapp"></i></a>
            </div>
            <div class="footer-text">
                <p>&copy; 2025 FrutaDelicias - Cristian Tizapantzi. Todos los derechos reservados.</p>
                <p>¿No deseas recibir estos correos? <a href="#">Desuscribirse</a></p>
            </div>
        </div>
    </div>
</body>
</html>
';
            $mail->send();
            $emailSent = true;
        } catch (Exception $e) {
            error_log("Error PHPMailer: " . $mail->ErrorInfo);
        }
    }

    echo json_encode([
        'success' => true,
        'message' => 'Suscripción exitosa. ' . ($emailSent ? 'Revisa tu correo.' : ($phpmailerAvailable ? 'No se pudo enviar el correo de bienvenida, pero ya estás suscrito.' : 'PHPMailer no instalado, pero ya estás suscrito.'))
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Error interno: ' . $e->getMessage()]);
}
?>