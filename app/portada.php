<?php
$horaLima = (int)(new DateTimeImmutable('now', new DateTimeZone('America/Lima')))->format('G');
$saludo = $horaLima < 6 || $horaLima >= 19 ? 'Buenas noches' : ($horaLima < 12 ? 'Buenos días' : 'Buenas tardes');
?>
<section class="identidad" aria-label="Sistema de Gestión de Prácticas Preprofesionales">
    <div class="marca"><img src="assets/undac.png" alt="Escudo de la UNDAC" width="50" height="50"> SGPP <span>UNDAC</span></div>
    <div class="grafico" aria-hidden="true">
        <svg viewBox="0 0 600 240" fill="none">
            <g id="circuito">
                <path d="M0 80h105l45 40h100M38 43h85l54 51h43M60 180h75l36-34h63M5 208h145l38-37h52M82 14h84l46 46h37"/>
                <circle cx="105" cy="80" r="4"/><circle cx="177" cy="94" r="3"/><circle cx="135" cy="180" r="4"/><circle cx="188" cy="171" r="3"/><circle cx="166" cy="14" r="3"/>
            </g>
            <use href="#circuito" transform="rotate(180 300 120)"/>
        </svg>
        <div class="orbita"></div>
        <div class="nucleo">&lt;/&gt;</div>
    </div>
    <div class="presentacion">
        <p class="escuela">Ingeniería de Sistemas y Computación</p>
        <p class="titulo">Sistema de Gestión<br> de <span>Prácticas<br> Preprofesionales</span></p>
        <p class="descripcion">Plataforma integral para el seguimiento, control y evaluación de prácticas preprofesionales.</p>
    </div>
</section>
<section class="contenido" aria-labelledby="titulo-acceso">
    <?php require __DIR__.'/tema.php'; ?>
    <div class="acceso">
        <div class="saludo"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 22s8-3 8-10V5l-8-3-8 3v7c0 7 8 10 8 10Z"/><path d="m9 12 2 2 4-4"/></svg><?= $saludo ?></div>
