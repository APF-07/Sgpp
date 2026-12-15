<?php
declare(strict_types=1);

require __DIR__ . '/app/database.php';
require __DIR__ . '/app/acceso.php';
require __DIR__ . '/app/gestion.php';
require __DIR__ . '/app/flujo.php';
require __DIR__ . '/app/planes.php';
require __DIR__ . '/app/asistencia.php';
require __DIR__ . '/app/notificaciones.php';
require __DIR__ . '/app/correo.php';
require __DIR__ . '/app/tramites.php';
require __DIR__ . '/app/pago_certificado.php';
require __DIR__ . '/app/perfil.php';

ini_set('session.use_strict_mode', '1');
session_set_cookie_params([
    'httponly' => true,
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'samesite' => 'Lax',
]);
session_start();
header('Cache-Control: no-store');
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirectHome(): never
{
    header('Location: ./', true, 303);
    exit;
}

$error = '';
$rememberedEmail = $_COOKIE['sgpp_correo'] ?? '';
$remember = is_string($rememberedEmail) && strlen($rememberedEmail) <= 254
    && filter_var($rememberedEmail, FILTER_VALIDATE_EMAIL);
$email = $remember ? $rememberedEmail : '';
$user = null;

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $token = $_POST['csrf'] ?? null;
        if (!is_string($token) || !hash_equals($_SESSION['csrf'], $token)) {
            http_response_code(400);
            $error = 'La solicitud ha caducado. Vuelve a intentarlo.';
        } elseif (($_POST['accion'] ?? '') === 'salir') {
            $_SESSION = [];
            setcookie(session_name(), '', [
                ...array_diff_key(session_get_cookie_params(), ['lifetime' => true]),
                'expires' => time() - 3600,
            ]);
            session_destroy();
            redirectHome();
        } elseif (($_POST['accion'] ?? '') === 'ingresar' && !isset($_SESSION['usuario'])) {
            $email = is_string($_POST['correo'] ?? null) ? trim($_POST['correo']) : '';
            $remember = ($_POST['recordarme'] ?? '') === '1';
            $password = is_string($_POST['contrasena'] ?? null) ? $_POST['contrasena'] : '';
            $error = 'Correo o contraseña incorrectos.';

            if (strlen($email) <= 254 && filter_var($email, FILTER_VALIDATE_EMAIL) &&
                $password !== '' && strlen($password) <= 72 && !str_contains($password, "\0")) {
                $account = verificarAcceso($email, $password);
                if ($account) {
                    if ($remember || isset($_COOKIE['sgpp_correo'])) {
                        setcookie('sgpp_correo', $remember ? $email : '', [
                            'expires' => $remember ? time() + 30 * 86400 : time() - 3600,
                            'secure' => session_get_cookie_params()['secure'],
                            'httponly' => true,
                            'samesite' => 'Lax',
                        ]);
                    }
                    session_regenerate_id(true);
                    $_SESSION['usuario'] = (int) $account['id'];
                    $_SESSION['credencial'] = hash('sha256', $account['contrasena']);
                    $_SESSION['csrf'] = bin2hex(random_bytes(32));
                    redirectHome();
                }
            }
        }
    }

    if (isset($_SESSION['usuario'])) {
        $query = database()->prepare('SELECT id, nombre, correo, rol, contrasena FROM usuarios WHERE id = ? AND activo = 1');
        $query->execute([$_SESSION['usuario']]);
        $user = $query->fetch() ?: null;
        if ($user === null || !hash_equals(hash('sha256', $user['contrasena']), $_SESSION['credencial'] ?? '')) {
            $user = null;
            unset($_SESSION['usuario'], $_SESSION['credencial']);
            session_regenerate_id(true);
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
        }
    }
    if (isset($_GET['avisos'])) {
        header('Content-Type: application/json; charset=utf-8');
        if (!$user || $error!=='' || (isset($_GET['cuenta']) && $_GET['cuenta']!==(string)$user['id'])) {
            http_response_code($user ? 403 : 401);
            exit('{"error":"Actualiza la página para consultar tus avisos."}');
        }
        try {
            $db=database();
            if ($_SERVER['REQUEST_METHOD']==='POST') {
                if (campoFlujo('accion')==='cola_correo') {
                    session_write_close();
                    if (correoPendiente($db)) procesarCorreos($db);
                    exit('{"ok":true}');
                }
                if (!in_array(campoFlujo('accion'),['leer_aviso','leer_todos'],true)) {
                    throw new DomainException('Acción no disponible.');
                }
                leerAvisos($db,(int)$user['id']);
            }
            echo json_encode(bandejaAvisos($db,(int)$user['id']),JSON_INVALID_UTF8_SUBSTITUTE);
        } catch (DomainException $exception) {
            http_response_code(422);
            echo json_encode(['error'=>$exception->getMessage()]);
        } catch (PDOException $exception) {
            error_log('SGPP avisos '.$exception->getCode());
            http_response_code(503);
            echo '{"error":"No se pudo consultar la bandeja."}';
        }
        exit;
    }
    if ($user && $_SERVER['REQUEST_METHOD'] === 'POST' && $error === '' && campoFlujo('accion') !== 'ingresar') {
        if (campoFlujo('accion') === 'cambiar_correo') {
            $claveActual = is_string($_POST['clave_actual'] ?? null) ? $_POST['clave_actual'] : '';
            actualizarCorreoPerfil(database(), (int) $user['id'], campoFlujo('correo_nuevo'), $claveActual);
            if (is_string($rememberedEmail) && strcasecmp($rememberedEmail, $user['correo']) === 0) {
                setcookie('sgpp_correo', '', [
                    'expires' => time() - 3600,
                    'secure' => session_get_cookie_params()['secure'],
                    'httponly' => true,
                    'samesite' => 'Lax',
                ]);
            }
            $_SESSION['mensaje'] = 'Correo actualizado. Usa el nuevo correo la próxima vez que ingreses.';
            redirectHome();
        }
        if (in_array(campoFlujo('accion'), ['foto_perfil', 'editar_perfil'], true)) {
            if ($user['rol'] !== 'estudiante') {
                http_response_code(403);
                throw new DomainException('Solo los estudiantes pueden editar su perfil.');
            }
            if (campoFlujo('accion') === 'foto_perfil') {
                guardarFotoPerfil((int) $user['id']);
                $_SESSION['mensaje'] = 'Foto de perfil actualizada.';
            } elseif (isset($_POST['codigo'], $_POST['telefono'], $_POST['semestre_academico'])) {
                guardarDatosEstudiante(database(), (int) $user['id'], campoFlujo('nombre'),
                    campoFlujo('codigo'), campoFlujo('telefono'), campoFlujo('semestre_academico'), campoFlujo('ciclo_academico'));
                $_SESSION['mensaje'] = 'Datos de perfil actualizados.';
            } else {
                actualizarNombrePerfil(database(), (int) $user['id'], campoFlujo('nombre'));
                $_SESSION['mensaje'] = 'Nombre de perfil actualizado.';
            }
            header('Location: ./?vista=perfil', true, 303);
            exit;
        }
        if (campoFlujo('accion') === 'gestion') {
            $_SESSION['mensaje'] = procesarGestion(database(), $user);
            header('Location: ./?gestion=' . moduloJefe($user), true, 303);
            exit;
        }
        procesarFlujo($user);
        if (in_array(campoFlujo('accion'), ACCIONES_ASISTENCIA[$user['rol']]??[], true)) {
            $_SESSION['mensaje'] = match(campoFlujo('accion')) {
                'entrada'=>'Entrada marcada.',
                'jornada','salida'=>'Registro enviado al supervisor.',
                'aprobar_dia'=>'Registro aprobado.',
                'observar_dia'=>'Observación enviada al estudiante.',
                'ficha'=>'Ficha de registro guardada.',
                'guardar_guia'=>'Avance del informe guardado.',
                'evaluacion_empresa'=>'Evaluación de la empresa guardada.',
                'visita'=>'Visita guardada en el Anexo 03.'
            };
            $destino = './?vista=asistencia&practica='.(int)campoFlujo('practica');
            if (is_string($_GET['mes']??null) && preg_match('/^\d{4}-\d{2}$/D',$_GET['mes'])) $destino.='&mes='.$_GET['mes'];
            $seccion=['ficha'=>1,'visita'=>3,'guardar_guia'=>4,'evaluacion_empresa'=>5][campoFlujo('accion')]??0;
            if ($seccion) $destino.='&seccion='.$seccion;
            if ($seccion===3 && fechaFlujo(campoFlujo('fecha'))) {
                $destino=preg_replace('/&mes=[0-9-]+/','',$destino).'&mes='.substr(campoFlujo('fecha'),0,7);
            }
            header('Location: '.$destino, true, 303);
            exit;
        }
        $_SESSION['mensaje'] = match (campoFlujo('accion')) {
            'enviar_plan' => 'Plan enviado al supervisor.',
            'aprobar_plan' => 'Plan de trabajo aprobado.',
            'observar_plan' => 'Observaciones enviadas al estudiante.',
            'tramite' => 'Trámite actualizado correctamente.',
            'asignar' => 'Práctica asignada correctamente.',
            'registrar_horas' => 'Horas registradas.',
            'enviar_informe' => 'Informe enviado al supervisor.',
            'registrar_pago' => 'Comprobante del certificado guardado.',
            'enviar_avance' => 'Avance enviado al supervisor.',
            'aceptar_avance' => 'Avance aceptado.',
            'observar_avance' => 'Avance devuelto con observaciones.',
            'observar' => 'Informe devuelto al estudiante.',
            'aprobar_asesor' => 'Informe aprobado y enviado a Jefatura.',
            'remitir_expediente' => 'Expediente remitido a Dirección.',
            'expedir_certificado' => 'Certificado expedido.',
        };
        if (in_array(campoFlujo('accion'), ACCIONES_PLAN, true)) {
            header('Location: ./#planes', true, 303);
            exit;
        }
        if (campoFlujo('accion') === 'tramite') {
            header('Location: ./#tramites', true, 303);
            exit;
        }
        redirectHome();
    }
    if ($user && $_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['pago_certificado'])) {
        descargarPagoCertificado(database(), $user, $_GET['pago_certificado']);
    }
    if ($user && $_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['plan_pdf'])) {
        descargarPlan(database(), $user, $_GET['plan_pdf']);
    }
    if ($user && $_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['gestion'])) {
        moduloJefe($user);
        if (isset($_GET['pdf'])) descargarConvenio(database(), $user);
    }
    if ($user && $_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['tramite'])) {
        documentoTramite(database(), $user);
    }
    if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['foto'] ?? '') === 'perfil') {
        if (($user['rol'] ?? null) !== 'estudiante') {
            http_response_code(404);
            exit;
        }
        mostrarFotoPerfil((int) $user['id']);
    }
    if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['documento'] ?? '') === 'reglamento') {
        $reglamento = __DIR__ . '/app/reglamento-practicas.pdf';
        if (($user['rol'] ?? null) !== 'estudiante' || !is_readable($reglamento)) {
            http_response_code(404);
            exit('Reglamento no disponible.');
        }
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="reglamento-practicas.pdf"');
        header('X-Content-Type-Options: nosniff');
        readfile($reglamento);
        exit;
    }
    $descarga = $_GET['informe'] ?? null;
    if ($_SERVER['REQUEST_METHOD'] === 'GET' && $user && is_string($descarga) && ctype_digit($descarga)) {
        $adjunto = $_GET['adjunto'] ?? null;
        if ($adjunto !== null && !in_array($adjunto, ['ficha_control', 'certificacion_empresa'], true)) {
            http_response_code(404);
            exit;
        }
        descargarInforme($user, $descarga, $adjunto);
    }
    $certificado = $_GET['certificado'] ?? null;
    if ($_SERVER['REQUEST_METHOD'] === 'GET' && $user && is_string($certificado) && ctype_digit($certificado)) {
        require __DIR__ . '/app/certificado.php';
        exit;
    }
} catch (DomainException $exception) {
    if (http_response_code() < 400) {
        http_response_code(422);
    }
    $error = $exception->getMessage();
} catch (PDOException $exception) {
    error_log('SGPP: error de base de datos (' . $exception->getCode() . ')');
    http_response_code(503);
    $error = 'El servicio de acceso no está disponible en este momento. Inténtalo de nuevo más tarde.';
}

