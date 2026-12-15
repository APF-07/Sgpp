<?php
if (!isset($user['id']) || $user['rol'] !== 'estudiante') {
    http_response_code(404);
    exit;
}
$datosEstudiante = leerDatosEstudiante((int) $user['id']);
$datosDisponibles = $datosEstudiante !== null;
$periodoAcademico = preg_replace(['/-II$/D', '/-I$/D'], ['-B', '-A'], $datosEstudiante['semestre_academico'] ?? '');
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Mi perfil | SGPP</title>
    <link rel="stylesheet" href="assets/styles.css?v=8">
    <link rel="stylesheet" href="assets/director.css?v=14">
    <link rel="stylesheet" href="assets/estudiante.css?v=8">
    <link rel="stylesheet" href="assets/panel.css?v=1">
    <link rel="stylesheet" href="assets/notificaciones.css?v=1">
    <script src="assets/tema.js"></script>
    <script src="assets/panel.js?v=11" defer></script>
</head>
<body class="director">
<?php require __DIR__ . '/barra_panel.php'; ?>
<main class="director-contenido perfil-pagina">
    <?php if ($error !== ''): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif; ?>
    <?php if ($mensaje !== ''): ?><p class="director-exito" role="status"><?= e($mensaje) ?></p><?php endif; ?>
<section class="estudiante-perfil" id="mi-perfil" aria-labelledby="titulo-mi-perfil">
    <header class="estudiante-perfil-cabecera">
        <div class="perfil-titulo">
            <img src="assets/undac.png" alt="Escudo de la UNDAC" width="64" height="64">
            <div>
            <h1 id="titulo-mi-perfil">Mi perfil</h1>
            <p>Universidad Nacional Daniel Alcides Carrión</p>
            </div>
        </div>
        <a class="perfil-volver" href="./">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m10 6-6 6 6 6m-6-6h16"/></svg>
            Volver a Mis prácticas
        </a>
    </header>
    <div class="estudiante-perfil-contenido">
        <form method="post" action="./?vista=perfil" enctype="multipart/form-data" class="estudiante-perfil-foto">
            <div class="perfil-avatar" aria-hidden="true">
                <span><?= e($iniciales ?: 'S') ?></span>
                <img <?= $tieneFoto ? 'src="?foto=perfil"' : 'hidden' ?> alt="" data-foto-perfil>
            </div>
            <h2><?= e($user['nombre']) ?></h2>
            <p class="perfil-rol">Estudiante</p>
            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
            <div class="perfil-carga">
                <label for="archivo-perfil">
                    <?= $tieneFoto ? 'Elegir otra foto' : 'Elegir foto' ?>
                    <input id="archivo-perfil" name="foto" type="file" accept="image/jpeg,image/png,image/webp" aria-describedby="formato-foto" required data-archivo-perfil>
                </label>
                <p data-nombre-foto role="status" hidden></p>
                <p id="formato-foto">JPG, PNG o WebP · Hasta 2 MB</p>
            </div>
            <div class="director-acciones"><button name="accion" value="foto_perfil">Guardar foto</button></div>
        </form>
        <form method="post" action="./?vista=perfil" class="estudiante-perfil-datos">
            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
            <h2>Datos personales</h2>
            <div class="perfil-fila-academica">
                <div>
                    <label for="nombre-perfil">Nombre completo</label>
                    <input id="nombre-perfil" name="nombre" autocomplete="name" maxlength="150" value="<?= e($user['nombre']) ?>" required>
                </div>
            <?php if ($datosDisponibles): ?>
                <div>
                <label for="telefono-perfil">Teléfono de contacto (opcional)</label>
                <input id="telefono-perfil" name="telefono" type="tel" autocomplete="tel" maxlength="24" value="<?= e($datosEstudiante['telefono'] ?? '') ?>">
                </div>
            <?php endif; ?>
            </div>
            <p class="perfil-correo-ficha"><strong>Correo de acceso</strong><br><?= e($user['correo']) ?></p>
            <?php if ($datosDisponibles): ?>
                <div class="perfil-datos-academicos">
                    <h2>Datos académicos</h2>
                    <div class="perfil-fila-academica perfil-fila-triple">
                    <div>
                        <label for="codigo-perfil">Código de estudiante</label>
                        <input id="codigo-perfil" name="codigo" maxlength="24" value="<?= e($datosEstudiante['codigo'] ?? '') ?>">
                    </div>
                    <div>
                    <label for="ciclo-academico">Ciclo que cursas</label>
                    <select id="ciclo-academico" name="ciclo_academico">
                        <option value="">Seleccionar ciclo</option>
                        <?php for ($ciclo = 1; $ciclo <= 10; $ciclo++): ?>
                            <option value="<?= $ciclo ?>" <?= (int) ($datosEstudiante['ciclo_academico'] ?? 0) === $ciclo ? 'selected' : '' ?>>
                                <?= $ciclo ?>.º ciclo (<?= $ciclo % 2 === 0 ? 'par' : 'impar' ?>)
                            </option>
                        <?php endfor; ?>
                    </select>
                    </div>
                    <div>
                    <label for="semestre-academico">Período académico</label>
                    <input id="semestre-academico" name="semestre_academico" maxlength="6" placeholder="2026-B"
                        pattern="[0-9]{4}-[AaBb]" value="<?= e($periodoAcademico) ?>"
                        data-anio-actual="<?= (new DateTimeImmutable('now', new DateTimeZone('America/Lima')))->format('Y') ?>">
                    </div>
                    </div>
                </div>
            <?php else: ?>
                <p>Los campos académicos están pendientes de habilitación.</p>
            <?php endif; ?>
            <div class="director-acciones"><button name="accion" value="editar_perfil"><?= $datosDisponibles ? 'Guardar datos' : 'Guardar nombre' ?></button></div>
        </form>
    </div>
</section>
</main>
</body>
</html>
