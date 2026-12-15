<?php
declare(strict_types=1);

if (($user['rol'] ?? null) !== 'director') {
    http_response_code(404);
    exit;
}

$avisos = [];
$practicas = [];
$errorBandeja = false;
$errorSeguimiento = false;
$estados = [
    'sin_asignar' => 'Pendiente de asignación',
    'en_practicas' => 'En prácticas',
    'en_revision' => 'En revisión',
    'aprobado' => 'Informe aprobado',
];

try {
    $db = database();
    $versionPago = pagosActivos($db) ? '(SELECT pc.version FROM pagos_certificado pc WHERE pc.practica_id=p.id)' : 'NULL';
    $avisos = consultaFlujo($db,
        'SELECT aviso.informe_id, aviso.estudiante_id, aviso.aprobado_en, estudiante.nombre AS estudiante, jefe.nombre AS jefe,
                p.id AS practica_id, p.semestre, c.id AS certificado_id, ' . $versionPago . ' AS version_pago,
                EXISTS (SELECT 1 FROM revisiones_informe r
                    JOIN usuarios asesor ON asesor.id = r.revisor_id AND asesor.rol = \'supervisor\'
                    JOIN versiones_informe vf ON vf.id = r.version_id
                    WHERE vf.informe_id = aviso.informe_id AND r.decision = \'aprobado\'
                    AND vf.version = (SELECT MAX(ultima.version) FROM versiones_informe ultima WHERE ultima.informe_id = aviso.informe_id)
                ) AS aprobado_por_asesor,
                (SELECT v.id FROM versiones_informe v WHERE v.informe_id = aviso.informe_id
                 ORDER BY v.version DESC LIMIT 1) AS version_id
         FROM avisos_informe_final AS aviso
         JOIN usuarios AS estudiante ON estudiante.id = aviso.estudiante_id
         JOIN usuarios AS jefe ON jefe.id = aviso.jefe_id
         LEFT JOIN practicas p ON p.informe_final_id = aviso.informe_id AND p.estudiante_id = aviso.estudiante_id
         LEFT JOIN constancias c ON c.practica_id = p.id
         ORDER BY (aviso.informe_id=?) DESC, aviso.aprobado_en DESC, aviso.id DESC',
        [(int)($_GET['expediente']??0)]
    )->fetchAll();
} catch (PDOException $exception) {
    error_log('SGPP: error en bandeja del Director (' . $exception->getCode() . ')');
    http_response_code(503);
    $errorBandeja = true;
}

try {
    $practicas = database()->query(
        'SELECT p.*, alumno.nombre AS estudiante, supervisor.nombre AS supervisor,
                jefe.nombre AS jefe, aviso.aprobado_en
         FROM practicas AS p
         JOIN usuarios AS alumno ON alumno.id = p.estudiante_id
         LEFT JOIN usuarios AS supervisor ON supervisor.id = p.supervisor_id
         LEFT JOIN avisos_informe_final AS aviso
             ON aviso.informe_id = p.informe_final_id AND aviso.estudiante_id = p.estudiante_id
         LEFT JOIN usuarios AS jefe ON jefe.id = aviso.jefe_id
         ORDER BY p.semestre DESC, alumno.nombre, p.id'
    )->fetchAll();
} catch (PDOException $exception) {
    error_log('SGPP: error en seguimiento de Dirección (' . $exception->getCode() . ')');
    http_response_code(503);
    $errorSeguimiento = true;
}

$opciones = [];
foreach (['semestre', 'empresa', 'supervisor'] as $campo) {
    $opciones[$campo] = array_values(array_unique(array_filter(array_column($practicas, $campo))));
    sort($opciones[$campo], SORT_NATURAL | SORT_FLAG_CASE);
}
$opciones['estado'] = array_keys($estados);
$filtros = [];
foreach ($opciones as $campo => $valores) {
    $valor = $_GET[$campo] ?? '';
    $filtros[$campo] = in_array($valor, $valores, true) ? $valor : '';
}

