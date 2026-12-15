<?php
if (!isset($practica, $rol, $user['id'])) {
    http_response_code(404);
    exit;
}
$revision = $practica['estado_informe'];
$etapasInforme = [
    'en_supervision' => 'En revisión por el supervisor',
    'en_jefatura' => 'Pendiente de remisión por Jefatura',
    'observado' => 'Devuelto para corrección',
    'aprobado' => 'Informe final aprobado',
];
?>
<?php if ((int) ($practica['jornadas_cortas'] ?? 0) > 0): ?>
    <p class="flujo-observacion">Jornadas registradas por debajo de 5 horas: <?= (int) $practica['jornadas_cortas'] ?>.</p>
<?php endif; ?>
<?php if (isset($etapasInforme[$revision]) && ($rol !== 'estudiante' || $practica['version_id'] !== null)): ?>
    <p class="flujo-estado"><?= e($etapasInforme[$revision]) ?>
        <?php if ($practica['version_id'] !== null && ($rol !== 'jefe' || in_array($revision, ['en_jefatura', 'aprobado'], true))): ?>
            · <a href="?informe=<?= (int) $practica['version_id'] ?>">Descargar PDF</a>
            · <a href="?informe=<?= (int) $practica['version_id'] ?>&amp;adjunto=ficha_control">Ficha de control</a>
            · <a href="?informe=<?= (int) $practica['version_id'] ?>&amp;adjunto=certificacion_empresa">Certificación de la empresa</a>
        <?php endif; ?>
    </p>
<?php endif; ?>
<?php if ($revision === 'observado' && $practica['observacion'] !== null): ?>
    <p class="flujo-observacion"><strong>Observación:</strong> <?= e($practica['observacion']) ?></p>
<?php endif; ?>
<?php if (in_array($rol,['estudiante','jefe'],true) && in_array($revision,['en_jefatura','aprobado'],true)
    && $practica['aprobado_por_asesor'] && (!$practica['certificado_id'] || $practica['version_pago'])): ?>
    <div class="pago-certificado" id="pago-<?= (int)$practica['id'] ?>">
        <h4>Pago del certificado</h4>
        <?php if (!$pagosDisponibles): ?>
            <p>El registro de comprobantes está pendiente de activación.</p>
        <?php else: ?>
            <?php if ($practica['version_pago']): ?>
                <p>Comprobante registrado. <a href="?pago_certificado=<?= (int)$practica['id'] ?>">Ver PDF</a></p>
            <?php elseif ($rol === 'estudiante'): ?>
                <p>Tu supervisor aprobó el informe final y lo envió a Jefatura. Realiza el pago del certificado y adjunta el comprobante.</p>
            <?php else: ?>
                <p>El estudiante tiene pendiente adjuntar su comprobante.</p>
            <?php endif; ?>
            <?php if ($rol === 'estudiante' && !$practica['certificado_id'] && (!$practica['version_pago'] || $revision === 'en_jefatura')): ?>
                <form class="flujo-form" method="post" enctype="multipart/form-data">
                    <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                    <input type="hidden" name="practica" value="<?= (int)$practica['id'] ?>">
                    <input type="hidden" name="version_pago" value="<?= (int)$practica['version_pago'] ?>">
                    <label><?= $practica['version_pago'] ? 'Reemplazar comprobante' : 'Comprobante del certificado' ?> · PDF hasta 2 MB
                        <input type="file" name="comprobante_certificado" accept="application/pdf,.pdf" required>
                    </label>
                    <div class="director-acciones"><button name="accion" value="registrar_pago">Guardar comprobante</button></div>
                </form>
            <?php endif; ?>
        <?php endif; ?>
    </div>
<?php endif; ?>
<?php if ($rol === 'estudiante' && !empty($practica['certificado_id'])): ?>
    <p class="flujo-estado"><a href="?certificado=<?= (int) $practica['id'] ?>">Ver certificado expedido</a></p>
