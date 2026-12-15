<?php
if (!isset($user['nombre'], ROLES[$user['rol'] ?? ''])) {
    http_response_code(404);
    exit;
}
?>
<header class="director-barra">
    <div class="director-identidad">
        <a class="director-marca" href="./" aria-label="SGPP, inicio del panel">
            <img class="director-logo" src="assets/undac.png" alt="Escudo de la UNDAC" width="40" height="40"> SGPP <span>UNDAC</span>
        </a>
    </div>
    <?php require __DIR__.'/tema.php'; ?>
    <details class="campana" data-usuario="<?= (int)$user['id'] ?>" data-token="<?= e($_SESSION['csrf']) ?>" data-correo="<?= configurarRemitente()?'1':'0' ?>">
        <summary title="Notificaciones" aria-label="Notificaciones">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M6 9a6 6 0 0 1 12 0c0 3.2.8 5.1 2.3 6.9a1 1 0 0 1-.8 1.6h-15a1 1 0 0 1-.8-1.6C5.2 14.1 6 12.2 6 9Z M10 20.5a2.5 2.5 0 0 0 4 0 M12 2v1"/>
            </svg>
            <span class="campana-total" hidden></span>
        </summary>
        <section class="bandeja" aria-label="Notificaciones de mi cuenta">
            <div class="bandeja-titulo">
                <h2>Notificaciones</h2>
                <button type="button" data-todas hidden>Marcar todas como leídas</button>
            </div>
            <div class="bandeja-filtros">
                <button type="button" data-filtro="todas" aria-pressed="true">Todas</button>
                <button type="button" data-filtro="pendientes" aria-pressed="false">Sin leer</button>
            </div>
            <p class="bandeja-estado" role="status">Cargando notificaciones…</p>
            <div class="bandeja-lista"></div>
            <button type="button" data-mas hidden>Ver anteriores</button>
        </section>
    </details>
    <?php require __DIR__ . '/tarjeta_perfil.php'; ?>
</header>
<script src="assets/notificaciones.js?v=2" defer></script>
