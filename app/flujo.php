<?php
declare(strict_types=1);

function consultaFlujo(PDO $pdo, string $sql, array $parametros = []): PDOStatement
{
    $consulta = $pdo->prepare($sql);
    $consulta->execute($parametros);
    return $consulta;
}

function campoFlujo(string $campo): string
{
    return is_string($_POST[$campo] ?? null) ? trim($_POST[$campo]) : '';
}

function fechaFlujo(string $valor): bool
{
    return preg_match('/^\d{4}-\d{2}-\d{2}$/D', $valor) === 1
        && checkdate((int) substr($valor, 5, 2), (int) substr($valor, 8, 2), (int) substr($valor, 0, 4));
}

function asignarPractica(PDO $pdo, int $jefe): void
{
    $alumno = (int) campoFlujo('estudiante');
    $supervisor = (int) campoFlujo('supervisor');
    $semestre = strtoupper(campoFlujo('semestre'));
    $empresa = campoFlujo('empresa');
    $inicio = campoFlujo('inicio');
    $empresaId = campoFlujo('empresa_id');
    if ($empresaId !== '') {
        $empresa = ctype_digit($empresaId) ? consultaFlujo($pdo,
            'SELECT razon_social FROM empresas WHERE id=? AND activo=1 FOR UPDATE',[$empresaId])->fetchColumn() : false;
        if (!$empresa) throw new DomainException('Selecciona una empresa activa.');
    }
    crearPractica($pdo, $jefe, $alumno, $supervisor, $semestre, $empresa, $inicio, null,
        $empresaId === '' ? null : (int)$empresaId);
}

function crearPractica(PDO $pdo, int $jefe, int $alumno, int $supervisor, string $semestre,
    string $empresa, string $inicio, ?int $solicitud = null, ?int $empresaId = null): void
{
    if (!preg_match('/^\d{4}-[AB]$/D', $semestre) || $empresa === '' || mb_strlen($empresa) > 180 ||
        !fechaFlujo($inicio) || $inicio < '1000-01-01' || $inicio > '9999-10-08') {
        throw new DomainException('Revisa el semestre, la empresa y la fecha de inicio.');
    }
    // El inicio cuenta como el primer día de los 85 días calendario.
    $fin = (new DateTimeImmutable($inicio))->modify('+84 days')->format('Y-m-d');

    $personas = consultaFlujo($pdo, 'SELECT id, rol FROM usuarios WHERE id IN (?, ?) AND activo = 1 ORDER BY id FOR UPDATE',
        [$alumno, $supervisor])->fetchAll(PDO::FETCH_KEY_PAIR);
    if (($personas[$alumno] ?? '') !== 'estudiante' || ($personas[$supervisor] ?? '') !== 'supervisor') {
        throw new DomainException('Selecciona un estudiante y un supervisor activos.');
    }
    validarPeriodoLibre($pdo, $alumno, $semestre, $solicitud);

    consultaFlujo($pdo, 'INSERT INTO semestres (codigo) VALUES (?) ON DUPLICATE KEY UPDATE codigo = VALUES(codigo)', [$semestre]);
    consultaFlujo($pdo, "INSERT INTO practicas
        (estudiante_id, supervisor_id, semestre, empresa, fecha_inicio, fecha_fin, estado, asignada_por, solicitud_id, empresa_id)
        VALUES (?, ?, ?, ?, ?, ?, 'en_practicas', ?, ?, ?)",
        [$alumno, $supervisor, $semestre, $empresa, $inicio, $fin, $jefe, $solicitud, $empresaId]);
    $destino='./#practica-'.$pdo->lastInsertId();
    $nombre=consultaFlujo($pdo,'SELECT nombre FROM usuarios WHERE id=?',[$alumno])->fetchColumn();
    notificar($pdo,$alumno,'Práctica asignada',$empresa.' · '.$semestre.' · Consulta tu supervisor y fecha de inicio.',$destino);
    notificar($pdo,$supervisor,'Nuevo estudiante asignado',$nombre.' · '.$empresa.' · '.$semestre,$destino);
}

