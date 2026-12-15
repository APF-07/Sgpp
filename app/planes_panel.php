<?php
declare(strict_types=1);

function detalleVersionPlan(array $v): void
{
    ?>
    <div class="plan-textos">
        <?php foreach (['objetivos'=>'Objetivos','actividades'=>'Actividades','cronograma'=>'Cronograma'] as $k=>$titulo): ?>
            <div><b><?= $titulo ?></b><p><?= e($v[$k]) ?></p></div>
        <?php endforeach; ?>
    </div>
    <?php if ($v['adjunto']): ?>
        <a href="?plan_pdf=<?= (int)$v['id'] ?>">Descargar PDF de la versión <?= (int)$v['version'] ?></a>
    <?php endif; ?>
    <?php if ($v['revisado_en']): ?>
        <p class="plan-fecha">Revisión de <?= e($v['revisor']) ?> · <?= date('d/m/Y H:i',strtotime($v['revisado_en'])) ?></p>
    <?php endif; ?>
    <?php if ($v['observacion']!==null): ?>
        <div class="flujo-observacion"><strong>Correcciones solicitadas</strong><p><?= e($v['observacion']) ?></p></div>
    <?php endif;
}

function datosFormularioPlan(int $id, int $version): void
{
    ?>
    <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
    <input type="hidden" name="practica" value="<?= $id ?>">
    <input type="hidden" name="version_plan" value="<?= $version ?>">
    <?php
}