<?php endif; ?>
<?php if ($rol === 'estudiante' && $practica['estado'] === 'en_practicas'): ?>
    <?php if ($conAsistencia): ?>
        <div class="director-acciones"><a href="?vista=asistencia&amp;practica=<?= (int)$practica['id'] ?>">Registrar asistencia y completar anexos</a></div>
    <?php else: ?>
    <details class="flujo-accion<?= empty($puedeEnviar) ? ' flujo-principal' : '' ?>">
        <summary>Registrar horas</summary>
        <form class="director-filtros flujo-form" method="post">
            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
            <input type="hidden" name="practica" value="<?= (int) $practica['id'] ?>">
            <label>Fecha<input name="fecha" type="date" required></label>
            <label>Horas<input name="horas" type="number" min="0.01" max="24" step="0.01" required></label>
            <label>Actividad<input name="actividad" maxlength="255" required></label>
            <div class="director-acciones"><button name="accion" value="registrar_horas">Guardar horas</button></div>
        </form>
    </details>
    <?php endif; ?>
    <?php $vence = plazoEstudiante($practica); ?>
    <?php if ($vence && $vence < relojLima()->format('Y-m-d')): ?>
        <p class="flujo-observacion" id="final-<?= (int)$practica['id'] ?>">El plazo del informe final venció el <?= date('d/m/Y', strtotime($vence)) ?>. Comunícate con Jefatura.</p>
    <?php elseif (!empty($puedeEnviar)): ?>
        <details class="flujo-accion flujo-principal" id="final-<?= (int)$practica['id'] ?>">
            <summary><?= $revision === 'observado' ? 'Enviar informe corregido' : 'Enviar informe final' ?></summary>
            <p>Presenta el informe final dentro de los 30 días siguientes al término. Si fue observado, tienes 15 días para corregirlo.</p>
            <form class="flujo-form" method="post" enctype="multipart/form-data">
                <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                <input type="hidden" name="practica" value="<?= (int) $practica['id'] ?>">
                <label>Informe PDF (hasta 2 MB)<input name="informe" type="file" accept="application/pdf,.pdf" required></label>
                <label>Ficha de control visada (PDF, hasta 2 MB)<input name="ficha_control" type="file" accept="application/pdf,.pdf" required></label>
                <label>Certificación de la empresa (PDF, hasta 2 MB)<input name="certificacion_empresa" type="file" accept="application/pdf,.pdf" required></label>
                <div class="director-acciones"><button name="accion" value="enviar_informe">Enviar al supervisor</button></div>
            </form>
        </details>
    <?php elseif ($practica['supervisor'] !== null): ?>
        <p class="flujo-estado" id="final-<?= (int)$practica['id'] ?>">Podrás enviar el informe desde la fecha de término y cuando cumplas la meta de horas, si está definida.</p>
    <?php endif; ?>
<?php elseif (($rol === 'supervisor' && $revision === 'en_supervision') || ($rol === 'jefe' && $revision === 'en_jefatura')): ?>
    <details class="flujo-accion" id="final-<?= (int)$practica['id'] ?>">
        <summary>Revisar informe final</summary>
        <?php if ($rol === 'supervisor' && !empty($practica['subida_en'])): ?>
            <p>Fecha límite de revisión: <?= e(date('d/m/Y', strtotime(limiteInforme($practica['subida_en'], 15)))) ?>.</p>
        <?php endif; ?>
        <form class="flujo-form" method="post">
            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
            <input type="hidden" name="practica" value="<?= (int) $practica['id'] ?>">
            <input type="hidden" name="version" value="<?= (int) $practica['version_id'] ?>">
            <label>Comentario (obligatorio para devolver)
                <textarea name="comentario" maxlength="2000" rows="3"></textarea>
            </label>
            <div class="director-acciones">
                <button name="accion" value="observar">Devolver con observaciones</button>
                <?php if ($rol === 'supervisor'): ?>
                    <button name="accion" value="aprobar_asesor">Aprobar informe</button>
                <?php else: ?>
                    <input type="hidden" name="version_pago" value="<?= (int)$practica['version_pago'] ?>">
                    <button name="accion" value="remitir_expediente" <?= $practica['version_pago'] ? '' : 'disabled' ?>>Remitir expediente</button>
                <?php endif; ?>
            </div>
        </form>
    </details>
<?php endif; ?>
