<?php
declare(strict_types=1);

function tramitesDisponibles(PDO $pdo): bool
{
    return (bool) $pdo->query("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE()
        AND table_name='tramites_practica'")->fetchColumn();
}

function validarPeriodoLibre(PDO $pdo, int $alumno, string $periodo, ?int $solicitud): void
{
    $anterior = substr($periodo, 0, 5) . (str_ends_with($periodo, 'A') ? 'I' : 'II');
    if (consultaFlujo($pdo, 'SELECT id FROM practicas WHERE estudiante_id=? AND semestre IN (?,?) LIMIT 1 FOR UPDATE',
        [$alumno,$periodo,$anterior])->fetchColumn()) {
        throw new DomainException('El estudiante ya tiene una práctica registrada en ese semestre.');
    }
    if (!$solicitud && tramitesDisponibles($pdo) && consultaFlujo($pdo,
        'SELECT s.id FROM solicitudes s JOIN tramites_practica t ON t.solicitud_id=s.id
         WHERE s.estudiante_id=? AND s.semestre=? LIMIT 1 FOR UPDATE', [$alumno,$periodo])->fetchColumn()) {
        throw new DomainException('Ya existe un trámite para ese semestre. Continúa desde Solicitudes y cartas.');
    }
}

function procesarTramite(PDO $pdo, array $user): void
{
    $paso = campoFlujo('paso');
    $permisos = [
        'solicitar'=>['estudiante','nueva','corregir_carta'],
        'emitir'=>['director','solicitada'],
        'inscribir'=>['estudiante','emitida','observada'],
        'derivar'=>['director','inscripcion'],
        'proponer'=>['jefe','revision'],
        'designar'=>['director','propuesta'],
        'observar'=>['director','solicitada','inscripcion'],
        'devolver'=>['jefe','revision'],
    ];
    $uid = (int)$user['id'];
    $id = campoFlujo('solicitud');
    if (($permisos[$paso][0] ?? null) !== $user['rol'] || !ctype_digit($id) || !tramitesDisponibles($pdo)) {
        throw new DomainException('Acción de trámite no disponible.');
    }
    $t = null;
    if ($id !== '0') {
        $t = consultaFlujo($pdo, 'SELECT s.estudiante_id,s.semestre,s.jefe_revisor_id,t.etapa,t.empresa,t.inicio,t.supervisor_id,
            u.nombre FROM solicitudes s JOIN tramites_practica t ON t.solicitud_id=s.id
            JOIN usuarios u ON u.id=s.estudiante_id WHERE s.id=? FOR UPDATE', [$id])->fetch();
        if (!$t || ($user['rol']==='estudiante' && (int)$t['estudiante_id'] !== $uid)) {
            throw new DomainException('Solicitud no disponible.');
        }
    }
    if (!in_array($t['etapa'] ?? 'nueva', array_slice($permisos[$paso],1), true)) {
        throw new DomainException('El trámite cambió de etapa. Revisa su estado actual.');
    }
    switch ($paso) {
        case 'solicitar':
            $empresa = campoFlujo('empresa');
            $periodo = $t['semestre'] ?? strtoupper(campoFlujo('semestre'));
            if (!preg_match('/^[1-9][0-9]{3}-[AB]$/D',$periodo) || !$empresa || mb_strlen($empresa)>180) {
                throw new DomainException('Revisa la empresa y el semestre.');
            }
            if (!$t) {
                if (!pagosActivos($pdo) && $pdo->query("SELECT IS_NULLABLE FROM information_schema.columns
                    WHERE table_schema=DATABASE() AND table_name='tramites_practica' AND column_name='comprobante'")->fetchColumn() === 'NO') {
                    throw new DomainException('Para habilitar las cartas gratuitas, el administrador debe importar pago_certificado.sql.');
                }
                consultaFlujo($pdo,'SELECT id FROM usuarios WHERE id=? FOR UPDATE',[$uid])->fetch();
                validarPeriodoLibre($pdo,$uid,$periodo,null);
                consultaFlujo($pdo,'INSERT INTO semestres(codigo) VALUES (?) ON DUPLICATE KEY UPDATE codigo=VALUES(codigo)',[$periodo]);
                consultaFlujo($pdo,'INSERT INTO solicitudes(estudiante_id,semestre) VALUES (?,?)',[$uid,$periodo]);
                $id=$pdo->lastInsertId();
                consultaFlujo($pdo,'INSERT INTO tramites_practica(solicitud_id,empresa) VALUES (?,?)',
                    [$id,$empresa]);
            } else {
                consultaFlujo($pdo,"UPDATE tramites_practica SET etapa='solicitada',empresa=? WHERE solicitud_id=?",[$empresa,$id]);
                consultaFlujo($pdo,"UPDATE solicitudes SET estado='registrada',observacion=NULL WHERE id=?",[$id]);
            }
            break;
        case 'emitir':
            consultaFlujo($pdo,"UPDATE tramites_practica SET etapa='emitida',director_id=?,emitida_en=NOW(),
                nombre_alumno=?,nombre_director=? WHERE solicitud_id=?",[$uid,$t['nombre'],$user['nombre'],$id]);
            break;
        case 'inscribir':
            $inicio = campoFlujo('inicio');
            if (!fechaFlujo($inicio) || $inicio<'1000-01-01' || $inicio>'9999-10-08') {
                throw new DomainException('Revisa la fecha de inicio.');
            }
            consultaFlujo($pdo,"UPDATE tramites_practica SET etapa='inscripcion',inicio=?,aceptacion=? WHERE solicitud_id=?",
                [$inicio,leerPdfInforme('aceptacion'),$id]);
            consultaFlujo($pdo,"UPDATE solicitudes SET estado='registrada',observacion=NULL WHERE id=?",[$id]);
            break;
        case 'derivar':
            consultaFlujo($pdo,"UPDATE tramites_practica SET etapa='revision' WHERE solicitud_id=?",[$id]);
            break;
        case 'observar':
        case 'devolver':
            $nota = campoFlujo('nota');
            if ($nota==='' || mb_strlen($nota)>800) {
                throw new DomainException('Indica qué debe corregir el estudiante en un máximo de 800 caracteres.');
            }
            consultaFlujo($pdo,'UPDATE tramites_practica SET etapa=? WHERE solicitud_id=?',
                [$t['etapa']==='solicitada'?'corregir_carta':'observada',$id]);
            consultaFlujo($pdo,"UPDATE solicitudes SET estado='observada',observacion=?,revisada_en=NOW() WHERE id=?",[$nota,$id]);
            break;
        case 'proponer':
            $sup = campoFlujo('supervisor');
            $req = campoFlujo('requisito');
            if (!in_array($req,['septimo','creditos'],true) || !ctype_digit($sup) ||
                !consultaFlujo($pdo,"SELECT id FROM usuarios WHERE id=? AND activo=1 AND rol='supervisor' FOR UPDATE",[$sup])->fetchColumn()) {
                throw new DomainException('Confirma el requisito académico y selecciona un supervisor activo.');
            }
            consultaFlujo($pdo,"UPDATE tramites_practica SET etapa='propuesta',requisito=?,supervisor_id=? WHERE solicitud_id=?",[$req,$sup,$id]);
            consultaFlujo($pdo,'UPDATE solicitudes SET jefe_revisor_id=?,revisada_en=NOW() WHERE id=?',[$uid,$id]);
            break;
        case 'designar':
            $numero = campoFlujo('resolucion');
            if ($numero==='' || mb_strlen($numero)>100) {
                throw new DomainException('Ingresa el número de resolución.');
            }
            crearPractica($pdo,(int)$t['jefe_revisor_id'],(int)$t['estudiante_id'],(int)$t['supervisor_id'],
                $t['semestre'],$t['empresa'],$t['inicio'],(int)$id);
            consultaFlujo($pdo,"UPDATE tramites_practica SET etapa='designada',resolucion=?,designada_por=?,designada_en=NOW() WHERE solicitud_id=?",[$numero,$uid,$id]);
            consultaFlujo($pdo,"UPDATE solicitudes SET estado='aprobada' WHERE id=?",[$id]);
    }
    avisarTramite($pdo,(int)$id,$paso);
}

function documentoTramite(PDO $pdo, array $user): never
{
    $id = $_GET['tramite'];
    $doc = $_GET['archivo'] ?? '';
    $t = null;
    if (is_string($id) && ctype_digit($id) && tramitesDisponibles($pdo)) {
        $t = consultaFlujo($pdo,'SELECT s.estudiante_id,t.etapa,t.nombre_alumno,t.nombre_director,t.empresa,t.emitida_en,
            t.solicitud_id FROM tramites_practica t JOIN solicitudes s ON s.id=t.solicitud_id WHERE s.id=?',[$id])->fetch();
    }
    $permitido = $t && match ($user['rol']) {
        'director'=>true,
        'estudiante'=>(int)$t['estudiante_id']===(int)$user['id'],
        'jefe'=>in_array($t['etapa'],['revision','propuesta','designada'],true) && $doc!=='comprobante',
        default=>false,
    };
    if ($permitido && $doc==='carta' && $t['emitida_en']) {
        require __DIR__.'/carta.php';
        exit;
    }
    if ($permitido && in_array($doc,['comprobante','aceptacion'],true)) {
        $pdf = consultaFlujo($pdo,"SELECT $doc FROM tramites_practica WHERE solicitud_id=?",[$id])->fetchColumn();
        if ($pdf) {
            header('Content-Type: application/pdf');
            header("Content-Disposition: attachment; filename=$doc-$id.pdf");
            header('X-Content-Type-Options: nosniff');
            echo $pdf;
            exit;
        }
    }
    http_response_code(404);
    exit('Documento no disponible.');
}

// La bandeja y el resumen deben usar los mismos trámites y permisos.
function tramitesDelPanel(array $user): ?array
{
    $rol = $user['rol'];
    $director = $rol === 'director';
    $jefe = $rol === 'jefe';
    $filtro = match ($rol) {
        'estudiante'=>'s.estudiante_id=?',
        'supervisor'=>"t.supervisor_id=? AND t.etapa='designada'",
        'jefe'=>"t.etapa IN ('revision','propuesta','designada')",
        'director'=>'1=1'
    };
    try {
        $db = database();
        if (!tramitesDisponibles($db)) {
            return null;
        }
        return consultaFlujo($db,"SELECT s.id,s.semestre,s.observacion,u.nombre,t.empresa,t.etapa,t.inicio,
            t.resolucion,t.emitida_en,t.requisito,v.nombre AS docente, t.comprobante IS NOT NULL AS adjunto_historico
            FROM solicitudes s JOIN tramites_practica t ON t.solicitud_id=s.id JOIN usuarios u ON u.id=s.estudiante_id
            LEFT JOIN usuarios v ON v.id=t.supervisor_id WHERE $filtro
            ORDER BY t.etapa='designada',s.id DESC", $director || $jefe ? [] : [$user['id']])->fetchAll();
    } catch (PDOException $ex) {
        error_log('SGPP trámites '.$ex->getCode());
        return null;
    }
}
