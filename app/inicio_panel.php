<?php
declare(strict_types=1);

require_once __DIR__.'/pendientes.php';
$rolPanel = $user['rol'];
$esEstudiantePanel = $rolPanel === 'estudiante';
$hoyPanel = $ahoraPanel->setTime(0,0);
$parcial = $tramitesPanel === null || ($errorBandeja ?? false);
$jornadas = [];
if (in_array($rolPanel, ['estudiante','supervisor'], true)) {
    $parcial = $parcial || !$planesDisponibles || !$avancesDisponibles || !$conAsistencia;
    if ($conAsistencia) {
        try {
            $jornadas = jornadasDelPanel($pdo, $user);
        } catch (PDOException $ex) {
            $parcial = true;
            error_log('SGPP: jornadas pendientes '.$ex->getCode());
        }
    }
}
$tareas = pendientesPanel($user, $practicas, $tramitesPanel ?? [], !empty($planesDisponibles) ? $planes : null,
    $avancesPorPractica ?? [], $avisos ?? [], $jornadas, $hoyPanel);
$iconos = [
    'Trámites'=>'M4 5h16v14H4z M4 6l8 6 8-6',
    'Planes'=>'M9 5H5v16h14V5h-4M9 3h6v4H9zM8 13l3 3 5-6',
    'Asistencia'=>'M22 12a10 10 0 1 1-20 0 10 10 0 1 1 20 0M12 6v6l4 2',
    'Informes'=>'M5 3h9l5 5v13H5zM14 3v5h5M9 12h6M9 16h4',
    'Certificados'=>'M18 8a6 6 0 1 1-12 0 6 6 0 1 1 12 0M8 13l-1 9 5-3 5 3-1-9'
];
$tiposTarea = array_count_values(array_column($tareas,'tipo'));
$actual = $vigente ?? $practicas[0] ?? null;
$semestrePanel = $filtros['semestre'] ?? '';
?>
<div class="inicio-grid">
    <section class="buzon-tareas" id="pendientes" aria-labelledby="titulo-tareas">
        <div class="inicio-cabecera">
            <h2 id="titulo-tareas">Mis pendientes <span class="total-tareas"><?= count($tareas) ?></span></h2>
            <?php if (count($tiposTarea)>1): ?>
                <select aria-label="Filtrar pendientes por tipo" data-tipo-tarea hidden>
                    <option value="">Todos</option>
                    <?php foreach ($tiposTarea as $tipo => $cantidad): ?>
                        <option value="<?= e($tipo) ?>"><?= e($tipo) ?> (<?= $cantidad ?>)</option>
                    <?php endforeach; ?>
                </select>
            <?php endif; ?>
        </div>
        <?php if ($parcial): ?>
            <p class="aviso-parcial" role="status">Hay módulos sin conexión o pendientes de activar. La lista puede estar incompleta.</p>
        <?php endif; ?>
        <?php if ($tareas): ?>
            <ul class="lista-tareas">
                <?php foreach ($tareas as $tarea): ?>
                    <li data-tipo="<?= e($tarea['tipo']) ?>">
                        <a href="<?= e($tarea['url']) ?>">
                            <span class="tarea-icono" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="<?= $iconos[$tarea['tipo']] ?>"/></svg></span>
                            <span class="tarea-texto">
                                <strong><?= e($tarea['titulo']) ?></strong>
                                <small><?= e($tarea['detalle']) ?></small>
                            </span>
                            <?php if ($tarea['plazo']): ?>
                                <span class="fecha-tarea<?= $tarea['prioridad'] === 0 ? ' urgente' : '' ?>"><?= e($tarea['plazo']) ?></span>
                            <?php endif; ?>
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
            <div class="tareas-pie" hidden>
                <span role="status"></span>
                <button type="button" data-ampliar>Ver más</button>
            </div>
        <?php elseif (!$parcial): ?>
            <div class="tareas-listas">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 12l3 3 7-7M21 12a9 9 0 1 1-9-9h2"/></svg>
                <strong><?= $sinPractica && !$tramitesPanel ? 'Comienza tu solicitud' : 'Estás al día' ?></strong>
                <?php if ($sinPractica && !$tramitesPanel): ?>
                    <p>Indica la empresa y el semestre para solicitar tu carta gratuita.</p>
                    <a href="#tramite-0">Solicitar carta de presentación</a>
                <?php elseif ($sinPractica): ?>
                    <p>Tu solicitud está en trámite. Puedes consultar en qué etapa se encuentra.</p>
                    <a href="#tramites">Consultar mis solicitudes</a>
                <?php else: ?>
                    <p>No tienes tareas pendientes de revisión o corrección.</p>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </section>
    <section class="resumen-inicio" aria-labelledby="resumen">
        <?php if ($esEstudiantePanel): ?>
            <div class="inicio-cabecera">
                <h2 id="resumen"><?= $actual ? 'Mi avance' : 'Antes de comenzar' ?></h2>
                <?php if ($actual): ?><a href="./#practica-<?= (int)$actual['id'] ?>"><?= e($actual['semestre']) ?></a><?php endif; ?>
            </div>
            <?php if ($actual):
                $inicio = $actual['fecha_inicio'] ? new DateTimeImmutable($actual['fecha_inicio'], $hoyPanel->getTimezone()) : null;
                $fin = $actual['fecha_fin'] ? new DateTimeImmutable($actual['fecha_fin'], $hoyPanel->getTimezone()) : null;
                $dias = $inicio && $fin && $fin >= $inicio ? $inicio->diff($fin)->days + 1 : 0;
                $diaActual = !$dias || $hoyPanel < $inicio ? 0 : min($dias, $inicio->diff($hoyPanel)->days + 1);
                ?>
                <div class="avance-inicio">
                    <strong><?= e($actual['empresa'] ?: 'Empresa por definir') ?></strong>
                    <span class="director-estado estado-<?= e($actual['estado']) ?>"><?= e($estados[$actual['estado']]) ?></span>
                    <?php if ($dias): ?>
                        <div class="avance-tiempo">
                            <span><?= !$diaActual ? 'Inicio previsto' : ($hoyPanel > $fin ? 'Período finalizado' : "Día $diaActual de $dias") ?></span>
                            <time><?= (!$diaActual ? $inicio : $fin)->format('d/m/Y') ?></time>
                        </div>
                        <progress max="<?= $dias ?>" value="<?= $diaActual ?>" aria-label="Avance del período calendario"></progress>
                    <?php endif; ?>
                    <div class="avance-dato">Horas registradas <b><?= (float)$actual['horas_registradas'] ?> h</b></div>
                    <div class="avance-dato">Supervisor <b><?= e($actual['supervisor'] ?: 'Por asignar') ?></b></div>
                </div>
            <?php else: ?>
                <ol class="guia-inicio">
                    <li>Revisa tus datos académicos en <a href="?vista=perfil">Mi perfil</a>.</li>
                    <li>Consulta los requisitos del <a href="#reglamento">reglamento</a>.</li>
                    <li>Presenta la aceptación de la empresa cuando recibas tu carta.</li>
                </ol>
            <?php endif; ?>
        <?php else:
            $totalPanel = array_sum($totales);
            $desde = 0;
            $segmentos = [];
            $leyenda = ['en_practicas'=>'En prácticas', 'en_revision'=>'En revisión', 'aprobado'=>'Aprobadas', 'sin_asignar'=>'Sin asignar'];
            foreach ($leyenda as $key => $label) {
                $hasta = $desde + 100 * $totales[$key] / max(1,$totalPanel);
                $segmentos[] = "var(--$key) {$desde}% {$hasta}%";
                $desde = $hasta;
            }
            ?>
            <div class="inicio-cabecera">
                <h2 id="resumen">Resumen de prácticas</h2>
                <?php if ($semestrePanel): ?><a href="./#seguimiento"><?= e($semestrePanel) ?> ×</a><?php endif; ?>
            </div>
            <div class="resumen-grafico">
                <div class="anillo" <?= $totalPanel ? 'style="background:conic-gradient('.e(implode(',', $segmentos)).')"' : '' ?>>
                    <span><b><?= $totalPanel ?></b><?= $totalPanel === 1 ? 'Práctica' : 'Prácticas' ?></span>
                </div>
                <div class="leyenda-inicio">
                    <?php foreach ($leyenda as $key => $label): ?>
                        <a href="?<?= e(http_build_query(array_filter(['semestre'=>$semestrePanel, 'estado'=>$key]))) ?>#seguimiento"
                            style="--marca:var(--<?= $key ?>)"><?= $label ?><b><?= $totales[$key] ?></b></a>
                    <?php endforeach; ?>
                </div>
            </div>
            <a class="ver-seguimiento" href="./#seguimiento">Ver todas las prácticas</a>
        <?php endif; ?>
    </section>
</div>
