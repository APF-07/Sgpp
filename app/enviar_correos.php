<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require __DIR__.'/database.php';
require __DIR__.'/flujo.php';
require __DIR__.'/notificaciones.php';
require __DIR__.'/correo.php';

try {
    if (($argv[1]??'')==='--validar') {
        $config=json_decode(stream_get_contents(STDIN),true);
        if (!is_array($config) || !correoInstitucional($config['usuario']??'') ||
            !preg_match('/^[a-zA-Z0-9]{16}$/D',$config['clave']??'')) {
            fwrite(STDERR,"Revisa el correo UNDAC y los 16 caracteres de la clave de aplicacion.\n");
            exit(1);
        }
        $mail=clienteGmail($config);
        if (!$mail->smtpConnect()) throw new RuntimeException('SMTP');
        $mail->smtpClose();
        echo "Gmail acepto la conexion. No se envio ningun mensaje de prueba.\n";
        exit;
    }
    $db=database();
    if (!colaInstalada($db)) {
        fwrite(STDERR,"Importa notificaciones_correo.sql en sgpp.\n");
        exit(2);
    }
    if (!configurarRemitente()) {
        fwrite(STDERR,"Configura el remitente de Gmail institucional.\n");
        exit(3);
    }
    echo 'Mensajes aceptados por SMTP: '.procesarCorreos($db,25).PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR,($argv[1]??'')==='--validar'
        ? "No se pudo autenticar en Gmail. Verifica conexion, clave de aplicacion y permisos de la universidad.\n"
        : "No se pudo procesar la cola. Revisa la conexion y las tablas de SGPP.\n");
    exit(4);
}
