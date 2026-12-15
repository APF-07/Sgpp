<?php
declare(strict_types=1);

function solicitarRecuperacion(PDO $pdo, string $correo, string $remitente, string $url, ?array $gmail, bool $local): void
{
    $correo = strtolower($correo);
    if (strlen($correo) > 254 || !filter_var($correo, FILTER_VALIDATE_EMAIL) || !str_ends_with($correo, '@undac.edu.pe')) {
        return;
    }

    $token = bin2hex(random_bytes(32));
    $hash = hash('sha256', $token);
    $pdo->beginTransaction();
    try {
        $cuenta = $pdo->prepare('SELECT id FROM usuarios WHERE correo = ? AND activo = 1 FOR UPDATE');
        $cuenta->execute([$correo]);
        $id = $cuenta->fetchColumn();
        if (!$id) {
            $pdo->commit();
            return;
        }
        $previa = $pdo->prepare('SELECT usuario_id FROM recuperaciones_contrasena
            WHERE usuario_id = ? AND solicitado_en > UTC_TIMESTAMP() - INTERVAL 2 MINUTE');
        $previa->execute([$id]);
        if ($previa->fetchColumn()) {
            $pdo->commit();
            return;
        }
        $guardar = $pdo->prepare('INSERT INTO recuperaciones_contrasena
            (usuario_id, correo, token_hash, solicitado_en, vence_en)
            VALUES (?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP() + INTERVAL 30 MINUTE)
            ON DUPLICATE KEY UPDATE correo = VALUES(correo), token_hash = VALUES(token_hash),
            solicitado_en = VALUES(solicitado_en), vence_en = VALUES(vence_en)');
        $guardar->execute([$id, $correo, $hash]);
        $pdo->commit();
    } catch (Throwable $error) {
        $pdo->rollBack();
        throw $error;
    }

    $enlace = rtrim($url, '/') . '/recuperar.php?token=' . $token;
    $mensaje = "Se solicitó cambiar tu contraseña de SGPP. El enlace es de un solo uso y vence en 30 minutos."
        . ($local ? " Ábrelo en la computadora donde se ejecuta XAMPP." : '')
        . "\r\n\r\n" . $enlace . "\r\n\r\nSi no solicitaste el cambio, ignora este correo.";
    // El enlace va directamente al destinatario. Nunca se almacena en la cola ni en la campana.
    try {
        if ($gmail !== null) {
            $mail = clienteGmail($gmail);
            $mail->addAddress($correo);
            $mail->Subject = 'SGPP · Restablecer contraseña';
            $mail->Body = $mensaje;
            $enviado = $mail->send();
        } else {
            $enviado = @mail($correo, 'SGPP - Restablecer contrasena', $mensaje, [
                'From' => $remitente,
                'MIME-Version' => '1.0',
                'Content-Type' => 'text/plain; charset=UTF-8',
            ]);
        }
    } catch (PHPMailer\PHPMailer\Exception $ex) {
        $enviado = false;
    }
    if (!$enviado) {
        $cancelar = $pdo->prepare('DELETE FROM recuperaciones_contrasena WHERE usuario_id = ? AND token_hash = ?');
        $cancelar->execute([$id, $hash]);
        error_log('SGPP: el servicio de correo no aceptó la solicitud de recuperación.');
    }
}

function restablecerContrasena(PDO $pdo, string $token, string $clave): bool
{
    $hash = hash('sha256', $token);
    $claveHash = password_hash($clave, PASSWORD_DEFAULT);
    $pdo->beginTransaction();
    try {
        $buscar = $pdo->prepare('SELECT u.id FROM usuarios u JOIN recuperaciones_contrasena r ON r.usuario_id = u.id
            WHERE r.token_hash = ? AND r.vence_en > UTC_TIMESTAMP() AND r.correo = u.correo AND u.activo = 1 FOR UPDATE');
        $buscar->execute([$hash]);
        $id = $buscar->fetchColumn();
        if (!$id) {
            $pdo->commit();
            return false;
        }
        $actualizar = $pdo->prepare('UPDATE usuarios SET contrasena = ? WHERE id = ?');
        $actualizar->execute([$claveHash, $id]);
        $eliminar = $pdo->prepare('DELETE FROM recuperaciones_contrasena WHERE usuario_id = ?');
        $eliminar->execute([$id]);
        $pdo->commit();
        return true;
    } catch (Throwable $error) {
        $pdo->rollBack();
        throw $error;
    }
}
