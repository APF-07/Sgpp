<?php
declare(strict_types=1);

$rol = $user['rol'] ?? '';
$perfiles = [
    'jefe' => [
        'titulo' => 'Jefatura de Prácticas',
        'descripcion' => 'Consulta las asignaciones, el avance de los estudiantes y el estado de sus informes finales.',
        'seccion' => 'Seguimiento de prácticas',
        'vacio' => 'Las prácticas registradas aparecerán aquí.',
    ],
    'supervisor' => [
        'titulo' => 'Supervisión de Prácticas',
        'descripcion' => 'Consulta las prácticas a tu cargo y el estado de los informes de tus estudiantes.',
        'seccion' => 'Estudiantes asignados',
        'vacio' => 'El Jefe de Prácticas aún no te ha asignado estudiantes.',
    ],
    'estudiante' => [
        'titulo' => 'Mis prácticas',
        'descripcion' => 'Consulta tu asignación, tus horas registradas y el estado de tu informe final.',
        'seccion' => 'Detalle de mis prácticas',
        'vacio' => 'Tu práctica aparecerá aquí cuando se registre en el sistema.',
    ],
];
if (!isset($perfiles[$rol], $user['id'])) {
    http_response_code(404);
    exit;
}

$perfil = $perfiles[$rol];
$estados = [
    'sin_asignar' => 'Pendiente de asignación',
    'en_practicas' => 'En prácticas',
    'en_revision' => 'Informe en revisión',
    'aprobado' => 'Informe aprobado',
];
$condiciones = [
    'jefe' => '',
    'supervisor' => 'WHERE p.supervisor_id = :usuario',
    'estudiante' => 'WHERE p.estudiante_id = :usuario',
];
$practicas = [];
$personas = [];
$errorPanel = false;
$gestion = $rol==='jefe' && is_string($_GET['gestion'] ?? null) && isset(GESTIONES[$_GET['gestion']])
    ? $_GET['gestion'] : '';