$filtradas = array_filter($practicas, static function (array $practica) use ($filtros): bool {
    foreach ($filtros as $campo => $valor) {
        if ($valor !== '' && $practica[$campo] !== $valor) {
            return false;
        }
    }
    return true;
});

if (($_GET['exportar'] ?? '') === 'csv' && !$errorSeguimiento) {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="seguimiento-sgpp.csv"');
    $salida = fopen('php://output', 'w');
    fwrite($salida, "\xEF\xBB\xBF");
    fputcsv($salida, ['Estudiante', 'Semestre', 'Empresa', 'Supervisor', 'Inicio', 'Fin', 'Horas registradas', 'Horas requeridas', 'Estado'], ';', '"', '');
    foreach ($filtradas as $practica) {
        $fila = [
            $practica['estudiante'], $practica['semestre'], $practica['empresa'] ?? '',
            $practica['supervisor'] ?? '', $practica['fecha_inicio'] ?? '', $practica['fecha_fin'] ?? '',
            str_replace('.', ',', (string) $practica['horas_registradas']),
            str_replace('.', ',', (string) $practica['horas_requeridas']),
            $estados[$practica['estado']],
        ];
        // Evita que Excel interprete datos de texto como fórmulas.
        $fila = array_map(static fn (string $valor): string =>
            preg_match('/^(?:[\x00-\x20]*[=+@-]|[\t\r\n])/u', $valor) ? "'" . $valor : $valor, $fila);
        fputcsv($salida, $fila, ';', '"', '');
    }
    fclose($salida);
    exit;
}

$totales = array_fill_keys(array_keys($estados), 0);
$alertas = [];
$fichas = [];
$hoy = new DateTimeImmutable('today', new DateTimeZone('America/Lima'));
$finProximo = $hoy->modify('+7 days')->format('Y-m-d');
$revisionDemorada = $hoy->modify('-5 days')->format('Y-m-d');
foreach ($practicas as $practica) {
    if ($practica['informe_final_id'] !== null) {
        $fichas[$practica['informe_final_id']][$practica['estudiante_id']] = $practica['id'];
    }
    if ($filtros['semestre'] !== '' && $practica['semestre'] !== $filtros['semestre']) {
        continue;
    }
    $totales[$practica['estado']]++;
    if ($practica['estado'] === 'sin_asignar' && $practica['supervisor_id'] === null) {
        $alertas[] = [$practica, 'Pendiente de asignar supervisor'];
    }
    if ($practica['estado'] === 'en_practicas' && $practica['fecha_fin'] !== null &&
        $practica['fecha_fin'] <= $finProximo && $practica['horas_requeridas'] !== null &&
        (float) $practica['horas_registradas'] < (float) $practica['horas_requeridas']) {
        $alertas[] = [$practica, 'Fecha de término próxima o vencida con horas pendientes'];
    }
    if ($practica['estado'] === 'en_revision' && $practica['revision_desde'] !== null &&
        $practica['revision_desde'] <= $revisionDemorada) {
        $alertas[] = [$practica, 'Informe en revisión desde hace al menos cinco días'];
    }
}
$etiquetas = ['semestre' => 'Semestre', 'empresa' => 'Empresa', 'supervisor' => 'Supervisor', 'estado' => 'Estado'];
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Dirección | SGPP</title>
    <link rel="stylesheet" href="assets/styles.css?v=7">
    <link rel="stylesheet" href="assets/director.css?v=16">
    <link rel="stylesheet" href="assets/tramites.css">
    <link rel="stylesheet" href="assets/panel.css?v=1">
    <link rel="stylesheet" href="assets/notificaciones.css?v=1">
    <script src="assets/tema.js"></script>
    <link rel="stylesheet" href="assets/inicio.css?v=2">
    <script src="assets/panel.js?v=13" defer></script>
