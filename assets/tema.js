// Aplicar la preferencia antes de pintar la página.
(() => {
    const root = document.documentElement;
    const key = 'sgpp-tema';
    const apply = dark => {
        root.classList.toggle('oscuro', dark);
        const button = document.querySelector('.tema');
        if (!button) return;
        button.hidden = false;
        button.setAttribute('aria-pressed', String(dark));
        button.title = dark ? 'Activar modo claro' : 'Activar modo oscuro';
    };
    function read() {
        try { apply(localStorage.getItem(key) === 'oscuro'); }
        catch { apply(root.classList.contains('oscuro')); }
    }
    read();
    document.addEventListener('DOMContentLoaded', () => {
        read();
        document.querySelector('.tema')?.addEventListener('click', () => {
            const dark = !root.classList.contains('oscuro');
            apply(dark);
            try { localStorage.setItem(key, dark ? 'oscuro' : 'claro'); } catch { /* Solo esta página */ }
        });
    });
    window.addEventListener('pageshow', read);
    window.addEventListener('storage', event => { if (event.key === key) read(); });
})();
