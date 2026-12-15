<?php
declare(strict_types=1);
$alumno=$user['rol']==='estudiante';
$docente=$user['rol']==='supervisor';
$hoy=relojLima()->format('Y-m-d');
$mes=is_string($_GET['mes']??null) && fechaFlujo($_GET['mes'].'-01') && $_GET['mes']>='1000-01'
    ? $_GET['mes'] : substr($hoy,0,7);
$tab=(int)($_GET['seccion']??0);
$lista=[];
$p=null;
$activo=false;
try {
    $db=database();
    $activo=asistenciaActiva($db);
    if ($activo) {
        $condicion=$alumno?'WHERE p.estudiante_id=?':($docente?'WHERE p.supervisor_id=?':'');
        $res=consultaFlujo($db,"SELECT p.id,p.empresa,p.empresa_id,p.fecha_inicio,p.fecha_fin,p.semestre,p.estado,
            p.estudiante_id,p.supervisor_id,p.horas_registradas,u.nombre AS alumno,s.nombre AS docente,
            e.direccion,e.telefono_contacto,
            (SELECT COUNT(*) FROM asistencias a WHERE a.practica_id=p.id AND a.estado='pendiente') AS pendientes
            FROM practicas p JOIN usuarios u ON u.id=p.estudiante_id LEFT JOIN usuarios s ON s.id=p.supervisor_id
            LEFT JOIN empresas e ON e.id=p.empresa_id $condicion ORDER BY pendientes DESC,p.id DESC",
            $condicion?[$user['id']]:[]);
        foreach ($res as $r) $lista[$r['id']]=$r;
        $id=$_GET['practica']??array_key_first($lista);
        if ($id!==null && (!is_scalar($id) || !isset($lista[$id]))) {
            http_response_code(404);
            exit('Práctica no disponible para tu cuenta.');
        }
        if ($id) {
            $p=$lista[$id];
            if (!isset($_GET['mes'])) {
                if ($p['fecha_fin'] && $p['fecha_fin']<$hoy) $mes=substr($p['fecha_fin'],0,7);
                elseif ($p['fecha_inicio'] && $p['fecha_inicio']>$hoy) $mes=substr($p['fecha_inicio'],0,7);
            }
            $base='?vista=asistencia&practica='.$id.'&mes='.$mes;
            $dias=$visitas=$anteriores=[];
            foreach (consultaFlujo($db,'SELECT * FROM asistencias WHERE practica_id=? ORDER BY fecha DESC',[$id]) as $r) $dias[$r['fecha']]=$r;
            foreach (consultaFlujo($db,'SELECT h.* FROM registros_horas h LEFT JOIN asistencias a ON a.registro_id=h.id
                WHERE h.practica_id=? AND a.id IS NULL ORDER BY h.fecha DESC',[$id]) as $r) $anteriores[$r['fecha']]=$r;
            $visitas=consultaFlujo($db,'SELECT fecha,actividad,observacion FROM visitas_practica WHERE practica_id=? AND fecha LIKE ? ORDER BY fecha',[$id,$mes.'-%'])->fetchAll();
            $perfilAlumno=leerDatosEstudiante((int)$p['estudiante_id'])??[];
            $datos=json_decode((string)consultaFlujo($db,'SELECT datos FROM fichas_practica WHERE practica_id=?',[$id])->fetchColumn(),true)??[];
            $datos+=['codigo'=>$perfilAlumno['codigo']??'','telefono'=>$perfilAlumno['telefono']??'',
                'direccion'=>$p['direccion']??'','telefono_cp'=>$p['telefono_contacto']??'','guia'=>[]];
            $evaluado=consultaFlujo($db,'SELECT actualizado_en FROM evaluacion_empresa_pdf WHERE practica_id=?',[$id])->fetchColumn();
            if (isset($_GET['anexo']) && $_SERVER['REQUEST_METHOD']==='GET') {
                $anexo=$_GET['anexo'];
                if (!in_array($anexo,($alumno||$docente)?['1','2','3','5','pdf']:['2','3'],true)) {
                    http_response_code(403);
                    exit('Anexo no disponible.');
                }
                if ($anexo==='pdf') {
                    if (!$evaluado) { http_response_code(404); exit('Evaluación no disponible.'); }
                    header('Content-Type: application/pdf');
                    header('Content-Disposition: attachment; filename=evaluacion-empresa-'.$id.'.pdf');
                    header('X-Content-Type-Options: nosniff');
                    echo consultaFlujo($db,'SELECT contenido FROM evaluacion_empresa_pdf WHERE practica_id=?',[$id])->fetchColumn();
                    exit;
                }
                require __DIR__.'/anexos_imprimir.php';
                exit;
            }
        }
    }
} catch (PDOException $ex) {
    error_log('SGPP asistencia '.$ex->getCode());
    http_response_code(503);
    $error='No se pudo consultar la asistencia.';
    $p=null;
}
function camposDia(): void {
    global $id;
    ?><input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>"><input type="hidden" name="practica" value="<?= (int)$id ?>"><?php
}
function fechaCorta(?string $valor): string {
    return $valor?date('d/m/Y',strtotime($valor)):'Por definir';
}
function enlaceAnexo(int $n,string $titulo): void {
    global $base;
    ?><a target="_blank" rel="noopener" href="<?= e($base) ?>&amp;anexo=<?= $n ?>"><?= e($titulo) ?></a><?php
}
?>
<!doctype html><html lang="es"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Asistencia y anexos | SGPP</title>
<link rel="stylesheet" href="assets/styles.css?v=8">
<link rel="stylesheet" href="assets/director.css?v=16">
<link rel="stylesheet" href="assets/panel.css?v=1">
<link rel="stylesheet" href="assets/notificaciones.css?v=1">
<link rel="stylesheet" href="assets/asistencia.css">
<script src="assets/tema.js"></script><script src="assets/panel.js?v=11" defer></script>
</head><body class="director">
<?php require __DIR__.'/barra_panel.php'; ?>
<main class="director-contenido asistencia">
<div class="director-acciones"><a href="./">← Volver al panel</a></div>
<h1>Asistencia y anexos</h1>
<?php if ($error): ?><p role="alert" class="error"><?= e($error) ?></p><?php endif; ?>
<?php if ($mensaje): ?><p role="status" class="director-exito"><?= e($mensaje) ?></p><?php endif; ?>
<?php if (!$activo): ?>
    <p class="director-vacio">El control de asistencia está pendiente de activación. Importa asistencia.sql en SGPP.</p>
<?php elseif (!$p): ?>
    <p class="director-vacio">Aún no hay prácticas asignadas. Los formularios aparecerán aquí cuando Jefatura registre una práctica.</p>
<?php else:
    $actual=$dias[$hoy]??null;
    $enCurso=$alumno && $p['estado']==='en_practicas' && $p['supervisor_id'];
    $registroHoy=$enCurso && (!$p['fecha_inicio'] || $p['fecha_inicio']<=$hoy) && (!$p['fecha_fin'] || $p['fecha_fin']>=$hoy);
    $limite=min($hoy,$p['fecha_fin']?:$hoy);
    $corregir=is_string($_GET['corregir']??null)?($dias[$_GET['corregir']]??null):null;
    if (!in_array($corregir['estado']??'', ['observada','abierta'],true)) $corregir=null;
?>
<section class="director-panel">
<form method="get" class="fila">
    <input type="hidden" name="vista" value="asistencia">
    <label>Práctica<select name="practica">
    <?php foreach ($lista as $item): ?>
        <option value="<?= (int)$item['id'] ?>" <?= $item['id']==$id?'selected':'' ?>><?= e($item['alumno'].' · '.$item['empresa'].' · '.$item['semestre'].' · '.$item['pendientes'].' pendientes') ?></option>
    <?php endforeach; ?>
    </select></label>
    <label>Mes de los anexos<input type="month" name="mes" value="<?= e($mes) ?>" required></label>
    <div class="director-acciones"><button>Consultar</button></div>
</form>
<p class="director-resultados"><?= fechaCorta($p['fecha_inicio']) ?> – <?= fechaCorta($p['fecha_fin']) ?> · Supervisor · <?= e($p['docente']??'Sin asignar') ?></p>
<div class="saldo"><strong><?= (float)$p['horas_registradas'] ?> h acumuladas</strong><a href="#historial"><?= (int)$p['pendientes'] ?> pendientes de revisión</a><a href="#anexos">Ver anexos</a></div>
</section>
<?php if ($enCurso): ?>
<section class="director-panel" id="marcar">
    <h2>Hoy · <?= fechaCorta($hoy) ?> · Hora de Lima</h2>
    <?php if (!$registroHoy): ?><p>Hoy estás fuera del período de prácticas.</p>
    <?php elseif (!$actual && !isset($anteriores[$hoy])): ?>
        <form method="post" class="director-acciones"><?php camposDia(); ?><button name="accion" value="entrada">Marcar entrada ahora</button></form>
    <?php elseif (($actual['estado']??'')==='abierta'): ?>
        <form method="post"><?php camposDia(); ?>
            <strong>Entrada registrada a las <?= e(substr($actual['entrada'],0,5)) ?></strong>
            <label>Actividad realizada<input name="actividad" maxlength="255" required></label>
            <div class="director-acciones"><button name="accion" value="salida">Marcar salida y enviar</button></div>
        </form>
    <?php else: ?><p>Ya registraste la jornada de hoy. Consulta su estado en el historial.</p><?php endif; ?>
    <p class="director-resultados">El sistema calcula la duración entre entrada y salida. El supervisor valida las horas antes de sumarlas.</p>
    <details <?= $corregir || campoFlujo('accion')==='jornada'?'open':'' ?>>
        <summary><?= $corregir?'Corregir jornada':'Registrar una jornada manual o una incidencia' ?></summary>
        <form method="post" action="<?= e($base) ?>">
            <?php camposDia(); ?>
            <div class="fila">
            <label>Fecha<input type="date" name="fecha" min="<?= e($p['fecha_inicio']??'') ?>" max="<?= e($limite) ?>" value="<?= e($corregir['fecha']??'') ?>" <?= $corregir?'readonly':'' ?> required></label>
            <label>Tipo<select name="incidencia" id="tipo-dia"><option value="">Asistencia</option>
                <?php foreach (INCIDENCIAS as $k=>$v): ?><option value="<?= $k ?>" <?= ($corregir['incidencia']??'')===$k?'selected':'' ?>><?= $k.' · '.$v ?></option><?php endforeach; ?>
            </select></label>
            <label>Entrada<input type="time" name="entrada" value="<?= e(substr($corregir['entrada']??'',0,5)) ?>"></label>
            <label>Salida<input type="time" name="salida" value="<?= e(substr($corregir['salida']??'',0,5)) ?>"></label>
            </div>
            <label>Actividad o motivo<input name="actividad" maxlength="255" value="<?= e($corregir['actividad']??'') ?>" required></label>
            <p class="director-resultados">Las incidencias se registran sin horario y no suman horas. La jornada mínima indicada es de 5 horas.</p>
            <div class="director-acciones"><button name="accion" value="jornada">Enviar al supervisor</button></div>
        </form>
    </details>
</section>
<?php endif; ?>
<?php require __DIR__.'/asistencia_anexos.php'; ?>
<section class="director-panel" id="historial">
<h2>Historial de la práctica</h2>
<?php if (!$dias && !$anteriores): ?><p class="director-vacio">Todavía no hay jornadas registradas.</p><?php endif; ?>
<?php foreach ($dias as $fecha=>$dia):
    $min=minutosDia($dia);
    $estado=$dia['estado'];
?>
<article class="dia" id="dia-<?= e($fecha) ?>">
    <div class="saldo"><strong><?= fechaCorta($fecha) ?></strong>
        <span><?= $dia['incidencia']?e(INCIDENCIAS[$dia['incidencia']]):e(substr($dia['entrada'],0,5).' – '.($dia['salida']?substr($dia['salida'],0,5):'Sin salida')) ?></span>
        <span><?= intdiv($min,60) ?> h <?= $min%60 ?> min · <?= $dia['origen']==='manual'?'Manual':'Reloj' ?></span>
        <span class="director-estado estado-<?= $estado==='aprobada'?'aprobado':($estado==='observada'?'en_revision':'en_practicas') ?>"><?= ucfirst($estado) ?></span>
    </div>
    <p><?= e($dia['actividad']) ?></p>
    <?php if ($min && $min<300): ?><p class="flujo-observacion">Jornada menor de 5 horas.</p><?php endif; ?>
    <?php if ($dia['observacion']): ?><p class="flujo-observacion"><?= e($dia['observacion']) ?></p><?php endif; ?>
    <?php if ($enCurso && in_array($estado,['abierta','observada'],true)): ?>
        <a href="<?= e($base) ?>&amp;corregir=<?= e($fecha) ?>#marcar">Completar o corregir</a>
    <?php elseif ($docente && $estado==='pendiente'): ?>
        <form method="post">
            <?php camposDia(); ?>
            <input type="hidden" name="dia" value="<?= (int)$dia['id'] ?>">
            <input type="hidden" name="revision" value="<?= (int)$dia['revision'] ?>">
            <label>Motivo si se requiere corrección<input name="observacion" maxlength="1000"></label>
            <div class="director-acciones"><button name="accion" value="aprobar_dia">Aprobar jornada</button><button name="accion" value="observar_dia">Observar</button></div>
        </form>
    <?php endif; ?>
</article>
<?php endforeach; ?>
<?php foreach ($anteriores as $anterior): ?>
    <p class="dia"><?= fechaCorta($anterior['fecha']) ?> · <?= e($anterior['horas'].' h · '.$anterior['actividad']) ?> · Registro anterior sin marcaciones</p>
<?php endforeach; ?>
</section>
<?php endif; ?>
</main>
<script>
const tipoDia=document.querySelector('#tipo-dia');
if (tipoDia) {
    function adaptarHorario() {
        for (const input of tipoDia.form.querySelectorAll('input[type=time]')) {
            input.disabled=!!tipoDia.value;
            input.required=!tipoDia.value;
        }
    }
    tipoDia.addEventListener('change',adaptarHorario);
    adaptarHorario();
}
</script>
</body></html>
