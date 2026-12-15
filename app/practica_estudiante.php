<?php
if (!isset($practica, $user['id']) || $user['rol'] !== 'estudiante') {
    http_response_code(404);
    exit;
}
$registradas = (float) $practica['horas_registradas'];
$metaHoras = (float) $practica['horas_requeridas'];
$numeroHoras = static fn (float $horas): string => number_format($horas, $horas === floor($horas) ? 0 : 2, ',', ' ');
$puedeEnviar = puedeEnviarInforme($practica);
$etapaActual = match ($practica['estado_informe']) {
    'en_supervision' => 1,
    'en_jefatura' => 2,
    'aprobado' => 3,
    default => 0,
};
$observado = $practica['estado_informe'] === 'observado';
$etapas = [$observado ? 'Corrección' : 'Envío del informe', 'Revisión del supervisor', 'Revisión de Jefatura', 'Aprobación final'];
?>
<li class="estudiante-practica" id="practica-<?= (int)$practica['id'] ?>">
    <div class="estudiante-encabezado">
        <div>
            <p>Semestre <?= e($practica['semestre']) ?></p>
            <h3><?= e($practica['empresa'] ?? 'Práctica sin empresa asignada') ?></h3>
        </div>
        <span class="director-estado estado-<?= e($practica['estado']) ?>"><?= e($estados[$practica['estado']]) ?></span>
    </div>
    <dl class="estudiante-datos">
        <div><dt>Supervisor</dt><dd><?= e($practica['supervisor'] ?? 'Sin asignar') ?></dd></div>
        <div><dt>Inicio</dt><dd><?= $practica['fecha_inicio'] ? date('d/m/Y', strtotime($practica['fecha_inicio'])) : 'Por definir' ?></dd></div>
        <div><dt>Término</dt><dd><?= $practica['fecha_fin'] ? date('d/m/Y', strtotime($practica['fecha_fin'])) : 'Por definir' ?></dd></div>
    </dl>
    <div class="estudiante-avance">
        <h4>Horas de práctica</h4>
        <p><strong><?= e($numeroHoras($registradas)) ?> h</strong>
            <?= $metaHoras > 0 ? 'de ' . e($numeroHoras($metaHoras)) . ' h' : 'registradas' ?>
        </p>
        <?php if ($metaHoras > 0): ?>
            <progress aria-label="Avance de horas de práctica" value="<?= min($registradas, $metaHoras) ?>" max="<?= $metaHoras ?>"></progress>
            <p><?= $registradas < $metaHoras ? 'Te faltan ' . e($numeroHoras($metaHoras - $registradas)) . ' h' : 'Meta cumplida' ?></p>
        <?php else: ?>
            <p>Meta de horas por definir.</p>
        <?php endif; ?>
    </div>
    <div class="estudiante-informe">
        <?php require __DIR__ . '/avances_practica.php'; ?>
        <h4>Recorrido del informe final</h4>
        <ol class="estudiante-etapas">
            <?php foreach ($etapas as $indice => $etapa): ?>
                <?php $completada = $indice < $etapaActual || ($indice === 3 && $etapaActual === 3); ?>
                <li class="<?= $completada ? 'etapa-completa' : ($indice === $etapaActual ? 'etapa-actual' : '') ?>" <?= $indice === $etapaActual ? 'aria-current="step"' : '' ?>>
                    <span aria-hidden="true"><?= $completada ? '✓' : $indice + 1 ?></span>
                    <div><?= e($etapa) ?><small><?= $completada ? 'Completado' : ($indice === $etapaActual ? ($observado ? 'Requiere cambios' : ($indice === 0 ? 'Por enviar' : 'En curso')) : 'Pendiente') ?></small></div>
                </li>
            <?php endforeach; ?>
        </ol>
        <?php require __DIR__ . '/acciones_practica.php'; ?>
    </div>
</li>