$mensaje = $_SESSION['mensaje'] ?? '';
unset($_SESSION['mensaje']);

if ($user && ($_GET['vista']??'')==='asistencia') {
    if (!in_array($user['rol'],['estudiante','supervisor','jefe'],true)) {
        http_response_code(403);
        exit('Acceso no disponible.');
    }
    require __DIR__.'/app/asistencia_pagina.php';
    exit;
}
if (($user['rol'] ?? null) === 'director') {
    require __DIR__ . '/app/director.php';
    exit;
}
if (isset($user['rol'])) {
    if ($user['rol'] === 'estudiante' && ($_GET['vista'] ?? '') === 'perfil') {
        require __DIR__ . '/app/perfil_estudiante.php';
        exit;
    }
    require __DIR__ . '/app/dashboard.php';
    exit;
}
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $user ? 'Mi sesión' : 'Iniciar sesión' ?> | SGPP</title>
    <link rel="stylesheet" href="assets/acceso.css?v=1">
    <script src="assets/tema.js"></script>
    <script src="assets/login.js?v=5" defer></script>
</head>
<body>
<main class="layout">
    <?php require __DIR__.'/app/portada.php'; ?>
            <?php if ($user): ?>
                <p class="rol"><?= e(ROLES[$user['rol']]) ?></p>
                <h1 id="titulo-acceso">Hola, <?= e($user['nombre']) ?></h1>
                <p class="intro">Tu sesión está activa.</p>
            <?php else: ?>
                <h1 id="titulo-acceso">Iniciar sesión</h1>
                <p class="intro">Ingresa con tu correo institucional.</p>
            <?php endif; ?>
            <?php if ($error !== ''): ?>
                <p class="error" role="alert"><?= e($error) ?></p>
            <?php endif; ?>
            <form method="post">
                <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                <?php if ($user): ?>
                    <button class="principal" name="accion" value="salir">Cerrar sesión</button>
                <?php else: ?>
                    <label for="correo">Correo institucional</label>
                    <input id="correo" name="correo" type="email" autocomplete="username" maxlength="254" placeholder="usuario@undac.edu.pe" value="<?= e($email) ?>" required>
                    <label for="contrasena">Contraseña</label>
                    <input id="contrasena" name="contrasena" type="password" autocomplete="current-password" placeholder="••••••••" required>
                    <div class="opciones-acceso">
                        <label class="recordarme" title="Recordar mi correo en este navegador">
                            <input type="checkbox" name="recordarme" value="1" aria-label="Recordarme el correo en este navegador" <?= $remember ? 'checked' : '' ?>>
                            Recordarme
                        </label>
                        <a class="recuperar-enlace" href="recuperar.php">¿Olvidaste tu contraseña?</a>
                    </div>
                    <button class="principal boton-ingresar" name="accion" value="ingresar">Iniciar sesión</button>
                <?php endif; ?>
            </form>
        </div>
        <footer class="universidad">Universidad Nacional Daniel Alcides Carrión <span>• © <?= date('Y') ?></span></footer>
    </section>
</main>
</body>
</html>
