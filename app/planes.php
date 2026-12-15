<?php
declare(strict_types=1);

const ACCIONES_PLAN = ['enviar_plan','observar_plan','aprobar_plan'];

function planesActivos(PDO $db): bool
{
    return (int)$db->query("SELECT COUNT(*) FROM information_schema.tables
        WHERE table_schema=DATABASE() AND table_name IN ('planes_practica','versiones_plan')")->fetchColumn() === 2;
}

// procesarFlujo ya comprobó el rol y bloqueó la práctica asignada durante esta transacción.
function procesarPlan(PDO $db, array $practica, int $usuario, string $accion): void
{
    if (!planesActivos($db)) throw new DomainException('El módulo de planes está pendiente de activación.');
    $enviar = $accion === 'enviar_plan';
    if ($enviar && ($practica['estado']!=='en_practicas' || !$practica['supervisor_id'])) {
        throw new DomainException('Necesitas una práctica en curso con supervisor asignado para enviar el plan.');
    }
    $plan = consultaFlujo($db,'SELECT id FROM planes_practica WHERE practica_id=? FOR UPDATE',
        [$practica['id']])->fetchColumn();
    $ultimo = $plan ? consultaFlujo($db,'SELECT id,version,estado FROM versiones_plan
        WHERE plan_id=? ORDER BY version DESC LIMIT 1 FOR UPDATE',[$plan])->fetch() : null;
    if (campoFlujo('version_plan') !== (string)($ultimo['id'] ?? 0)) {
        throw new DomainException('El plan cambió. Revisa la versión más reciente antes de continuar.');
    }
    if (!$enviar) {
        if (!$ultimo || $ultimo['estado']!=='en_revision') {
            throw new DomainException('Esta versión ya no está pendiente de revisión.');
        }
        $observar = $accion==='observar_plan';
        $nota = $observar ? campoFlujo('observacion_plan') : null;
        if ($observar && ($nota==='' || mb_strlen($nota)>2000)) {
            throw new DomainException('Indica qué debe corregir el estudiante en un máximo de 2000 caracteres.');
        }
        consultaFlujo($db,'UPDATE versiones_plan SET estado=?,observacion=?,revisado_por=?,revisado_en=NOW() WHERE id=?',
            [$observar?'observado':'aprobado',$nota,$usuario,$ultimo['id']]);
        return;
    }
    if ($ultimo && $ultimo['estado']!=='observado') {
        throw new DomainException('Solo puedes reenviar el plan cuando el supervisor solicite correcciones.');
    }
    $texto=[];
    foreach (['objetivos','actividades','cronograma'] as $campo) {
        $dato=campoFlujo($campo);
        if ($dato==='' || !mb_check_encoding($dato,'UTF-8') || mb_strlen($dato)>6000) {
            throw new DomainException('Completa los objetivos, las actividades y el cronograma con hasta 6000 caracteres por campo.');
        }
        $texto[$campo]=$dato;
    }
    $pdf = ($_FILES['plan_pdf']['error'] ?? UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_NO_FILE ? null : leerPdfInforme('plan_pdf');
    if (!$plan) {
        consultaFlujo($db,'INSERT INTO planes_practica(practica_id,objetivos,actividades) VALUES (?,?,?)',
            [$practica['id'],$texto['objetivos'],$texto['actividades']]);
        $plan=$db->lastInsertId();
    } else {
        consultaFlujo($db,'UPDATE planes_practica SET objetivos=?,actividades=? WHERE id=?',
            [$texto['objetivos'],$texto['actividades'],$plan]);
    }
    consultaFlujo($db,'INSERT INTO versiones_plan(plan_id,version,enviado_por,objetivos,actividades,cronograma,pdf)
        VALUES (?,?,?,?,?,?,?)',[$plan,1+(int)($ultimo['version']??0),$usuario,
            $texto['objetivos'],$texto['actividades'],$texto['cronograma'],$pdf]);
}

function leerPlanes(PDO $db, array $user): array
{
    $campo = match($user['rol']) {
        'estudiante'=>'p.estudiante_id',
        'supervisor'=>'p.supervisor_id'
    };
    // Los registros previos sin envíos sirven como borrador solo para su estudiante.
    $soloEnviados = $user['rol']==='supervisor' ? ' AND v.id IS NOT NULL' : '';
    $consulta = consultaFlujo($db,"SELECT t.practica_id,v.id,v.version,v.estado,v.enviado_en,
        COALESCE(v.objetivos,t.objetivos) AS objetivos,COALESCE(v.actividades,t.actividades) AS actividades,
        v.cronograma,v.pdf IS NOT NULL AS adjunto,v.observacion,v.revisado_en,u.nombre AS revisor
        FROM planes_practica t JOIN practicas p ON p.id=t.practica_id
        LEFT JOIN versiones_plan v ON v.plan_id=t.id LEFT JOIN usuarios u ON u.id=v.revisado_por
        WHERE $campo=? $soloEnviados ORDER BY v.version DESC",[$user['id']]);
    $planes=[];
    foreach ($consulta as $fila) $planes[$fila['practica_id']][]=$fila;
    return $planes;
}

function descargarPlan(PDO $db, array $user, mixed $version): never
{
    $campo = match($user['rol']) {
        'estudiante'=>'p.estudiante_id',
        'supervisor'=>'p.supervisor_id',
        default=>null
    };
    if ($campo && is_string($version) && ctype_digit($version) && planesActivos($db)) {
        $pdf=consultaFlujo($db,"SELECT v.pdf FROM versiones_plan v
            JOIN planes_practica t ON t.id=v.plan_id JOIN practicas p ON p.id=t.practica_id
            WHERE v.id=? AND $campo=?",[$version,$user['id']])->fetchColumn();
        if ($pdf) {
            header('Content-Type: application/pdf');
            header("Content-Disposition: attachment; filename=plan-$version.pdf");
            header('X-Content-Type-Options: nosniff');
            echo $pdf;
            exit;
        }
    }
    http_response_code(404);
    exit('Documento no disponible.');
}