function registrarHoras(PDO $pdo, array $practica): void
{
    if (asistenciaActiva($pdo)) throw new DomainException('Registra la jornada desde Asistencia y anexos.');
    $fecha = campoFlujo('fecha');
    $horas = campoFlujo('horas');
    $actividad = campoFlujo('actividad');
    $hoy = new DateTimeImmutable('today', new DateTimeZone('America/Lima'));
    if ($practica['estado'] !== 'en_practicas' || !fechaFlujo($fecha) || $fecha > $hoy->format('Y-m-d') ||
        ($practica['fecha_inicio'] !== null && $fecha < $practica['fecha_inicio']) ||
        ($practica['fecha_fin'] !== null && $fecha > $practica['fecha_fin']) ||
        !preg_match('/^\d{1,2}(\.\d{1,2})?$/D', $horas) || (float) $horas <= 0 ||
        (float) $horas > 24 || $actividad === '' || mb_strlen($actividad) > 255) {
        throw new DomainException('Revisa la fecha de la actividad y registra entre 0,01 y 24 horas.');
    }
    if (consultaFlujo($pdo, 'SELECT id FROM registros_horas WHERE practica_id = ? AND fecha = ?', [$practica['id'], $fecha])->fetchColumn()) {
        throw new DomainException('Ya registraste horas para esa fecha.');
    }
    consultaFlujo($pdo, 'INSERT INTO registros_horas (practica_id, fecha, horas, actividad) VALUES (?, ?, ?, ?)',
        [$practica['id'], $fecha, $horas, $actividad]);
    consultaFlujo($pdo, 'UPDATE practicas SET horas_registradas = horas_registradas + ? WHERE id = ?', [$horas, $practica['id']]);
}

function limiteInforme(string $fecha, int $dias): string
{
    $inicio = new DateTimeImmutable(substr($fecha, 0, 10), new DateTimeZone('America/Lima'));
    return $inicio->modify("+$dias days")->format('Y-m-d');
}

function plazoEstudiante(array $practica): ?string
{
    if ($practica['informe_final_id'] === null && $practica['fecha_fin']) {
        return limiteInforme($practica['fecha_fin'], 30);
    }
    return !empty($practica['observado_en']) ? limiteInforme($practica['observado_en'], 15) : null;
}

function puedeEnviarInforme(array $practica): bool
{
    $hoy = new DateTimeImmutable('today', new DateTimeZone('America/Lima'));
    return $practica['estado'] === 'en_practicas' && $practica['supervisor_id'] !== null &&
        $practica['fecha_fin'] !== null && $practica['fecha_fin'] <= $hoy->format('Y-m-d') &&
        (float) $practica['horas_registradas'] >= (float) $practica['horas_requeridas'];
}