$empresasActivas = [];
$conAsistencia = false;
if (!$gestion) {
try {
    $pdo = database();
    $conAsistencia = asistenciaActiva($pdo);
    $pagosDisponibles = pagosActivos($pdo);
    $versionPago = $pagosDisponibles ? '(SELECT pc.version FROM pagos_certificado pc WHERE pc.practica_id=p.id)' : 'NULL';
    $aprobacion = aprobacionSupervisorSql('v.id');
    $query = $pdo->prepare(
        'SELECT p.id, p.informe_final_id, p.supervisor_id, p.semestre, p.empresa, p.fecha_inicio, p.fecha_fin,
                p.horas_registradas, p.horas_requeridas, p.estado,
                alumno.nombre AS estudiante, supervisor.nombre AS supervisor,
                ' . $versionPago . ' AS version_pago, ' . $aprobacion . ' AS aprobado_por_asesor,
                i.estado AS estado_informe, v.id AS version_id, v.subida_en, c.id AS certificado_id,
                (SELECT COUNT(*) FROM registros_horas h WHERE h.practica_id = p.id AND h.horas < 5) AS jornadas_cortas,
                obs.comentario AS observacion, obs.revisado_en AS observado_en
         FROM practicas AS p
         JOIN usuarios AS alumno ON alumno.id = p.estudiante_id
         LEFT JOIN usuarios AS supervisor ON supervisor.id = p.supervisor_id
         LEFT JOIN informes AS i ON i.id = p.informe_final_id
         LEFT JOIN constancias AS c ON c.practica_id = p.id
         LEFT JOIN versiones_informe AS v ON v.id = (
             SELECT ultima.id FROM versiones_informe ultima WHERE ultima.informe_id = i.id
             ORDER BY ultima.version DESC LIMIT 1
         )
         LEFT JOIN revisiones_informe obs ON obs.id = (
             SELECT r.id FROM revisiones_informe r WHERE r.version_id = v.id
             AND r.decision = \'observado\' ORDER BY r.id DESC LIMIT 1
         )
         ' . $condiciones[$rol] . '
         ORDER BY p.semestre DESC, p.id DESC'
    );
    $query->execute($rol === 'jefe' ? [] : ['usuario' => (int) $user['id']]);
    $practicas = $query->fetchAll();
    if ($rol === 'jefe') {
        $personas = $pdo->query("SELECT id, nombre, rol FROM usuarios
            WHERE activo = 1 AND rol IN ('estudiante', 'supervisor') ORDER BY nombre")->fetchAll();
        $empresasActivas = $pdo->query('SELECT id,razon_social,ruc FROM empresas WHERE activo=1 ORDER BY razon_social')->fetchAll();
    }
} catch (PDOException $exception) {
    error_log('SGPP: error al consultar dashboard (' . $exception->getCode() . ')');
    http_response_code(503);
    $errorPanel = true;
}

}
$estadoFiltro = $_GET['estado'] ?? '';
$estadoFiltro = is_string($estadoFiltro) && isset($estados[$estadoFiltro]) ? $estadoFiltro : '';
$totales = array_fill_keys(array_keys($estados), 0);
foreach ($practicas as $practica) {
    $totales[$practica['estado']]++;
}
$filtradas = $estadoFiltro === '' ? $practicas : array_filter(
    $practicas,
    static fn (array $practica): bool => $practica['estado'] === $estadoFiltro
);
$avancesPorPractica = [];
$avancesDisponibles = false;
$planes = [];
$planesDisponibles = false;
$pendientesPlan = 0;
if (!$errorPanel && in_array($rol, ['estudiante', 'supervisor'], true)) {
    try {
        if (planesActivos($pdo)) {
            $planes = leerPlanes($pdo, $user);
            $planesDisponibles = true;
            foreach ($planes as $historial) {
                if ($historial[0]['estado']===($rol==='supervisor'?'en_revision':'observado')) $pendientesPlan++;
            }
        }
    } catch (PDOException $ex) {
        error_log('SGPP: planes no disponibles (' . $ex->getCode() . ')');
    }
    try {
        $avances = consultaFlujo($pdo, "SELECT i.id, i.practica_id, i.numero_mes, i.estado, v.id AS version_id,
            (SELECT r.comentario FROM revisiones_informe r WHERE r.version_id = v.id ORDER BY r.id DESC LIMIT 1) AS comentario
            FROM informes i JOIN practicas p ON p.id = i.practica_id
            LEFT JOIN versiones_informe v ON v.id = (
                SELECT ultima.id FROM versiones_informe ultima WHERE ultima.informe_id = i.id ORDER BY ultima.version DESC LIMIT 1
            )
            {$condiciones[$rol]} AND i.tipo = 'mensual' AND i.numero_mes IN (1, 2)",
            ['usuario' => (int) $user['id']]);
        foreach ($avances as $avance) {
            $avancesPorPractica[$avance['practica_id']][$avance['numero_mes']] = $avance;
        }
        $avancesDisponibles = true;
    } catch (PDOException $exception) {
        error_log('SGPP: avances no disponibles (' . $exception->getCode() . ')');
    }
}
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e(GESTIONES[$gestion] ?? $perfil['titulo']) ?> | SGPP</title>
    <link rel="stylesheet" href="assets/styles.css?v=7">
    <link rel="stylesheet" href="assets/director.css?v=16">
    <link rel="stylesheet" href="assets/tramites.css">
    <?php if ($rol === 'estudiante'): ?>
        <link rel="stylesheet" href="assets/estudiante.css?v=9">
    <?php endif; ?>
    <link rel="stylesheet" href="assets/panel.css?v=1">
    <link rel="stylesheet" href="assets/notificaciones.css?v=1">
    <script src="assets/tema.js"></script>
    <?php if ($rol==='jefe'): ?><link rel="stylesheet" href="assets/gestion.css"><?php endif; ?>
    <?php if ($rol!=='jefe'): ?><link rel="stylesheet" href="assets/planes.css"><?php endif; ?>
    <link rel="stylesheet" href="assets/inicio.css?v=2">
    <script src="assets/panel.js?v=13" defer></script>
</head>
<body class="director">
<?php require __DIR__ . '/barra_panel.php'; ?>
<div class="director-layout">
    <aside class="director-lateral">
        <nav aria-label="Secciones del panel">
            <?php $basePanel = $gestion ? './' : ''; ?>
            <a href="<?= $basePanel ?>#panel">Vista general</a>
            <?php if ($rol!=='jefe'): ?>
                <a href="#planes"><?= $rol==='estudiante'?'Plan de trabajo':'Planes de trabajo' ?>
                    <?php if ($pendientesPlan): ?><span class="plan-contador"><?= $pendientesPlan ?></span><?php endif; ?>
                </a>
            <?php endif; ?>
            <?php if ($rol==='jefe'): ?>
                <?php foreach (GESTIONES as $key=>$label): ?>
                    <a href="?gestion=<?= $key ?>" <?= $gestion===$key?'aria-current="page"':'' ?>><?= $label ?></a>
                <?php endforeach; ?>
            <?php endif; ?>
            <a href="?vista=asistencia">Asistencia y anexos</a>
            <a href="<?= $basePanel ?>#tramites"><?= $rol==='supervisor' ? 'Designaciones' : 'Solicitudes y cartas' ?></a>
            <?php if ($rol === 'estudiante'): ?>
                <a href="./?vista=perfil">Mi perfil</a>
                <a href="#reglamento">Reglamento</a>
            <?php endif; ?>
            <?php if (!$errorPanel): ?>
                <?php if ($rol === 'jefe'): ?><a href="<?= $basePanel ?>#asignacion">Asignar práctica</a><?php endif; ?>
                <a href="<?= $basePanel ?>#seguimiento"><?= e($perfil['seccion']) ?></a>
            <?php endif; ?>
        </nav>
    </aside>
    <main class="director-contenido" id="panel">
        <?php if ($gestion): ?>
            <?php require __DIR__.'/gestion_panel.php'; ?>
        <?php else: ?>
        <?php
        $tramitesPanel = tramitesDelPanel($user);
        require __DIR__.'/bienvenida.php';
        ?>
        <?php if ($error !== ''): ?>
            <p class="error" role="alert"><?= e($error) ?></p>
        <?php endif; ?>
        <?php if ($mensaje !== ''): ?>
            <p class="director-exito" role="status"><?= e($mensaje) ?></p>
        <?php endif; ?>
        <?php if (!$errorPanel): require __DIR__.'/inicio_panel.php'; endif; ?>
        <?php if ($rol!=='jefe'): require __DIR__.'/planes_panel.php'; endif; ?>
        <?php if ($rol === 'estudiante'): ?>
            <section id="reglamento" class="reglamento-estudiante" aria-labelledby="titulo-reglamento">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 3h8l4 4v14H6zM14 3v5h4M9 12h6m-6 4h6"/></svg>
                <div>
                    <h2 id="titulo-reglamento">Reglamento de prácticas</h2>
                    <p>Consulta el documento de la UNDAC en PDF.</p>
                </div>
                <a href="./?documento=reglamento" target="_blank" rel="noopener" aria-label="Ver reglamento en una pestaña nueva">Ver reglamento</a>
            </section>
        <?php endif; ?>
        <?php require __DIR__.'/tramites_panel.php'; ?>
        <?php if ($errorPanel): ?>
            <p class="error" role="alert">El seguimiento de prácticas no está disponible en este momento.</p>
        <?php else: ?>
            <?php if ($rol === 'jefe'): ?>
                <section class="director-panel" aria-labelledby="asignacion">
                    <h2 id="asignacion">Asignar práctica</h2>
                    <form class="director-filtros flujo-form" method="post">
                        <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                        <?php foreach (['estudiante' => 'Estudiante', 'supervisor' => 'Supervisor'] as $tipo => $etiqueta): ?>
                            <label><?= e($etiqueta) ?>
                                <select name="<?= e($tipo) ?>" required>
                                    <option value="">Seleccionar</option>
                                    <?php foreach ($personas as $persona): ?>
                                        <?php if ($persona['rol'] === $tipo): ?>
                                            <option value="<?= (int) $persona['id'] ?>"><?= e($persona['nombre']) ?></option>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                        <?php endforeach; ?>
                        <label>Semestre<input name="semestre" placeholder="2026-B" maxlength="6" pattern="[0-9]{4}-[AaBb]" required></label>
                        <label>Empresa registrada
                            <select name="empresa_id">
                                <option value="">Ingresar otra empresa</option>
                                <?php foreach ($empresasActivas as $entidad): ?>
                                    <option value="<?= (int)$entidad['id'] ?>"><?= e($entidad['razon_social'].($entidad['ruc']?' · '.$entidad['ruc']:'')) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label id="otra-empresa">Otra empresa<input name="empresa" maxlength="180"></label>
                        <label>Fecha de inicio<input name="inicio" type="date" required></label>
                        <p>El sistema calcula el término previsto al cumplirse 85 días calendario.</p>
                        <div class="director-acciones"><button name="accion" value="asignar">Guardar asignación</button></div>
                    </form>
                </section>
            <?php endif; ?>
            <section class="director-panel" aria-labelledby="seguimiento">
                <h2 id="seguimiento"><?= e($perfil['seccion']) ?></h2>
                <?php if ($estadoFiltro !== ''): ?>
                    <p class="director-resultados">Estado: <?= e($estados[$estadoFiltro]) ?> · <a href="./#seguimiento">Ver todas</a></p>
                <?php endif; ?>
                <?php if (!$filtradas): ?>
                    <p class="director-vacio"><?= e($estadoFiltro === '' ? $perfil['vacio'] : 'No hay prácticas en este estado.') ?></p>
                <?php else: ?>
                    <ul class="director-practicas">
                        <?php foreach ($filtradas as $practica): ?>
                            <?php if ($rol === 'estudiante'): ?>
                                <?php require __DIR__ . '/practica_estudiante.php'; ?>
                                <?php continue; ?>
                            <?php endif; ?>
                            <li class="director-practica" id="practica-<?= (int)$practica['id'] ?>">
                                <div class="director-practica-titulo">
                                    <h3><?= e($practica['estudiante']) ?></h3>
                                    <span class="director-estado estado-<?= e($practica['estado']) ?>"><?= e($estados[$practica['estado']]) ?></span>
                                </div>
                                <dl>
                                    <div><dt>Semestre</dt><dd><?= e($practica['semestre']) ?></dd></div>
                                    <div><dt>Empresa</dt><dd><?= e($practica['empresa'] ?? 'Por definir') ?></dd></div>
                                    <?php if ($rol !== 'supervisor'): ?>
                                        <div><dt>Supervisor</dt><dd><?= e($practica['supervisor'] ?? 'Sin asignar') ?></dd></div>
                                    <?php endif; ?>
                                    <div><dt>Inicio</dt><dd><?= e($practica['fecha_inicio'] ?? 'Por definir') ?></dd></div>
                                    <div><dt>Término</dt><dd><?= e($practica['fecha_fin'] ?? 'Por definir') ?></dd></div>
                                    <div><dt>Horas registradas</dt><dd>
                                        <?= e((string) $practica['horas_registradas']) ?>
                                        <?php if ((float) $practica['horas_requeridas'] > 0): ?>
                                            de <?= e((string) $practica['horas_requeridas']) ?>
                                            <progress
                                                aria-label="Avance de horas"
                                                max="<?= e((string) $practica['horas_requeridas']) ?>"
                                                value="<?= min((float) $practica['horas_registradas'], (float) $practica['horas_requeridas']) ?>"
                                            ></progress>
                                        <?php endif; ?>
                                    </dd></div>
                                </dl>
                                <?php if ($rol === 'supervisor'): require __DIR__ . '/avances_practica.php'; endif; ?>
                                <?php require __DIR__ . '/acciones_practica.php'; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>
        <?php endif; ?>
        <?php endif; ?>
    </main>
</div>
</body>
</html>
