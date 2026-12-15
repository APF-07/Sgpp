<?php
declare(strict_types=1);

function bandejaTramites(array $user, ?array $filas): void
{
    $rol = $user['rol'];
    $alumno = $rol==='estudiante';
    $director = $rol==='director';
    $jefe = $rol==='jefe';
    if ($filas === null) {
        echo '<p class="director-vacio">El módulo de solicitudes no está disponible en este momento.</p>';
        return;
    }
    try {
        if ($jefe) {
            $db = database();
            $docentes = $db->query("SELECT u.id,u.nombre,COUNT(p.id) AS carga FROM usuarios u LEFT JOIN practicas p
                ON p.supervisor_id=u.id AND p.estado<>'aprobado' WHERE u.activo=1 AND u.rol='supervisor'
                GROUP BY u.id,u.nombre ORDER BY carga,u.nombre")->fetchAll();
        }
    } catch (PDOException $ex) {
        error_log('SGPP trámites '.$ex->getCode());
        echo '<p class="error">No se pudieron consultar las solicitudes.</p>';
        return;
    }
    $etapas = [
        'nueva'=>'Solicitar carta de presentación','solicitada'=>'Dirección revisa la solicitud',
        'corregir_carta'=>'Corrige tu solicitud','emitida'=>'Carta lista · Falta la aceptación de la empresa',
        'inscripcion'=>'Dirección revisa la inscripción','revision'=>'En revisión por Jefatura',
        'observada'=>'Corrige tu inscripción','propuesta'=>'Supervisor propuesto · Falta la resolución',
        'designada'=>'Práctica asignada'
    ];
    if ($alumno) {
        $filas[] = ['id'=>0,'etapa'=>'nueva'];
    } elseif (!$filas) {
        echo '<p class="director-vacio">'.($rol==='supervisor'?'Aquí verás tus designaciones por resolución.':'Aún no hay solicitudes en esta bandeja.').'</p>';
    }
    foreach ($filas as $t):
        $id = (int)$t['id'];
        $fase = $t['etapa'];
        $revisar = $director && in_array($fase,['solicitada','inscripcion'],true);
        $proponer = $jefe && $fase==='revision';
        $abrir = $alumno ? ($id ? $fase!=='designada' : count($filas)===1) : ($revisar || $proponer || ($director && $fase==='propuesta'));
        ?>
        <details class="tramite" id="tramite-<?= $id ?>" <?= $abrir?'open':'' ?>>
            <summary>
                <?php if ($id): ?>
                    <span>#<?= $id ?> · <?= e($t['semestre']) ?> · <?= e($alumno?$t['empresa']:$t['nombre']) ?></span>
                <?php endif; ?>
                <strong><?= e($etapas[$fase]) ?></strong>
            </summary>
            <div class="tramite-cuerpo">
            <?php if ($id): ?>
                <?php if (!$alumno): ?><b><?= e($t['empresa']) ?></b><?php endif; ?>
                <?php if ($t['inicio']): ?><span>Inicio previsto · <?= e(date('d/m/Y',strtotime($t['inicio']))) ?></span><?php endif; ?>
                <?php if ($t['docente']): ?><span>Supervisor · <?= e($t['docente']) ?></span><?php endif; ?>
                <?php if ($t['resolucion']): ?><span>Resolución · <?= e($t['resolucion']) ?></span><?php endif; ?>
                <?php if ($t['requisito'] && $director): ?><span><?= $t['requisito']==='septimo'?'VII semestre aprobado':'154 créditos o más' ?> · Verificado por Jefatura</span><?php endif; ?>
                <?php if ($t['observacion']): ?><p class="flujo-observacion"><?= e($t['observacion']) ?></p><?php endif; ?>
                <div class="tramite-links">
                    <?php if (($director || $alumno) && $t['adjunto_historico']): ?><a href="?tramite=<?= $id ?>&amp;archivo=comprobante">Adjunto histórico de la carta</a><?php endif; ?>
                    <?php if ($t['emitida_en'] && $rol!=='supervisor'): ?><a target="_blank" rel="noopener" href="?tramite=<?= $id ?>&amp;archivo=carta">Ver carta e imprimir</a><?php endif; ?>
                    <?php if ($t['inicio'] && $rol!=='supervisor'): ?><a href="?tramite=<?= $id ?>&amp;archivo=aceptacion">Aceptación PDF</a><?php endif; ?>
                    <?php if ($fase==='designada'): ?><a href="#seguimiento">Ver seguimiento</a><?php endif; ?>
                </div>
            <?php endif; ?>
            <?php if ($abrir || !$id): ?>
            <form method="post" enctype="multipart/form-data">
                <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                <input type="hidden" name="accion" value="tramite">
                <input type="hidden" name="solicitud" value="<?= $id ?>">
                <?php if ($alumno && in_array($fase,['nueva','corregir_carta'],true)): ?>
                    <?php if (!$id): ?><label>Semestre<input name="semestre" placeholder="2026-B" maxlength="6" pattern="[0-9]{4}-[AaBb]" required></label><?php endif; ?>
                    <label>Empresa o institución<input name="empresa" value="<?= e($t['empresa']??'') ?>" maxlength="180" required></label>
                    <p>La solicitud de carta es gratuita.</p>
                    <button name="paso" value="solicitar">Enviar a Dirección</button>
                <?php elseif ($alumno && in_array($fase,['emitida','observada'],true)): ?>
                    <label>Fecha de inicio<input name="inicio" type="date" value="<?= e($t['inicio']??'') ?>" required></label>
                    <label>Aceptación de la empresa · PDF hasta 2 MB<input type="file" name="aceptacion" accept="application/pdf" required></label>
                    <button name="paso" value="inscribir">Solicitar inscripción y supervisor</button>
                <?php elseif ($revisar): ?>
                    <button name="paso" value="<?= $fase==='solicitada'?'emitir':'derivar' ?>"><?= $fase==='solicitada'?'Emitir carta':'Derivar a Jefatura' ?></button>
                <?php elseif ($proponer): ?>
                    <label>Requisito verificado<select name="requisito" required><option value="">Seleccionar</option><option value="septimo">VII semestre aprobado</option><option value="creditos">154 créditos o más</option></select></label>
                    <label>Supervisor y prácticas activas<select name="supervisor" required><option value="">Seleccionar</option>
                    <?php foreach ($docentes as $d): ?><option value="<?= (int)$d['id'] ?>"><?= e($d['nombre']) ?> (<?= (int)$d['carga'] ?>)</option><?php endforeach; ?>
                    </select></label>
                    <button name="paso" value="proponer">Proponer a Dirección</button>
                <?php elseif ($director && $fase==='propuesta'): ?>
                    <label>Número de resolución<input name="resolucion" maxlength="100" required></label>
                    <button name="paso" value="designar">Registrar resolución y asignar</button>
                <?php endif; ?>
            </form>
            <?php endif; ?>
            <?php if ($revisar || $proponer): ?>
                <details><summary>Solicitar corrección</summary>
                <form method="post">
                    <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                    <input type="hidden" name="accion" value="tramite">
                    <input type="hidden" name="solicitud" value="<?= $id ?>">
                    <label>Observación para el estudiante<textarea name="nota" maxlength="800" required></textarea></label>
                    <button name="paso" value="<?= $proponer?'devolver':'observar' ?>">Devolver al estudiante</button>
                </form></details>
            <?php endif; ?>
            </div>
        </details>
    <?php endforeach;
}
?>
<section class="director-panel" id="tramites">
    <h2><?= $user['rol']==='supervisor'?'Designaciones':'Solicitudes y cartas' ?></h2>
    <?php bandejaTramites($user, $tramitesPanel); ?>
</section>