function leerPdfInforme(string $campo = 'informe'): string
{
    $archivo = $_FILES[$campo] ?? [];
    if (($archivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($archivo['tmp_name']) ||
        $archivo['size'] > 2_000_000 || (new finfo(FILEINFO_MIME_TYPE))->file($archivo['tmp_name']) !== 'application/pdf') {
        throw new DomainException('Selecciona un archivo PDF de hasta 2 MB.');
    }
    $contenido = file_get_contents($archivo['tmp_name']);
    if ($contenido === false || !str_starts_with($contenido, '%PDF-')) {
        throw new DomainException('No se pudo leer el archivo PDF.');
    }
    return $contenido;
}

function enviarInforme(PDO $pdo, array $practica): void
{
    if (!puedeEnviarInforme($practica)) {
        throw new DomainException('El informe final se envía desde la fecha de término, con supervisor asignado y la meta de horas cumplida cuando exista.');
    }
    $zona = new DateTimeZone('America/Lima');
    $hoy = new DateTimeImmutable('today', $zona);
    $informe = $practica['informe_final_id'];
    if ($informe === null && $hoy->format('Y-m-d') > limiteInforme($practica['fecha_fin'], 30)) {
        throw new DomainException('El plazo de 30 días para presentar el informe final venció. Comunícate con Jefatura.');
    }
    if ($informe !== null) {
        $observadoEn = consultaFlujo($pdo, "SELECT r.revisado_en FROM revisiones_informe r
            JOIN versiones_informe v ON v.id = r.version_id WHERE v.informe_id = ? AND r.decision = 'observado'
            ORDER BY r.id DESC LIMIT 1", [$informe])->fetchColumn();
        if ($observadoEn && $hoy->format('Y-m-d') > limiteInforme($observadoEn, 15)) {
            throw new DomainException('El plazo de 15 días para corregir el informe venció. Comunícate con Jefatura.');
        }
    }
    $contenido = leerPdfInforme();
    $adjuntos = [
        'ficha_control' => leerPdfInforme('ficha_control'),
        'certificacion_empresa' => leerPdfInforme('certificacion_empresa'),
    ];
    if ($informe === null) {
        consultaFlujo($pdo, "INSERT INTO informes (practica_id, tipo, estado) VALUES (?, 'final', 'en_supervision')", [$practica['id']]);
        $informe = $pdo->lastInsertId();
    } else {
        $actualizado = consultaFlujo($pdo, "UPDATE informes SET estado = 'en_supervision' WHERE id = ? AND estado = 'observado'", [$informe]);
        if ($actualizado->rowCount() !== 1) {
            throw new DomainException('Este informe ya está en revisión o fue aprobado.');
        }
    }

    $version = guardarVersionInforme($pdo, (int) $informe, $contenido, 'informe-final.pdf');
    $guardarAdjunto = $pdo->prepare('INSERT INTO adjuntos_informe_final (version_id, tipo, contenido) VALUES (?, ?, ?)');
    foreach ($adjuntos as $tipo => $pdf) {
        $guardarAdjunto->bindValue(1, $version);
        $guardarAdjunto->bindValue(2, $tipo);
        $guardarAdjunto->bindValue(3, $pdf, PDO::PARAM_LOB);
        $guardarAdjunto->execute();
    }
    consultaFlujo($pdo, "UPDATE practicas SET informe_final_id = ?, estado = 'en_revision', revision_desde = CURRENT_DATE WHERE id = ?",
        [$informe, $practica['id']]);
}

function guardarVersionInforme(PDO $pdo, int $informe, string $contenido, string $nombre): string
{
    $numero = (int) consultaFlujo($pdo, 'SELECT COALESCE(MAX(version), 0) FROM versiones_informe WHERE informe_id = ?', [$informe])->fetchColumn() + 1;
    consultaFlujo($pdo, 'INSERT INTO versiones_informe (informe_id, version, archivo_ruta) VALUES (?, ?, ?)',
        [$informe, $numero, $nombre]);
    $version = $pdo->lastInsertId();
    $guardar = $pdo->prepare('INSERT INTO archivos_informe (version_id, contenido) VALUES (?, ?)');
    $guardar->bindValue(1, $version);
    $guardar->bindValue(2, $contenido, PDO::PARAM_LOB);
    $guardar->execute();
    return $version;
}

function enviarAvance(PDO $pdo, array $practica): void
{
    $mes = campoFlujo('mes');
    $hoy = (new DateTimeImmutable('today', new DateTimeZone('America/Lima')))->format('Y-m-d');
    if (!in_array($mes, ['1', '2'], true) || $practica['supervisor_id'] === null ||
        $practica['estado'] !== 'en_practicas' || $practica['fecha_inicio'] === null || $practica['fecha_inicio'] > $hoy) {
        throw new DomainException('Puedes enviar avances durante una práctica iniciada y con supervisor asignado.');
    }
    $informe = consultaFlujo($pdo, "SELECT id, estado FROM informes WHERE practica_id = ? AND tipo = 'mensual' AND numero_mes = ?",
        [$practica['id'], $mes])->fetch();
    if ($informe && $informe['estado'] !== 'observado') {
        throw new DomainException('Este avance ya está en revisión o fue aceptado.');
    }
    $contenido = leerPdfInforme();
    if ($informe) {
        $id = (int) $informe['id'];
        consultaFlujo($pdo, "UPDATE informes SET estado = 'en_supervision' WHERE id = ?", [$id]);
    } else {
        consultaFlujo($pdo, "INSERT INTO informes (practica_id, tipo, numero_mes, estado) VALUES (?, 'mensual', ?, 'en_supervision')",
            [$practica['id'], $mes]);
        $id = (int) $pdo->lastInsertId();
    }
    guardarVersionInforme($pdo, $id, $contenido, 'avance-mes-' . $mes . '.pdf');
}

function revisarAvance(PDO $pdo, array $practica, int $supervisor, bool $observar): void
{
    $avance = consultaFlujo($pdo, "SELECT i.id, v.id AS version_id FROM informes i
        JOIN versiones_informe v ON v.informe_id = i.id
        WHERE i.id = ? AND i.practica_id = ? AND i.tipo = 'mensual' AND i.estado = 'en_supervision'
        ORDER BY v.version DESC LIMIT 1", [campoFlujo('informe_id'), $practica['id']])->fetch();
    if (!$avance || (string) $avance['version_id'] !== campoFlujo('version')) {
        throw new DomainException('El avance cambió. Actualiza la página para revisar la versión vigente.');
    }
    $comentario = campoFlujo('comentario');
    if (mb_strlen($comentario) > 2000 || ($observar && $comentario === '')) {
        throw new DomainException('Escribe una observación de hasta 2000 caracteres.');
    }
    $estado = $observar ? 'observado' : 'aprobado';
    consultaFlujo($pdo, 'INSERT INTO revisiones_informe (version_id, revisor_id, decision, comentario) VALUES (?, ?, ?, ?)',
        [$avance['version_id'], $supervisor, $estado, $comentario === '' ? null : $comentario]);
    consultaFlujo($pdo, 'UPDATE informes SET estado = ? WHERE id = ?', [$estado, $avance['id']]);
}

function revisarInforme(PDO $pdo, array $practica, array $usuario, string $accion): void
{
    $supervisor = $usuario['rol'] === 'supervisor';
    $estadoEsperado = $supervisor ? 'en_supervision' : 'en_jefatura';
    $informe = $practica['informe_final_id'];
    $version = consultaFlujo($pdo, 'SELECT v.id FROM informes i JOIN versiones_informe v ON v.informe_id = i.id
        WHERE i.id = ? AND i.estado = ? ORDER BY v.version DESC LIMIT 1', [$informe, $estadoEsperado])->fetchColumn();
    if (!$version || (string) $version !== campoFlujo('version')) {
        throw new DomainException('El informe cambió. Actualiza el panel y revisa la versión vigente.');
    }
    if ($accion !== 'observar') {
        $adjuntos = consultaFlujo($pdo, 'SELECT COUNT(*) FROM adjuntos_informe_final WHERE version_id = ?', [$version])->fetchColumn();
        if ((int) $adjuntos !== 2) {
            throw new DomainException('El informe debe incluir la ficha de control visada y la certificación de la empresa.');
        }
    }
    if ($accion === 'remitir_expediente' && !consultaFlujo($pdo,
        "SELECT r.id FROM revisiones_informe r JOIN usuarios u ON u.id = r.revisor_id
         WHERE r.version_id = ? AND r.decision = 'aprobado' AND u.rol = 'supervisor' LIMIT 1", [$version])->fetchColumn()) {
        throw new DomainException('El expediente requiere la aprobación del docente asesor. Devuélvelo para completar la revisión.');
    }

    if ($accion === 'remitir_expediente') {
        $pago = pagosActivos($pdo) ? consultaFlujo($pdo,'SELECT version FROM pagos_certificado WHERE practica_id=?',[$practica['id']])->fetchColumn() : false;
        if (!$pago || (string)$pago !== campoFlujo('version_pago')) {
            throw new DomainException('Para remitir el expediente, revisa el comprobante vigente del certificado.');
        }
    }
    $comentario = campoFlujo('comentario');
    if (mb_strlen($comentario) > 2000 || ($accion === 'observar' && $comentario === '')) {
        throw new DomainException('Escribe una observación de hasta 2000 caracteres.');
    }
    [$decision, $estadoInforme, $estadoPractica] = match ($accion) {
        'observar' => ['observado', 'observado', 'en_practicas'],
        'aprobar_asesor' => ['aprobado', 'en_jefatura', 'en_revision'],
        'remitir_expediente' => ['remitido', 'aprobado', 'aprobado'],
    };
    consultaFlujo($pdo, 'INSERT INTO revisiones_informe (version_id, revisor_id, decision, comentario) VALUES (?, ?, ?, ?)',
        [$version, $usuario['id'], $decision, $comentario === '' ? null : $comentario]);
    consultaFlujo($pdo, 'UPDATE informes SET estado = ? WHERE id = ?', [$estadoInforme, $informe]);
    consultaFlujo($pdo, 'UPDATE practicas SET estado = ?, revision_desde = IF(? = ?, CURRENT_DATE, NULL) WHERE id = ?',
        [$estadoPractica, $estadoPractica, 'en_revision', $practica['id']]);
    if ($accion === 'remitir_expediente') {
        consultaFlujo($pdo, 'INSERT INTO avisos_informe_final (informe_id, estudiante_id, jefe_id) VALUES (?, ?, ?)',
            [$informe, $practica['estudiante_id'], $usuario['id']]);
    }
}

function procesarFlujo(array $usuario): void
{
    $acciones = [
        'jefe' => ['asignar', 'remitir_expediente', 'observar'],
        'supervisor' => ['aprobar_asesor', 'observar', 'aceptar_avance', 'observar_avance', 'aprobar_plan', 'observar_plan'],
        'director' => ['expedir_certificado'],
        'estudiante' => ['registrar_pago', 'registrar_horas', 'enviar_informe', 'enviar_avance', 'enviar_plan'],
    ];
    foreach (ACCIONES_ASISTENCIA as $rolAsistencia=>$permitidas) {
        $acciones[$rolAsistencia]=array_merge($acciones[$rolAsistencia],$permitidas);
    }
    $accion = campoFlujo('accion');
    if ($accion !== 'tramite' && !in_array($accion, $acciones[$usuario['rol']] ?? [], true)) {
        http_response_code(403);
        throw new DomainException('Esta acción no está disponible para tu rol.');
    }

    $pdo = database();
    $pdo->beginTransaction();
    try {
        $rol = $usuario['rol'];
        $vigente = consultaFlujo($pdo, 'SELECT rol FROM usuarios WHERE id = ? AND activo = 1', [$usuario['id']])->fetchColumn();
        if ($vigente !== $rol) {
            throw new DomainException('Tu acceso cambió. Vuelve a iniciar sesión.');
        }
        if ($accion === 'tramite') {
            procesarTramite($pdo, $usuario);
        } elseif ($accion === 'asignar') {
            asignarPractica($pdo, (int) $usuario['id']);
        } else {
            $sql = 'SELECT * FROM practicas WHERE id = ?';
            $parametros = [campoFlujo('practica')];
            if ($rol === 'supervisor' || $rol === 'estudiante') {
                $sql .= $rol === 'supervisor' ? ' AND supervisor_id = ?' : ' AND estudiante_id = ?';
                $parametros[] = $usuario['id'];
            }
            $practica = consultaFlujo($pdo, $sql . ' FOR UPDATE', $parametros)->fetch();
            if (!$practica) {
                http_response_code(404);
                throw new DomainException('La práctica no está disponible para tu cuenta.');
            }
            if (in_array($accion,ACCIONES_ASISTENCIA[$rol]??[],true)) {
                procesarAsistencia($pdo,$practica,(int)$usuario['id'],$accion);
            } else match ($accion) {
                'enviar_plan', 'aprobar_plan', 'observar_plan' => procesarPlan($pdo, $practica, (int)$usuario['id'], $accion),
                'registrar_pago' => registrarPagoCertificado($pdo, $practica),
                'registrar_horas' => registrarHoras($pdo, $practica),
                'enviar_informe' => enviarInforme($pdo, $practica),
                'enviar_avance' => enviarAvance($pdo, $practica),
                'aceptar_avance', 'observar_avance' => revisarAvance($pdo, $practica, (int) $usuario['id'], $accion === 'observar_avance'),
                'expedir_certificado' => expedirCertificado($pdo, $practica, (int) $usuario['id']),
                default => revisarInforme($pdo, $practica, $usuario, $accion),
            };
            avisarPractica($pdo,$practica,$accion,$usuario);
        }
        $pdo->commit();
    } catch (Throwable $exception) {
        $pdo->rollBack();
        throw $exception;
    }
}

function expedirCertificado(PDO $pdo, array $practica, int $director): void
{
    if (campoFlujo('ejemplar_impreso') !== '1') {
        throw new DomainException('Confirma la recepción del ejemplar impreso antes de expedir el certificado.');
    }
    if (!consultaFlujo($pdo, "SELECT i.id FROM informes i
        JOIN avisos_informe_final a ON a.informe_id = i.id AND a.estudiante_id = ?
        JOIN versiones_informe v ON v.informe_id = i.id
        JOIN revisiones_informe r ON r.version_id = v.id AND r.decision = 'aprobado'
        JOIN usuarios u ON u.id = r.revisor_id AND u.rol = 'supervisor'
        WHERE i.id = ? AND i.practica_id = ? AND i.tipo = 'final' AND i.estado = 'aprobado'
        AND v.version = (SELECT MAX(ultima.version) FROM versiones_informe ultima WHERE ultima.informe_id = i.id)",
        [$practica['estudiante_id'], $practica['informe_final_id'], $practica['id']])->fetchColumn()) {
        throw new DomainException('Solo puedes certificar un expediente aprobado por el asesor y remitido a Dirección.');
    }
    if (consultaFlujo($pdo,'SELECT id FROM constancias WHERE practica_id=?',[$practica['id']])->fetchColumn()) return;
    if (!pagosActivos($pdo) || !consultaFlujo($pdo,'SELECT 1 FROM pagos_certificado WHERE practica_id=?',[$practica['id']])->fetchColumn()) {
        throw new DomainException('Falta el comprobante de pago del certificado.');
    }
    $insertada=consultaFlujo($pdo, 'INSERT INTO constancias (practica_id, emitida_por, codigo) VALUES (?, ?, ?)
        ON DUPLICATE KEY UPDATE id = id', [$practica['id'], $director, 'SGPP-' . $practica['id']]);
    if ($insertada->rowCount()===1) {
        notificar($pdo,(int)$practica['estudiante_id'],'Certificado disponible',
            'Dirección expidió tu certificado de prácticas en '.$practica['empresa'].'.',
            './#practica-'.$practica['id'],(int)$practica['informe_final_id']);
    }
}

function descargarInforme(array $usuario, string $version, ?string $adjunto = null): never
{
    $condicion = match ($usuario['rol']) {
        'director' => "i.tipo = 'final' AND i.estado = 'aprobado'",
        'jefe' => "i.tipo = 'final' AND i.estado IN ('en_jefatura', 'aprobado')",
        'supervisor' => 'p.supervisor_id = ?',
        'estudiante' => 'p.estudiante_id = ?',
        default => '1 = 0',
    };
    $parametros = [$version];
    if (in_array($usuario['rol'], ['estudiante', 'supervisor'], true)) {
        $parametros[] = $usuario['id'];
    }
    $origen = $adjunto === null ? 'archivos_informe a' : 'adjuntos_informe_final a';
    $filtroAdjunto = $adjunto === null ? '' : ' AND a.tipo = ?';
    if ($adjunto !== null) {
        $parametros[] = $adjunto;
    }
    $archivo = consultaFlujo(database(),
        "SELECT a.contenido, v.archivo_ruta FROM {$origen}
         JOIN versiones_informe v ON v.id = a.version_id
         JOIN informes i ON i.id = v.informe_id
         JOIN practicas p ON p.id = i.practica_id
         WHERE v.id = ? AND {$condicion}{$filtroAdjunto}", $parametros)->fetch();
    if (!$archivo) {
        http_response_code(404);
        exit('Informe no disponible.');
    }
    header('Content-Type: application/pdf');
    header('X-Content-Type-Options: nosniff');
    $nombre = in_array($archivo['archivo_ruta'], ['avance-mes-1.pdf', 'avance-mes-2.pdf'], true)
        ? $archivo['archivo_ruta'] : 'informe-final.pdf';
    if ($adjunto !== null) {
        $nombre = $adjunto . '.pdf';
    }
    header('Content-Disposition: attachment; filename="' . $nombre . '"');
    echo $archivo['contenido'];
    exit;
}
