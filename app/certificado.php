<?php
if (!isset($user['rol'], $certificado) || !in_array($user['rol'], ['director', 'estudiante'], true)) {
    http_response_code(404);
    exit;
}
$propio = $user['rol'] === 'estudiante';
$constancia = consultaFlujo(database(),
    'SELECT c.codigo, c.emitida_en, p.empresa, p.fecha_inicio, p.fecha_fin, p.semestre,
            alumno.nombre AS estudiante, director.nombre AS emisor
     FROM constancias c
     JOIN practicas p ON p.id = c.practica_id
     JOIN usuarios alumno ON alumno.id = p.estudiante_id
     JOIN usuarios director ON director.id = c.emitida_por
     WHERE c.practica_id = ?' . ($propio ? ' AND p.estudiante_id = ?' : ''),
    $propio ? [$certificado, $user['id']] : [$certificado])->fetch();
if (!$constancia) {
    http_response_code(404);
    exit('Certificado no disponible.');
}
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Certificado de prácticas | SGPP</title>
    <style>
        body { margin: 2rem; color: #142746; font: 1rem/1.65 system-ui, sans-serif; }
        main { max-width: 46rem; margin: auto; padding: 2rem; border: 2px solid #173e7c; }
        h1 { line-height: 1.15; }
        header, footer { text-align: center; }
        nav { max-width: 50rem; margin: 0 auto 1rem; display: flex; justify-content: space-between; }
        @media print { nav { display: none; } }
    </style>
</head>
<body>
<nav><a href="./">Volver al panel</a><button type="button" onclick="window.print()">Imprimir o guardar en PDF</button></nav>
<main>
    <header>
        <img src="assets/undac.png" alt="Escudo de la UNDAC" width="64" height="64">
        <p>Universidad Nacional Daniel Alcides Carrión<br>Escuela de Ingeniería de Sistemas y Computación</p>
        <h1>Certificado de prácticas preprofesionales</h1>
        <p><?= e($constancia['codigo']) ?></p>
    </header>
    <p>Se certifica que <strong><?= e($constancia['estudiante']) ?></strong> ha concluido sus prácticas preprofesionales
        en <strong><?= e($constancia['empresa'] ?? 'la entidad registrada en su expediente') ?></strong>,
        del <?= e($constancia['fecha_inicio'] ?? 'inicio registrado') ?> al <?= e($constancia['fecha_fin'] ?? 'término registrado') ?>,
        período <?= e($constancia['semestre']) ?>, con informe final aprobado.</p>
    <footer>Expedido el <?= e(substr($constancia['emitida_en'], 0, 10)) ?><br><?= e($constancia['emisor']) ?> · Dirección de Escuela</footer>
</main>
</body>
</html>
