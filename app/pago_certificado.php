<?php
declare(strict_types=1);

function pagosActivos(PDO $db): bool
{
    static $activo = null;
    return $activo ??= (bool)$db->query("SELECT 1 FROM information_schema.tables
        WHERE table_schema=DATABASE() AND table_name='pagos_certificado'")->fetchColumn();
}

// La aprobación debe corresponder a la versión final vigente, también en expedientes anteriores.
function aprobacionSupervisorSql(string $version): string
{
    return "EXISTS (SELECT 1 FROM revisiones_informe r JOIN usuarios u ON u.id=r.revisor_id
        WHERE r.version_id=$version AND r.decision='aprobado' AND u.rol='supervisor')";
}

function registrarPagoCertificado(PDO $db, array $p): void
{
    if (!pagosActivos($db)) throw new DomainException('Falta activar el registro del pago del certificado.');
    $aprobacion = aprobacionSupervisorSql('v.id');
    $habilitado = consultaFlujo($db,"SELECT i.estado FROM informes i JOIN versiones_informe v ON v.informe_id=i.id
        WHERE i.id=? AND i.practica_id=? AND i.tipo='final' AND i.estado IN ('en_jefatura','aprobado')
        AND v.version=(SELECT MAX(v2.version) FROM versiones_informe v2 WHERE v2.informe_id=i.id)
        AND $aprobacion AND NOT EXISTS (SELECT 1 FROM constancias c WHERE c.practica_id=i.practica_id)",
        [$p['informe_final_id'],$p['id']])->fetchColumn();
    if (!$habilitado) throw new DomainException('El pago se habilita cuando el supervisor aprueba el informe final y lo envía a Jefatura.');
    $version = (int)consultaFlujo($db,'SELECT version FROM pagos_certificado WHERE practica_id=?',[$p['id']])->fetchColumn();
    if (($version && $habilitado === 'aprobado') || (string)$version !== campoFlujo('version_pago')) {
        throw new DomainException('El comprobante cambió. Actualiza la página para ver su estado.');
    }
    $pdf = leerPdfInforme('comprobante_certificado');
    consultaFlujo($db,'INSERT INTO pagos_certificado (practica_id,comprobante) VALUES (?,?)
        ON DUPLICATE KEY UPDATE comprobante=VALUES(comprobante), version=version+1, registrado_en=CURRENT_TIMESTAMP',
        [$p['id'],$pdf]);
}

function descargarPagoCertificado(PDO $db, array $user, mixed $id): never
{
    $pdf = false;
    if (is_string($id) && ctype_digit($id) && pagosActivos($db)) {
        $permiso = match ($user['rol']) {
            'director' => "i.estado='aprobado'",
            'jefe' => "i.estado IN ('en_jefatura','aprobado')",
            'estudiante' => 'p.estudiante_id=?',
            default => '1=0',
        };
        $params = $user['rol']==='estudiante' ? [$id,$user['id']] : [$id];
        $pdf = consultaFlujo($db,"SELECT pago.comprobante FROM pagos_certificado pago
            JOIN practicas p ON p.id=pago.practica_id JOIN informes i ON i.id=p.informe_final_id
            WHERE p.id=? AND $permiso",$params)->fetchColumn();
    }
    if (!$pdf) {
        http_response_code(404);
        exit('Comprobante no disponible.');
    }
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="pago-certificado-'.(int)$id.'.pdf"');
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    echo $pdf;
    exit;
}
