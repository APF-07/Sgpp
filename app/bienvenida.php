<?php
$ahoraPanel = relojLima();
$hora = (int)$ahoraPanel->format('G');
$saludoPanel = $hora < 6 || $hora >= 19 ? 'Buenas noches' : ($hora < 12 ? 'Buenos días' : 'Buenas tardes');
$sinPractica = $user['rol'] === 'estudiante' && !$practicas;
$vigente = null;
if ($user['rol'] === 'estudiante') {
    foreach ($practicas as $filaPanel) {
        if ($filaPanel['estado'] === 'en_practicas') {
            $vigente = $filaPanel;
            break;
        }
    }
}
$accesos = match ($user['rol']) {
    'director' => [['#tramites','Solicitudes'], ['#notificaciones','Expedientes'], ['#seguimiento','Reportes']],
    'jefe' => [['#asignacion','Asignar práctica'], ['?gestion=usuarios','Usuarios'], ['?gestion=convenios','Convenios']],
    'supervisor' => [['?vista=asistencia','Asistencia'], ['#planes','Planes'], ['#seguimiento','Estudiantes']],
    'estudiante' => $sinPractica ?
        [['#tramites','Solicitudes y cartas'], ['?vista=perfil','Mi perfil'], ['#reglamento','Reglamento']] :
        [['?vista=asistencia&practica='.($vigente ?? $practicas[0])['id'],'Asistencia y anexos'], ['#planes','Mi plan'], ['#seguimiento','Mis informes']],
};
?>
<div class="director-portada">
    <div>
        <span class="panel-saludo"><?= $saludoPanel ?>, <?= e($partesNombre[0] ?? $user['nombre']) ?></span>
        <h1><?= e($perfil['titulo'] ?? 'Panel del Director') ?></h1>
        <p><?= e($sinPractica ? 'Consulta el reglamento y gestiona tu carta de presentación.' :
            ($perfil['descripcion'] ?? 'Consulta el avance de las prácticas y las aprobaciones de informes finales.')) ?></p>
        <?php if (!($errorPanel ?? $errorSeguimiento ?? false)): ?>
            <nav class="atajos" aria-label="Accesos rápidos">
                <?php foreach ($accesos as [$enlace, $texto]): ?>
                    <a href="<?= e($enlace) ?>"><?= e($texto) ?></a>
                <?php endforeach; ?>
            </nav>
        <?php endif; ?>
    </div>
    <div class="panel-arte" aria-hidden="true">
        <span class="panel-orbita"></span>
        <svg viewBox="0 0 220 184" fill="none">
            <defs>
                <linearGradient id="hoja" x2=".95" y2="1"><stop stop-color="#fff"/><stop offset="1" stop-color="#a3d6ff"/></linearGradient>
                <linearGradient id="sello" x2=".8" y2="1"><stop stop-color="#77fff0"/><stop offset="1" stop-color="#17a8f1"/></linearGradient>
            </defs>
            <g transform="rotate(-10 106 91)">
                <rect x="49" y="27" width="104" height="136" rx="16" fill="#143ea6" stroke="#628eff" stroke-width="2"/>
                <rect x="57" y="20" width="104" height="136" rx="16" fill="#528aff" stroke="#91ddff" stroke-width="2"/>
                <rect x="66" y="14" width="104" height="136" rx="16" fill="url(#hoja)" stroke="white" stroke-width="2"/>
                <path d="M88 72h57M88 89h45M88 106h26" stroke="#74a7ef" stroke-width="7" stroke-linecap="round"/>
                <path d="m99 36-9 8 9 8m24-16 9 8-9 8m-15 2 6-21" stroke="#2059cc" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"/>
            </g>
            <circle cx="163" cy="129" r="32" fill="#0d74c8"/>
            <circle cx="163" cy="125" r="32" fill="url(#sello)" stroke="#a7faff" stroke-width="2"/>
            <path d="m149 125 10 10 18-21" stroke="#063c85" stroke-linecap="round" stroke-linejoin="round" stroke-width="7"/>
            <path d="M21 85h20M31 75v20M175 33h14M182 26v14" stroke="#adf7ff" stroke-width="3" stroke-linecap="round"/>
        </svg>
    </div>
</div>
