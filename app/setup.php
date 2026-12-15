<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/database.php';

if ($argc !== 1 && ($argc !== 4 || !isset(ROLES[$argv[1]]) ||
    !filter_var($argv[2], FILTER_VALIDATE_EMAIL) || strlen($argv[2]) > 254 ||
    trim($argv[3]) === '' || mb_strlen($argv[3]) > 150)) {
    $roles = implode('|', array_keys(ROLES));
    fwrite(STDERR, "Uso: php app/setup.php [{$roles} correo \"Nombre completo\"]\n");
    exit(1);
}

try {
    $pdo = database();
    $schema = file_get_contents(__DIR__ . '/schema.sql');
    if ($schema === false) {
        fwrite(STDERR, "No se pudo leer app/schema.sql.\n");
        exit(1);
    }
    $pdo->exec($schema);
    echo "Tabla de usuarios preparada.\n";

    if ($argc === 4) {
        echo "Contraseña (mínimo 12 caracteres, máximo 72 bytes): ";
        $password = rtrim((string) fgets(STDIN), "\r\n");
        if (mb_strlen($password) < 12 || strlen($password) > 72 || str_contains($password, "\0")) {
            fwrite(STDERR, "La contraseña debe tener al menos 12 caracteres y como máximo 72 bytes.\n");
            exit(1);
        }

        $insert = $pdo->prepare('INSERT INTO usuarios (nombre, correo, contrasena, rol) VALUES (?, ?, ?, ?)');
        $insert->execute([trim($argv[3]), strtolower($argv[2]), password_hash($password, PASSWORD_DEFAULT), $argv[1]]);
        echo "Cuenta creada para {$argv[2]}.\n";
    }
} catch (PDOException $exception) {
    $message = $exception->getCode() === '23000'
        ? 'Ya existe una cuenta con ese correo.'
        : 'No se pudo preparar SGPP. Revisa MySQL y la configuración de conexión.';
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}
