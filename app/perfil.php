<?php
declare(strict_types=1);

const TIPOS_FOTO = ['image/jpeg', 'image/png', 'image/webp'];
const LIMITE_FOTO = 2_000_000;

function leerDatosEstudiante(int $usuario): ?array
{
    try {
        $consulta = database()->prepare('SELECT codigo, telefono, semestre_academico, ciclo_academico FROM perfiles_estudiante WHERE usuario_id = ?');
        $consulta->execute([$usuario]);
        return $consulta->fetch() ?: [];
    } catch (PDOException $exception) {
        error_log('SGPP: datos del perfil no disponibles (' . $exception->getCode() . ')');
        return null;
    }
}

function actualizarCorreoPerfil(PDO $pdo, int $usuario, string $correo, string $contrasena): void
{
    $correo = strtolower($correo);
    if (strlen($correo) > 254 || !filter_var($correo, FILTER_VALIDATE_EMAIL) ||
        !str_ends_with($correo, '@undac.edu.pe')) {
        throw new DomainException('Ingresa un correo institucional válido que termine en @undac.edu.pe.');
    }
    $consulta = $pdo->prepare('SELECT correo, contrasena FROM usuarios WHERE id = ? AND activo = 1');
    $consulta->execute([$usuario]);
    $cuenta = $consulta->fetch();
    if (!$cuenta || $contrasena === '' || strlen($contrasena) > 72 || str_contains($contrasena, "\0") ||
        !password_verify($contrasena, $cuenta['contrasena'])) {
        throw new DomainException('La contraseña actual es incorrecta.');
    }
    if ($correo === strtolower($cuenta['correo'])) {
        throw new DomainException('Ese ya es tu correo de acceso.');
    }
    try {
        $actualizar = $pdo->prepare('UPDATE usuarios SET correo = ? WHERE id = ? AND activo = 1 AND correo = ? AND contrasena = ?');
        $actualizar->execute([$correo, $usuario, $cuenta['correo'], $cuenta['contrasena']]);
    } catch (PDOException $exception) {
        if ((string) $exception->getCode() === '23000') {
            throw new DomainException('Ese correo ya está en uso.');
        }
        throw $exception;
    }
    if ($actualizar->rowCount() !== 1) {
        throw new DomainException('Tu cuenta cambió. Vuelve a iniciar sesión e inténtalo de nuevo.');
    }
}

function actualizarNombrePerfil(PDO $pdo, int $usuario, string $nombre): void
{
    if ($nombre === '' || !mb_check_encoding($nombre, 'UTF-8') ||
        mb_strlen($nombre) > 150 || preg_match('/[\x00-\x1F\x7F]/', $nombre)) {
        throw new DomainException('Escribe un nombre válido de hasta 150 caracteres.');
    }
    $consulta = $pdo->prepare("UPDATE usuarios SET nombre = ? WHERE id = ? AND rol = 'estudiante' AND activo = 1");
    $consulta->execute([$nombre, $usuario]);
}