</head>
<body class="director">
<?php require __DIR__ . '/barra_panel.php'; ?>
<div class="director-layout">
<aside class="director-lateral">
    <nav aria-label="Secciones del panel">
        <a href="#panel">Vista general</a>
        <a href="#tramites">Solicitudes y cartas</a>
        <a href="#notificaciones">Expedientes finales</a>
        <?php if (!$errorSeguimiento): ?>
            <a href="#alertas">Alertas de seguimiento</a>
            <a href="#seguimiento">Estudiantes y reportes</a>
        <?php endif; ?>
    </nav>
</aside>
<main class="director-contenido" id="panel">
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
    <?php if ($errorSeguimiento): ?>
        <p class="error" role="alert">El seguimiento de prácticas no está disponible en este momento.</p>
    <?php else: ?>
        <?php require __DIR__.'/inicio_panel.php'; ?>
    <?php endif; ?>
    <?php require __DIR__.'/tramites_panel.php'; ?>
    <div class="director-actividad">
    <section class="director-panel" aria-labelledby="notificaciones">
    <h2 id="notificaciones">Expedientes finales</h2>
    <?php if ($errorBandeja): ?>
        <p class="error" role="alert">La bandeja no está disponible en este momento.</p>
    <?php elseif (!$avisos): ?>
        <div class="director-vacio">
            <h3>Aún no hay expedientes</h3>
            <p>Las aprobaciones de informes finales aparecerán aquí.</p>
        </div>
    <?php else: ?>
        <ul class="director-avisos">
            <?php foreach (array_slice($avisos, 0, 10) as $aviso): ?>
                <li id="expediente-<?= (int)$aviso['informe_id'] ?>">
                    <time datetime="<?= e(str_replace(' ', 'T', $aviso['aprobado_en'])) ?>"><?= e(date('d/m/Y H:i', strtotime($aviso['aprobado_en']))) ?></time>
                    <h3>Informe final de <?= e($aviso['estudiante']) ?></h3>
                    <p>Remitido por <?= e($aviso['jefe']) ?> · Informe #<?= (int) $aviso['informe_id'] ?></p>
                    <?php $ficha = $fichas[$aviso['informe_id']][$aviso['estudiante_id']] ?? null; ?>
                    <?php if ($ficha !== null): ?>
                        <a href="?ficha=<?= (int) $ficha ?>#practica-<?= (int) $ficha ?>">Ver ficha</a>
                    <?php endif; ?>
                    <?php if ($aviso['version_id'] !== null): ?>
                        <a href="?informe=<?= (int) $aviso['version_id'] ?>">Descargar PDF</a>
                    <?php endif; ?>
                    <?php if ($aviso['version_pago']): ?>
                        <a href="?pago_certificado=<?= (int)$aviso['practica_id'] ?>">Ver comprobante del certificado</a>
                    <?php endif; ?>
                    <?php if ($aviso['certificado_id']): ?>
                        <a href="?certificado=<?= (int) $aviso['practica_id'] ?>">Ver certificado</a>
                    <?php elseif ($aviso['practica_id'] && $aviso['aprobado_por_asesor'] && !$aviso['version_pago']): ?>
                        <p>Pendiente del comprobante del certificado del estudiante.</p>
                    <?php elseif ($aviso['practica_id'] && $aviso['aprobado_por_asesor']): ?>
                        <form method="post" class="flujo-form">
                            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                            <input type="hidden" name="practica" value="<?= (int) $aviso['practica_id'] ?>">
                            <label class="director-confirmacion"><input type="checkbox" name="ejemplar_impreso" value="1" required> Recibí el ejemplar impreso del informe aprobado.</label>
                            <div class="director-acciones"><button name="accion" value="expedir_certificado">Expedir certificado</button></div>
                        </form>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
    </section>
    <?php if (!$errorSeguimiento): ?>
        <section class="director-panel" aria-labelledby="alertas">
            <h2 id="alertas">Alertas de seguimiento</h2>
            <?php if ($alertas): ?>
                <ul class="director-avisos">
                    <?php foreach ($alertas as [$practica, $mensaje]): ?>
                        <li><strong><?= e($practica['estudiante']) ?></strong><p><?= e($mensaje) ?></p>
                            <a href="?ficha=<?= (int) $practica['id'] ?>#practica-<?= (int) $practica['id'] ?>">Ver ficha</a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <p class="director-vacio">No hay alertas de seguimiento.</p>
            <?php endif; ?>
        </section>
    <?php endif; ?>
    </div>
    <?php if (!$errorSeguimiento): ?>
        <section class="director-panel director-seguimiento" aria-labelledby="seguimiento">
            <h2 id="seguimiento">Seguimiento de estudiantes</h2>
            <form class="director-filtros" method="get" action="./#seguimiento">
                <?php foreach ($etiquetas as $campo => $etiqueta): ?>
                    <label><?= e($etiqueta) ?>
                        <select name="<?= e($campo) ?>">
                            <option value="">Todos</option>
                            <?php foreach ($opciones[$campo] as $opcion): ?>
                                <option value="<?= e($opcion) ?>" <?= $filtros[$campo] === $opcion ? 'selected' : '' ?>><?= e($campo === 'estado' ? $estados[$opcion] : $opcion) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                <?php endforeach; ?>
                <div class="director-acciones">
                    <button type="submit">Filtrar</button>
                    <a href="?<?= e(http_build_query($filtros + ['exportar' => 'csv'])) ?>">Exportar CSV para Excel</a>
                    <?php if (array_filter($filtros)): ?>
                        <a class="director-limpiar" href="./#seguimiento">Limpiar filtros</a>
                    <?php endif; ?>
                </div>
            </form>
            <p class="director-resultados"><?= count($filtradas) ?> <?= count($filtradas) === 1 ? 'práctica encontrada' : 'prácticas encontradas' ?></p>
            <?php if (!$filtradas): ?>
                <p class="director-vacio">No hay prácticas para mostrar con estos filtros.</p>
            <?php else: ?>
                <div class="director-tabla" tabindex="0" role="region" aria-label="Seguimiento de estudiantes">
                    <table>
                        <thead><tr><th scope="col">Estudiante</th><th scope="col">Semestre</th><th scope="col">Empresa</th><th scope="col">Supervisor</th><th scope="col">Horas</th><th scope="col">Estado</th></tr></thead>
                        <tbody>
                            <?php foreach ($filtradas as $practica): ?>
                                <tr id="practica-<?= (int) $practica['id'] ?>">
                                    <th scope="row">
                                        <details <?= ($_GET['ficha'] ?? '') === (string) $practica['id'] ? 'open' : '' ?>>
                                            <summary><?= e($practica['estudiante']) ?></summary>
                                            <p>Inicio: <?= e($practica['fecha_inicio'] ?? 'Por definir') ?><br>Fin: <?= e($practica['fecha_fin'] ?? 'Por definir') ?></p>
                                            <?php if ($practica['jefe'] !== null): ?>
                                                <p>Remitió: <?= e($practica['jefe']) ?><br>Fecha de remisión: <?= e($practica['aprobado_en']) ?></p>
                                            <?php endif; ?>
                                        </details>
                                    </th>
                                    <td><?= e($practica['semestre']) ?></td>
                                    <td><?= e($practica['empresa'] ?? 'Por definir') ?></td>
                                    <td><?= e($practica['supervisor'] ?? 'Sin asignar') ?></td>
                                    <td><?= e((string) $practica['horas_registradas']) ?><?= $practica['horas_requeridas'] === null ? '' : ' / ' . e((string) $practica['horas_requeridas']) ?></td>
                                    <td><span class="director-estado estado-<?= e($practica['estado']) ?>"><?= e($estados[$practica['estado']]) ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</main>
</div>
</body>
</html>
