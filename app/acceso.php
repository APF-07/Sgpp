<?php
declare(strict_types=1);

// Limita los intentos en este servidor, incluso si se cambia de sesión.
function verificarAcceso(string $correo, string $clave): ?array
{
    $ip = hash('sha256', $_SERVER['REMOTE_ADDR'] ?? 'local');
    $cuenta = hash('sha256', $ip . strtolower($correo));
    $ruta = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR
        . 'sgpp-intentos-' . substr($ip, 0, 2) . '.json';
    $archivo = @fopen($ruta, 'c+');
    if (!$archivo || !flock($archivo, LOCK_EX)) {
        http_response_code(503);
        throw new DomainException('Acceso temporalmente no disponible. Inténtalo más tarde.');
    }
    try {
        $ahora = time();
        $registro = json_decode(stream_get_contents($archivo), true) ?: [];
        $registro = array_filter($registro, fn($item) => $item['hasta'] > $ahora);
        foreach ([$ip => 40, $cuenta => 5] as $key => $limite) {
            if (($registro[$key]['fallos'] ?? 0) >= $limite) {
                $segundos = $registro[$key]['hasta'] - $ahora;
                http_response_code(429);
                header('Retry-After: ' . $segundos);
                throw new DomainException('Demasiados intentos. Vuelve a intentarlo en ' . ceil($segundos / 60) . ' min.');
            }
        }
        $query = database()->prepare('SELECT id, contrasena FROM usuarios WHERE correo = ? AND activo = 1');
        $query->execute([strtolower($correo)]);
        $usuario = $query->fetch();
        $hash = $usuario['contrasena'] ?? '$2y$12$Rjhdty1.4BvpI2Q77myrDOzphy9dDN7YsAR6zmFrny1U2TjnyUod6';
        if (password_verify($clave, $hash) && $usuario) {
            unset($registro[$cuenta]);
        } else {
            $usuario = null;
            foreach ([$ip, $cuenta] as $key) {
                $registro[$key] ??= ['hasta' => $ahora + 300, 'fallos' => 0];
                $registro[$key]['fallos']++;
            }
        }
        $datos = json_encode($registro, JSON_THROW_ON_ERROR);
        rewind($archivo);
        if (!ftruncate($archivo, 0) || fwrite($archivo, $datos) !== strlen($datos) || !fflush($archivo)) {
            http_response_code(503);
            throw new DomainException('No se pudo verificar el acceso. Inténtalo más tarde.');
        }
        return $usuario;
    } finally {
        flock($archivo, LOCK_UN);
        fclose($archivo);
    }
}
