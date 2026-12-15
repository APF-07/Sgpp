<?php
if (!isset($user['id'])) {
    http_response_code(404);
    exit;
}
$partesNombre = preg_split('/\s+/u', trim($user['nombre']), -1, PREG_SPLIT_NO_EMPTY);
$iniciales = '';
foreach (array_slice($partesNombre ?: [], 0, 2) as $parte) {
    $iniciales .= mb_strtoupper(mb_substr($parte, 0, 1));
}
$puedeEditarPerfil = $user['rol'] === 'estudiante';
$tieneFoto = $puedeEditarPerfil && is_file(rutaFotoPerfil((int) $user['id']));
$semestreCabecera = '';
if ($puedeEditarPerfil) {
    $datosCabecera = $datosEstudiante ?? (($datosDisponibles ?? true) ? leerDatosEstudiante((int) $user['id']) : []);
    $ciclosRomanos = [1 => 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X'];
    $semestreCabecera = $ciclosRomanos[(int) ($datosCabecera['ciclo_academico'] ?? 0)] ?? '';
}
?>
<details class="perfil-lateral"<?= $error !== '' && campoFlujo('accion') === 'cambiar_correo' ? ' open' : '' ?>>
    <summary class="perfil-cuenta">
        <span class="perfil-avatar" aria-hidden="true">
            <span><?= e($iniciales ?: 'S') ?></span>
            <?php if ($puedeEditarPerfil): ?>
                <img <?= $tieneFoto ? 'src="?foto=perfil"' : 'hidden' ?> alt="" data-foto-perfil>
            <?php endif; ?>
        </span>
        <span class="perfil-resumen">
            <strong><?= e($user['nombre']) ?></strong>
            <small><?= e(ROLES[$user['rol']]) ?><?= $semestreCabecera !== '' ? ' · ' . e($semestreCabecera) . ' semestre' : '' ?></small>
        </span>
    </summary>
    <div class="perfil-acciones">
    <?php if ($puedeEditarPerfil): ?>
        <a class="perfil-editar-enlace" href="./?vista=perfil">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 5 4 4M4 20l4-.8L20 7l-4-4L4 15z"/></svg>
            Editar perfil
        </a>
    <?php endif; ?>
    <details class="perfil-cambiar-correo"<?= $error !== '' && campoFlujo('accion') === 'cambiar_correo' ? ' open' : '' ?>>
        <summary>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m4 7 8 6 8-6"/></svg>
            Cambiar correo
        </summary>
        <form method="post">
            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
            <p class="perfil-correo-actual"><?= e($user['correo']) ?></p>
            <label for="correo-nuevo">Nuevo correo UNDAC</label>
            <input id="correo-nuevo" name="correo_nuevo" type="email" maxlength="254" placeholder="usuario@undac.edu.pe" required>
            <label for="clave-actual">Contraseña actual</label>
            <input id="clave-actual" name="clave_actual" type="password" autocomplete="current-password" required>
            <div class="director-acciones"><button name="accion" value="cambiar_correo">Guardar correo</button></div>
        </form>
    </details>
    <form method="post" class="perfil-salida">
        <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
        <button name="accion" value="salir">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 17v3H4V4h6v3m3 5h8m-3-3 3 3-3 3"/></svg>
            Cerrar sesión
        </button>
    </form>
    </div>
</details>