function guardarDatosEstudiante(PDO $pdo, int $usuario, string $nombre, string $codigo, string $telefono, string $semestre, string $ciclo): void
{
    $codigo = strtoupper($codigo);
    $semestre = strtoupper($semestre);
    if ($codigo !== '' && !preg_match('/^[A-Z0-9-]{1,24}$/D', $codigo)) {
        throw new DomainException('El código de estudiante admite hasta 24 letras, números o guiones.');
    }
    if ($telefono !== '' && (!preg_match('/^\+?[0-9 ()-]{7,23}$/D', $telefono) ||
        strlen(preg_replace('/\D/', '', $telefono)) < 7)) {
        throw new DomainException('Ingresa un teléfono válido.');
    }
    if ($semestre !== '' && !preg_match('/^\d{4}-[AB]$/D', $semestre)) {
        throw new DomainException('Escribe el período académico con el formato 2026-A o 2026-B.');
    }
    if ($ciclo !== '' && !preg_match('/^(?:[1-9]|10)$/D', $ciclo)) {
        throw new DomainException('Selecciona un ciclo del 1.º al 10.º.');
    }

    $pdo->beginTransaction();
    try {
        $cuenta = $pdo->prepare("SELECT id FROM usuarios WHERE id = ? AND activo = 1 AND rol = 'estudiante' FOR UPDATE");
        $cuenta->execute([$usuario]);
        if (!$cuenta->fetchColumn()) {
            throw new DomainException('Tu cuenta ya no está disponible para editar.');
        }
        actualizarNombrePerfil($pdo, $usuario, $nombre);
        $perfil = $pdo->prepare('SELECT usuario_id FROM perfiles_estudiante WHERE usuario_id = ?');
        $perfil->execute([$usuario]);
        $consulta = $pdo->prepare($perfil->fetchColumn()
            ? 'UPDATE perfiles_estudiante SET codigo = ?, telefono = ?, semestre_academico = ?, ciclo_academico = ? WHERE usuario_id = ?'
            : 'INSERT INTO perfiles_estudiante (codigo, telefono, semestre_academico, ciclo_academico, usuario_id) VALUES (?, ?, ?, ?, ?)');
        $consulta->execute([$codigo === '' ? null : $codigo, $telefono === '' ? null : $telefono,
            $semestre === '' ? null : $semestre, $ciclo === '' ? null : (int) $ciclo, $usuario]);
        $pdo->commit();
    } catch (Throwable $error) {
        $pdo->rollBack();
        if ($error instanceof PDOException && (string) $error->getCode() === '23000') {
            throw new DomainException('Ese código de estudiante ya está en uso.');
        }
        throw $error;
    }
}

function rutaFotoPerfil(int $usuario): string
{
    return __DIR__ . '/fotos_perfil/' . $usuario . '.img';
}

function guardarFotoPerfil(int $usuario): void
{
    $archivo = $_FILES['foto'] ?? [];
    $temporal = $archivo['tmp_name'] ?? '';
    if (($archivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK ||
        !is_string($temporal) || !is_uploaded_file($temporal) || ($archivo['size'] ?? 0) > LIMITE_FOTO) {
        throw new DomainException('Selecciona una foto JPG, PNG o WebP de hasta 2 MB.');
    }

    $imagen = @getimagesize($temporal);
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($temporal);
    if (!$imagen || ($imagen['mime'] ?? '') !== $mime || !in_array($mime, TIPOS_FOTO, true) ||
        $imagen[0] > 4096 || $imagen[1] > 4096) {
        throw new DomainException('Selecciona una imagen válida de hasta 4096 × 4096 píxeles.');
    }

    $ruta = rutaFotoPerfil($usuario);
    $carpeta = dirname($ruta);
    if (!is_dir($carpeta) && !@mkdir($carpeta, 0700) && !is_dir($carpeta)) {
        throw new DomainException('No se pudo guardar la foto en este momento.');
    }

    $provisional = tempnam($carpeta, 'foto-');
    if ($provisional === false) {
        throw new DomainException('No se pudo guardar la foto en este momento.');
    }
    try {
        if (!move_uploaded_file($temporal, $provisional) || !@rename($provisional, $ruta)) {
            throw new DomainException('No se pudo guardar la foto en este momento.');
        }
    } finally {
        if (is_file($provisional)) {
            unlink($provisional);
        }
    }
}

function mostrarFotoPerfil(int $usuario): never
{
    $contenido = @file_get_contents(rutaFotoPerfil($usuario));
    $mime = $contenido === false ? false : (new finfo(FILEINFO_MIME_TYPE))->buffer($contenido);
    if (!in_array($mime, TIPOS_FOTO, true)) {
        http_response_code(404);
        exit;
    }
    header('Content-Type: ' . $mime);
    header('X-Content-Type-Options: nosniff');
    header('Cross-Origin-Resource-Policy: same-origin');
    echo $contenido;
    exit;
}
