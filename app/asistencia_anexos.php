<section class="director-panel" id="anexos">
    <h2>Anexos del reglamento · <?= e($mes) ?></h2>
    <?php if ($alumno): ?>
        <p><a href="?documento=reglamento#page=7" target="_blank" rel="noopener">Consultar formatos originales, páginas 7 a 11</a></p>
    <?php endif; ?>
    <?php if ($alumno || $docente): ?>
        <details <?= $tab===1?"open":"" ?>>
            <summary>01 · Ficha de registro</summary>
            <?php if ($alumno): ?>
                <form method="post">
                    <?php camposDia(); ?>
                    <p><?= e($p['alumno'].' · '.$p['empresa'].' · '.$p['semestre']) ?></p>
                    <p class="director-resultados">Estos datos completan las fichas impresas. Puedes guardarlos por partes sin cambiar tu perfil.</p>
                    <div class="ficha">
                    <?php foreach (FICHA_DATOS as $key=>$label): ?>
                        <label><?= e($label) ?><input name="<?= $key ?>" type="<?= in_array($key,['fecha_registro','hasta'],true)?'date':'text' ?>" maxlength="120" value="<?= e($datos[$key]??'') ?>"></label>
                    <?php endforeach; ?>
                    </div>
                    <div class="director-acciones"><button name="accion" value="ficha">Guardar ficha</button></div>
                </form>
            <?php endif; ?>
            <p><?php enlaceAnexo(1,'Imprimir ficha de registro'); ?></p>
        </details>
    <?php endif; ?>
    <details open>
        <summary>02 · Control de prácticas</summary>
        <p>Se imprimen las jornadas e incidencias aprobadas del mes seleccionado. Completa los datos del Anexo 01 y solicita las firmas y el sello del centro de prácticas.</p>
        <?php enlaceAnexo(2,'Ver e imprimir control mensual'); ?>
    </details>
    <details <?= $tab===3?"open":"" ?>>
        <summary>03 · Seguimiento de visitas</summary>
        <?php foreach ($visitas as $v): ?>
            <p><?= fechaCorta($v['fecha']) ?> · <?= e($v['actividad']) ?><br><?= e($v['observacion']??'') ?></p>
        <?php endforeach; ?>
        <?php if ($docente): ?>
            <form method="post">
                <?php camposDia(); ?>
                <p class="director-resultados">Una ficha por día. Guardar otra vez la misma fecha actualiza la visita.</p>
                <label>Fecha de visita<input type="date" name="fecha" min="<?= e($p['fecha_inicio']??'') ?>" max="<?= e($limite) ?>" required></label>
                <label>Actividad desarrollada por el estudiante<textarea name="actividad" maxlength="500" required></textarea></label>
                <label>Observaciones<textarea name="observacion" maxlength="500"></textarea></label>
                <div class="director-acciones"><button name="accion" value="visita">Guardar visita</button></div>
            </form>
        <?php endif; ?>
        <p><?php enlaceAnexo(3,'Imprimir seguimiento mensual'); ?></p>
    </details>
    <?php if ($alumno): ?>
        <details <?= $tab===4?"open":"" ?>>
            <summary>04 · Estructura del informe final · <?= count($datos['guia']) ?>/<?= count(GUIA_INFORME) ?></summary>
            <a href="?documento=reglamento#page=10" target="_blank" rel="noopener">Ver estructura oficial</a>
            <form method="post">
                <?php camposDia(); ?>
                    <p class="director-resultados">Marca los apartados que ya completaste en tu informe.</p>
                    <?php foreach (GUIA_INFORME as $i=>$texto): ?>
                        <label class="director-confirmacion"><input type="checkbox" name="guia_<?= $i ?>" value="1" <?= in_array($i,$datos['guia'],true)?'checked':'' ?>><?= e($texto) ?></label>
                    <?php endforeach; ?>
                <div class="director-acciones"><button name="accion" value="guardar_guia">Guardar avance del informe</button></div>
            </form>
        </details>
    <?php endif; ?>
    <?php if ($alumno || $docente): ?>
        <details <?= $tab===5?"open":"" ?>>
            <summary>05 · Evaluación de la empresa</summary>
            <p><?php enlaceAnexo(5,'Imprimir ficha para el evaluador de la empresa'); ?></p>
            <?php if ($evaluado): ?><p><a href="<?= e($base) ?>&amp;anexo=pdf">Descargar evaluación recibida</a></p><?php endif; ?>
            <?php if ($alumno): ?>
                <form method="post" enctype="multipart/form-data">
                    <?php camposDia(); ?>
                    <label>Ficha completada por la empresa (PDF de hasta 2 MB)<input type="file" name="evaluacion" accept="application/pdf" required></label>
                    <div class="director-acciones"><button name="accion" value="evaluacion_empresa"><?= $evaluado?'Reemplazar':'Guardar' ?> evaluación</button></div>
                </form>
            <?php endif; ?>
        </details>
    <?php endif; ?>
</section>
