<?php
if (!isset($practica['id'], $user['id'], $rol) || !in_array($rol, ['estudiante', 'supervisor'], true)) {
    http_response_code(404);
    exit;
}
$esEstudiante = $rol === 'estudiante';
$etiquetasAvance = ['en_supervision' => 'En revisión', 'observado' => 'Requiere corrección', 'aprobado' => 'Aceptado'];
$inicioAvance = $practica['fecha_inicio'];
$hoyAvance = (new DateTimeImmutable('today', new DateTimeZone('America/Lima')))->format('Y-m-d');
$puedeSubirAvance = $esEstudiante && $practica['estado'] === 'en_practicas' &&
    $practica['supervisor_id'] !== null && $inicioAvance !== null && $inicioAvance <= $hoyAvance;
?>
<div class="avances-practica">
    <h4>Avances mensuales</h4>
    <?php if (!$avancesDisponibles): ?>
        <p class="flujo-estado">Los avances mensuales aún no están disponibles. Si acabas de actualizar el sistema, verifica que se haya importado informes_mensuales.sql en la base sgpp.</p>
    <?php else: ?>
    <?php if ($esEstudiante && !$puedeSubirAvance && $practica['estado'] === 'en_practicas'): ?>
        <p class="flujo-estado">Podrás enviar avances cuando la práctica haya iniciado y tengas un supervisor asignado.</p>
    <?php endif; ?>
    <div class="avances-lista">
        <?php foreach ([1, 2] as $mesAvance): ?>
            <?php
            $avance = $avancesPorPractica[$practica['id']][$mesAvance] ?? null;
            $estadoAvance = $avance['estado'] ?? '';
            ?>
            <div class="avance-mes" id="avance-<?= (int)$practica['id'] ?>-<?= $mesAvance ?>">
                <strong>Mes <?= $mesAvance ?></strong>
                <p><?= e($etiquetasAvance[$estadoAvance] ?? 'Pendiente de envío') ?></p>
                <?php if (isset($avance['version_id'])): ?>
                    <a href="?informe=<?= (int) $avance['version_id'] ?>">Descargar PDF</a>
                <?php endif; ?>
                <?php if (!empty($avance['comentario'])): ?>
                    <p><?= e($avance['comentario']) ?></p>
                <?php endif; ?>
                <?php if ($puedeSubirAvance && ($avance === null || $estadoAvance === 'observado')): ?>
                    <details class="flujo-accion">
                        <summary><?= $avance ? 'Enviar corrección' : 'Enviar avance' ?></summary>
                        <form class="flujo-form" method="post" enctype="multipart/form-data">
                            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                            <input type="hidden" name="practica" value="<?= (int) $practica['id'] ?>">
                            <input type="hidden" name="mes" value="<?= $mesAvance ?>">
                            <label>PDF del mes <?= $mesAvance ?> (hasta 2 MB)<input type="file" name="informe" accept="application/pdf,.pdf" required></label>
                            <div class="director-acciones"><button name="accion" value="enviar_avance">Enviar al supervisor</button></div>
                        </form>
                    </details>
                <?php elseif (!$esEstudiante && $estadoAvance === 'en_supervision' && isset($avance['version_id'])): ?>
                    <details class="flujo-accion">
                        <summary>Revisar avance</summary>
                        <form class="flujo-form" method="post">
                            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                            <input type="hidden" name="practica" value="<?= (int) $practica['id'] ?>">
                            <input type="hidden" name="informe_id" value="<?= (int) $avance['id'] ?>">
                            <input type="hidden" name="version" value="<?= (int) $avance['version_id'] ?>">
                            <label>Comentario (obligatorio para devolver)<textarea name="comentario" rows="2" maxlength="2000"></textarea></label>
                            <div class="director-acciones">
                                <button name="accion" value="aceptar_avance">Aceptar</button>
                                <button name="accion" value="observar_avance">Devolver</button>
                            </div>
                        </form>
                    </details>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>