$esAlumno = $rol==='estudiante';
$etiquetasPlan = [
    'pendiente'=>['Por enviar','sin_asignar'],
    'en_revision'=>['En revisión','en_revision'],
    'observado'=>['Observado','en_revision'],
    'aprobado'=>['Aprobado','aprobado']
];
$listaPlanes=$practicas;
if (!$esAlumno) {
    // Primero los envíos que necesitan revisión, conservando el orden de los demás.
    $prioridad = static fn(array $p):int => ($planes[$p['id']][0]['estado']??'')==='en_revision' ? 0 : 1;
    usort($listaPlanes,static fn($a,$b)=>$prioridad($a)<=>$prioridad($b));
}
?>
<section id="planes" class="director-panel planes" aria-labelledby="titulo-planes">
    <h2 id="titulo-planes"><?= $esAlumno?'Mi plan de trabajo':'Planes de trabajo' ?></h2>
    <?php if ($errorPanel): ?>
        <p class="director-vacio">No se pudieron consultar las prácticas.</p>
    <?php elseif (!$planesDisponibles): ?>
        <p class="director-vacio">El módulo de planes de trabajo está pendiente de activación.</p>
    <?php elseif (!$listaPlanes): ?>
        <p class="director-vacio"><?= $esAlumno?'Podrás enviar tu plan cuando tengas una práctica y un supervisor asignados.':'Aquí aparecerán los planes de los estudiantes que tengas a cargo.' ?></p>
    <?php else: ?>
        <?php if (!$esAlumno): ?><p class="plan-fecha">Pendientes de revisión · <?= $pendientesPlan ?></p><?php endif; ?>
        <?php foreach ($listaPlanes as $p):
            $pid=(int)$p['id'];
            $versiones=$planes[$pid]??[];
            $ultima=$versiones[0]??[];
            $vid=(int)($ultima['id']??0);
            $fase=$ultima['estado']??'pendiente';
            $puedeEnviar=$esAlumno && in_array($fase,['pendiente','observado'],true)
                && $p['estado']==='en_practicas' && $p['supervisor_id'];
            $reintento=$error!=='' && campoFlujo('practica')===(string)$pid
                && campoFlujo('version_plan')===(string)$vid && in_array(campoFlujo('accion'),ACCIONES_PLAN,true);
            $abierto=$reintento || ($esAlumno && ($fase==='observado' || ($pid===(int)$listaPlanes[0]['id'] && $fase==='pendiente')));
            $valorPlan=static fn(string $campo):string=>e($reintento?campoFlujo($campo):($ultima[$campo]??''));
        ?>
        <details class="plan" id="plan-<?= $pid ?>" <?= $abierto?'open':'' ?>>
            <summary>
                <span><?= e($esAlumno?($p['empresa']??'Mi práctica'):$p['estudiante']) ?> · <?= e($p['semestre']) ?></span>
                <span class="director-estado estado-<?= $etiquetasPlan[$fase][1] ?>"><?= $etiquetasPlan[$fase][0] ?></span>
            </summary>
            <div class="plan-cuerpo">
                <p class="plan-fecha"><?= $esAlumno?'Supervisor · '.e($p['supervisor']??'Por asignar'):'Empresa · '.e($p['empresa']??'Por definir') ?></p>
                <?php if ($vid): ?>
                    <p class="plan-fecha">Versión <?= (int)$ultima['version'] ?> · Enviada el <?= date('d/m/Y H:i',strtotime($ultima['enviado_en'])) ?></p>
                    <?php detalleVersionPlan($ultima); ?>
                <?php elseif (!$esAlumno): ?>
                    <p>El estudiante aún no ha enviado su plan.</p>
                <?php elseif (!$puedeEnviar): ?>
                    <p>El envío requiere una práctica en curso con supervisor asignado.</p>
                <?php endif; ?>
                <?php if ($puedeEnviar): ?>
                    <form action="./" method="post" enctype="multipart/form-data">
                        <?php datosFormularioPlan($pid,$vid); ?>
                        <?php if ($vid): ?><h3>Corregir y enviar una nueva versión</h3><?php endif; ?>
                        <?php foreach ([
                            'objetivos'=>['Objetivos','¿Qué quieres lograr durante tus prácticas?'],
                            'actividades'=>['Actividades','Describe las tareas y los resultados que entregarás.'],
                            'cronograma'=>['Cronograma','Indica las fechas o semanas previstas para cada actividad.']
                        ] as $campo=>[$nombreCampo,$ayudaCampo]): ?>
                            <label><?= $nombreCampo ?><textarea name="<?= $campo ?>" maxlength="6000" rows="3" placeholder="<?= $ayudaCampo ?>" required><?= $valorPlan($campo) ?></textarea></label>
                        <?php endforeach; ?>
                        <label>PDF de esta versión (opcional, hasta 2 MB)<input type="file" name="plan_pdf" accept="application/pdf"></label>
                        <?php if ($vid && $ultima['adjunto']): ?><small>El PDF anterior queda en el historial. Adjunta el archivo que corresponda a esta versión.</small><?php endif; ?>
                        <div class="director-acciones"><button name="accion" value="enviar_plan"><?= $vid?'Reenviar plan corregido':'Enviar plan al supervisor' ?></button></div>
                    </form>
                <?php elseif (!$esAlumno && $fase==='en_revision'): ?>
                    <div class="plan-revision">
                        <form method="post" action="./" class="director-acciones">
                            <?php datosFormularioPlan($pid,$vid); ?>
                            <button name="accion" value="aprobar_plan">Aprobar plan</button>
                        </form>
                        <details <?= $reintento?'open':'' ?>>
                            <summary>Observar plan</summary>
                            <form method="post" action="./">
                                <?php datosFormularioPlan($pid,$vid); ?>
                                <label>Correcciones para el estudiante<textarea name="observacion_plan" rows="3" maxlength="2000" required><?= $valorPlan('observacion_plan') ?></textarea></label>
                                <div class="director-acciones"><button name="accion" value="observar_plan">Enviar observaciones</button></div>
                            </form>
                        </details>
                    </div>
                <?php endif; ?>
                <?php if (count($versiones)>1): ?>
                    <details class="plan-historial">
                        <summary>Versiones anteriores (<?= count($versiones)-1 ?>)</summary>
                        <?php foreach (array_slice($versiones,1) as $anterior): ?>
                            <details>
                                <summary>Versión <?= (int)$anterior['version'] ?> · <?= date('d/m/Y H:i',strtotime($anterior['enviado_en'])) ?> · <?= $etiquetasPlan[$anterior['estado']][0] ?></summary>
                                <?php detalleVersionPlan($anterior); ?>
                            </details>
                        <?php endforeach; ?>
                    </details>
                <?php endif; ?>
            </div>
        </details>
        <?php endforeach; ?>
    <?php endif; ?>
</section>
