<?php
declare(strict_types=1);

require __DIR__ . '/app/database.php';
require __DIR__ . '/app/correo.php';
require __DIR__ . '/app/recuperacion.php';

ini_set('session.use_strict_mode', '1');
session_set_cookie_params([
    'httponly' => true,
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'samesite' => 'Lax',
]);
session_start();
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));

$token = $_POST['token'] ?? $_GET['token'] ?? '';
$token = is_string($token) ? $token : '';
$restablecer = $token !== '';
$error = '';
$mensaje = '';
$completado = false;

if ($restablecer && (strlen($token) !== 64 || !ctype_xdigit($token))) {
    $error = 'El enlace no es válido. Solicita uno nuevo.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf'] ?? null;
    try {
        if (!is_string($csrf) || !hash_equals($_SESSION['csrf'], $csrf)) {
            http_response_code(400);
            $error = 'La solicitud caducó. Vuelve a intentarlo.';
        } elseif ($restablecer) {
            $clave = is_string($_POST['clave'] ?? null) ? $_POST['clave'] : '';
            if (!mb_check_encoding($clave, 'UTF-8') || mb_strlen($clave) < 12 || strlen($clave) > 72 ||
                str_contains($clave, "\0") || $clave !== ($_POST['confirmar'] ?? null)) {
                $error = 'Usa al menos 12 caracteres y hasta 72 bytes. Las dos contraseñas deben coincidir.';
            } elseif (!restablecerContrasena(database(), $token, $clave)) {
                $error = 'El enlace venció o ya fue utilizado. Solicita uno nuevo.';
            } else {
                $completado = true;
                $mensaje = 'Tu contraseña se actualizó. Ya puedes iniciar sesión.';
            }
        } else {
            $correo = is_string($_POST['correo'] ?? null) ? trim($_POST['correo']) : '';
            $gmail = configurarRemitente();
            $remitente = $gmail['usuario'] ?? (getenv('SGPP_MAIL_FROM') ?: '');
            $url = getenv('SGPP_BASE_URL') ?: 'http://localhost:8080/SGPP';
            $local = in_array(parse_url($url, PHP_URL_HOST), ['localhost','127.0.0.1','[::1]'], true);
            if (!filter_var($remitente, FILTER_VALIDATE_EMAIL)) {
                http_response_code(503);
                $error = 'SGPP todavía no tiene una cuenta de envío configurada. El administrador debe activar el correo institucional.';
            } elseif (!filter_var($url, FILTER_VALIDATE_URL) || strpbrk($url,'?#') ||
                !in_array(parse_url($url, PHP_URL_SCHEME), $local ? ['https','http'] : ['https'], true)) {
                http_response_code(503);
                $error = 'El administrador debe revisar la dirección web de SGPP.';
            } else {
                solicitarRecuperacion(database(), $correo, $remitente, $url, $gmail, $local);
                $mensaje = 'Si tu cuenta está activa, revisa tu correo institucional. El enlace vence en 30 minutos.'
                    . ($local ? ' Ábrelo en la computadora donde se ejecuta XAMPP.' : '');
            }
        }
    } catch (PDOException $exception) {
        error_log('SGPP: error en recuperación (' . $exception->getCode() . ')');
        http_response_code(503);
        $error = 'La recuperación no está disponible en este momento.';
    } catch (ValueError $exception) {
        error_log('SGPP: configuración de recuperación inválida.');
        http_response_code(503);
        $error = 'La recuperación no está disponible en este momento.';
    }
}

function escaparRecuperacion(string $valor): string
{
    return htmlspecialchars($valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Recuperar contraseña | SGPP</title>
    <link rel="stylesheet" href="assets/acceso.css?v=1">
    <script src="assets/tema.js"></script>
    <script src="assets/login.js?v=5" defer></script>
</head>
<body>
<main class="layout">
    <?php require __DIR__.'/app/portada.php'; ?>
    <h1 id="titulo-acceso"><?= $restablecer ? 'Nueva contraseña' : 'Recuperar contraseña' ?></h1>
    <?php if (!$mensaje && !$error): ?>
        <p class="intro"><?= $restablecer ? 'Usa al menos 12 caracteres y confirma tu nueva clave.' : 'Te enviaremos un enlace a tu correo institucional para cambiar tu clave.' ?></p>
    <?php endif; ?>
    <?php if ($error !== ''): ?><p class="error" role="alert"><?= escaparRecuperacion($error) ?></p><?php endif; ?>
    <?php if ($mensaje !== ''): ?><p class="intro" role="status"><?= escaparRecuperacion($mensaje) ?></p><?php endif; ?>
    <?php if (!$completado): ?>
        <form method="post" action="recuperar.php">
            <input type="hidden" name="csrf" value="<?= escaparRecuperacion($_SESSION['csrf']) ?>">
            <?php if ($restablecer): ?>
                <input type="hidden" name="token" value="<?= escaparRecuperacion($token) ?>">
                <label for="clave">Nueva contraseña</label>
                <input id="clave" name="clave" type="password" autocomplete="new-password" minlength="12" required>
                <label for="confirmar">Confirmar contraseña</label>
                <input id="confirmar" name="confirmar" type="password" autocomplete="new-password" minlength="12" required>
                <button class="principal">Guardar contraseña</button>
            <?php else: ?>
                <label for="correo">Correo institucional UNDAC</label>
                <input id="correo" name="correo" type="email" placeholder="usuario@undac.edu.pe" autocomplete="email" maxlength="254" required>
                <button class="principal">Enviar enlace</button>
            <?php endif; ?>
        </form>
    <?php endif; ?>
    <nav class="recuperacion-enlaces" aria-label="Opciones de acceso">
        <a href="./">Volver al inicio de sesión</a>
        <?php if ($restablecer && !$completado): ?><a href="recuperar.php">Solicitar otro enlace</a><?php endif; ?>
    </nav>
        </div>
        <footer class="universidad">Universidad Nacional Daniel Alcides Carrión <span>• © <?= date('Y') ?></span></footer>
    </section>
</main>
</body>
</html>
