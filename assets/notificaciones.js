(() => {
    const bell = document.querySelector('.campana');
    if (!bell) return;
    const trigger = bell.querySelector('summary');
    const badge = bell.querySelector('.campana-total');
    const menu = bell.querySelector('.bandeja');
    const list = menu.querySelector('.bandeja-lista');
    const status = menu.querySelector('.bandeja-estado');
    const all = menu.querySelector('[data-todas]');
    const more = menu.querySelector('[data-mas]');
    const filters = [...menu.querySelectorAll('[data-filtro]')];
    let filter = 'todas';
    let latest = '';
    let busy = false;
    let generation = 0;
    let lastCount = null;

    function showStatus(message = '') {
        status.textContent = message;
        status.hidden = !message;
    }

    function setCount(count) {
        badge.textContent = count > 99 ? '99+' : String(count);
        badge.hidden = !count;
        const label = count ? 'Notificaciones, ' + count + ' sin leer' : 'Notificaciones';
        trigger.setAttribute('aria-label', label);
        trigger.title = label;
        menu.querySelector('[data-filtro="pendientes"]').textContent = count ? 'Sin leer (' + count + ')' : 'Sin leer';
        if (lastCount !== null && count > lastCount && !matchMedia('(prefers-reduced-motion: reduce)').matches) {
            trigger.querySelector('svg').animate(
                [0, -16, 16, -10, 10, 0].map(angle => ({transform: 'rotate(' + angle + 'deg)'})),
                {duration: 570}
            );
        }
        lastCount = count;
    }

    async function request(params, body) {
        const query = new URLSearchParams({cuenta: bell.dataset.usuario, ...params});
        const response = await fetch('./?' + query, {
            method: body ? 'POST' : 'GET',
            body: body ? new URLSearchParams({csrf: bell.dataset.token, ...body}) : undefined,
            cache: 'no-store'
        });
        const data = await response.json();
        if (!response.ok) throw new Error(data.error || 'Actualiza la página para continuar.');
        return data;
    }

    function visit(path) {
        const url = new URL(path, location.href);
        if (url.origin !== location.origin) return;
        bell.open = false;
        // Actualizar la vista si el aviso llegó mientras el panel estaba abierto.
        if (url.pathname === location.pathname && url.search === location.search) {
            history.pushState(null, '', url);
            location.reload();
        } else {
            location.assign(url);
        }
    }

    function renderItem(item) {
        const row = document.createElement('article');
        row.className = 'aviso' + (item.leida ? '' : ' nuevo');
        row.dataset.id = item.id;
        const main = document.createElement('button');
        main.type = 'button';
        main.className = 'aviso-abrir';
        for (const [tag, text] of [['strong',item.asunto],['span',item.mensaje],['small',item.fecha]]) {
            const node = document.createElement(tag);
            node.textContent = text;
            main.append(node);
        }
        main.addEventListener('click', () => {
            if (item.leida) visit(item.enlace);
            else load({read: item.id, target: item.enlace});
        });
        row.append(main);
        if (!item.leida) {
            const check = document.createElement('button');
            check.type = 'button';
            check.className = 'aviso-leer';
            check.textContent = '✓';
            check.title = 'Marcar como leída';
            check.setAttribute('aria-label', 'Marcar como leída · ' + item.asunto);
            check.addEventListener('click', () => load({read:item.id}));
            row.append(check);
        }
        return row;
    }

    async function load({older=false, read='', target='', counter=false} = {}) {
        if (busy) return;
        const serial = ++generation;
        const params = {avisos:counter?'contador':'lista', filtro:filter};
        if (older) params.antes = list.lastElementChild.dataset.id;
        const body = read ? {
            accion:read==='all'?'leer_todos':'leer_aviso', aviso:read==='all'?latest:read
        } : null;
        if (body) busy = true;
        try {
            const data = await request(params, body);
            if (serial !== generation) return;
            const changed = lastCount !== data.pendientes;
            setCount(data.pendientes);
            if (counter) {
                if (changed && bell.open) load();
                return;
            }
            if (target) { visit(target); return; }
            if (!older) {
                list.replaceChildren();
                latest = data.items[0]?.id || '';
            }
            for (const item of data.items) list.append(renderItem(item));
            all.hidden = !data.pendientes || !latest;
            more.hidden = !data.mas;
            if (!data.disponible) showStatus('Notificaciones pendientes de activación.');
            else if (!list.children.length) showStatus(filter==='todas'?'Aún no tienes notificaciones.':'Estás al día. No hay avisos sin leer.');
            else showStatus();
            if (!older) menu.scrollTop = 0;
        } catch (error) {
            if (serial !== generation) return;
            if (!counter || bell.open || error.message.startsWith('Actualiza')) {
                list.replaceChildren();
                all.hidden = more.hidden = true;
                if (error.message.startsWith('Actualiza')) setCount(0);
                showStatus(error.message.startsWith('Actualiza') ? error.message : 'No se pudo actualizar la bandeja. Vuelve a intentarlo.');
            }
        } finally {
            if (body) busy = false;
        }
    }

    for (const button of filters) {
        button.addEventListener('click', () => {
            if (busy) return;
            filter = button.dataset.filtro;
            for (const tab of filters) tab.setAttribute('aria-pressed', String(tab===button));
            load();
        });
    }
    all.addEventListener('click', () => load({read:'all'}));
    more.addEventListener('click', () => load({older:true}));
    bell.addEventListener('toggle', () => {
        if (bell.open) {
            const account = document.querySelector('.perfil-lateral');
            if (account) account.open = false;
            load();
        }
    });
    document.addEventListener('click', event => {
        if (!bell.contains(event.target)) bell.open = false;
    });
    document.addEventListener('keydown', event => {
        if (event.key==='Escape' && bell.open) {
            bell.open = false;
            trigger.focus();
        }
    });

    let sending = false;
    function refresh() {
        if (document.hidden) return;
        load({counter:true});
        // El servidor decide qué avisos y destinatarios corresponden a la cola.
        if (bell.dataset.correo === '1' && !sending) {
            sending = true;
            request({avisos:'correo'}, {accion:'cola_correo'})
                .catch(() => { /* Se volverá a consultar en la próxima actualización. */ })
                .finally(() => { sending = false; });
        }
    }
    refresh();
    setInterval(refresh, 30000);
    document.addEventListener('visibilitychange', refresh);
    window.addEventListener('pageshow', event => { if (event.persisted) refresh(); });

    function reveal() {
        const id = location.hash.slice(1);
        if (!/^(plan|tramite|avance|practica|dia|expediente)-[0-9-]+$/.test(id)) return;
        const node = document.getElementById(id);
        if (!node) return;
        if (node instanceof HTMLDetailsElement) node.open = true;
        node.scrollIntoView({block:'start'});
    }
    reveal();
    window.addEventListener('hashchange',reveal);
})();
