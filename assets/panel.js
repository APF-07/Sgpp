const academicCycle = document.querySelector('#ciclo-academico');
const academicPeriod = document.querySelector('#semestre-academico');

if (academicCycle && academicPeriod) {
    const suggestPeriod = () => {
        if (!academicCycle.value) return;
        const year = /^\d{4}/.exec(academicPeriod.value)?.[0] ?? academicPeriod.dataset.anioActual;
        academicPeriod.value = `${year}-${Number(academicCycle.value) % 2 === 0 ? 'B' : 'A'}`;
    };

    academicCycle.addEventListener('change', suggestPeriod);
    if (!academicPeriod.value) suggestPeriod();
}

const accountMenu = document.querySelector('.perfil-lateral');

if (accountMenu) {
    accountMenu.querySelector('.perfil-editar-enlace')?.addEventListener('click', () => {
        accountMenu.open = false;
    });
    document.addEventListener('click', event => {
        if (accountMenu.open && !accountMenu.contains(event.target)) accountMenu.open = false;
    });
    accountMenu.addEventListener('keydown', event => {
        if (event.key === 'Escape' && accountMenu.open) {
            accountMenu.open = false;
            accountMenu.querySelector('summary').focus();
        }
    });
}

const navigation = document.querySelector('.director-lateral nav');

if (navigation) {
    const symbols = {
        asistencia: 'M12 2a10 10 0 1 0 0 20 10 10 0 1 0 0-20M12 6v6l4 2',
        planes: 'M9 5H5v16h14V5h-4M9 3h6v4H9zM8 12l2 2 5-5M8 17h8',
        usuarios: 'M12 8a4 4 0 1 1-8 0 4 4 0 1 1 8 0M1 21v-2q0-5 7-5t7 5v2M16 4a4 4 0 0 1 0 8m1 3q5 0 5 6',
        empresas: 'M4 21V3h11v18M2 21h20M15 9h5v12M8 7h3m-3 4h3m-3 4h3',
        convenios: 'M5 3h10l4 4v14H5zM14 3v5h5M9 14l2 2 4-5',
        panel: 'M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z',
        tramites: 'M3 5h18v14H3zM3 6l9 7 9-7',
        perfil: 'M16 8a4 4 0 1 1-8 0 4 4 0 1 1 8 0M4 21v-2a5 5 0 0 1 5-5h6a5 5 0 0 1 5 5v2',
        reglamento: 'M12 6Q7 3 2 5v14q5-2 10 1 5-3 10-1V5Q17 3 12 6v14',
        asignacion: 'M9 6V3h6v3M3 7h18v14H3zM12 11v6M9 14h6',
        seguimiento: 'M3 3v18h18M8 16v-5m5 5V6m5 10V9',
        notificaciones: 'M6 9a6 6 0 0 1 12 0q0 6 3 8H3q3-2 3-8M10 20q2 3 4 0',
        alertas: 'M12 3 2 21h20L12 3ZM12 10v4m0 3v.1'
    };
    for (const link of navigation.querySelectorAll('a')) {
        const path = symbols[link.hash.slice(1) || new URL(link.href).searchParams.get('gestion') || new URL(link.href).searchParams.get('vista')];
        if (path) link.insertAdjacentHTML('afterbegin',
            '<svg aria-hidden="true" viewBox="0 0 24 24"><path d="' + path + '"/></svg>');
    }
    const links = [...navigation.querySelectorAll('a[href^="#"]')];
    const updateSelection = () => {
        if (!links.length) return;
        const fragment = window.location.hash;
        const prefixes = {'#pago-':'#seguimiento', '#final-':'#seguimiento', '#practica-':'#seguimiento', '#avance-':'#seguimiento', '#plan-':'#planes',
            '#tramite-':'#tramites', '#expediente-':'#notificaciones'};
        const section = prefixes[Object.keys(prefixes).find(prefix => fragment.startsWith(prefix))] || fragment;
        const selected = links.find(link => link.hash === section) ?? links[0];

        for (const link of links) {
            if (link === selected) {
                link.setAttribute('aria-current', 'location');
            } else {
                link.removeAttribute('aria-current');
            }
        }
    };

    updateSelection();
    window.addEventListener('hashchange', updateSelection);
}

const otherCompany = document.querySelector('#otra-empresa');
if (otherCompany) {
    const company = document.querySelector('select[name=empresa_id]');
    const syncCompany = () => {
        otherCompany.hidden = !!company.value;
        otherCompany.querySelector('input').required = !company.value;
    };
    company.addEventListener('change', syncCompany);
    syncCompany();
}

const photoInput = document.querySelector('[data-archivo-perfil]');
const photoName = document.querySelector('[data-nombre-foto]');
const avatars = [...document.querySelectorAll('[data-foto-perfil]')];

if (photoInput && avatars.length) {
    const savedPhoto = avatars[0].getAttribute('src');
    let previewUrl;

    photoInput.addEventListener('change', () => {
        if (previewUrl) {
            URL.revokeObjectURL(previewUrl);
            previewUrl = undefined;
        }
        const file = photoInput.files[0];
        if (photoName) {
            photoName.textContent = file?.name ?? '';
            photoName.hidden = !file;
        }
        const valid = file && ['image/jpeg', 'image/png', 'image/webp'].includes(file.type) && file.size <= 2000000;
        if (valid) {
            previewUrl = URL.createObjectURL(file);
        }
        for (const avatar of avatars) {
            const source = previewUrl ?? savedPhoto;
            if (source) {
                avatar.src = source;
            } else {
                avatar.removeAttribute('src');
            }
            avatar.hidden = !source;
        }
    });
}

const tasks = document.querySelector('.buzon-tareas');
if (tasks) {
    const items = Array.from(tasks.querySelectorAll('[data-tipo]'));
    const filter = tasks.querySelector('[data-tipo-tarea]');
    const footer = tasks.querySelector('.tareas-pie');
    let limit = 3;

    function showTasks() {
        let total = 0;
        for (const item of items) {
            const match = !filter?.value || item.dataset.tipo === filter.value;
            item.hidden = !match || ++total > limit;
        }
        if (!footer) return;
        footer.hidden = total <= 3;
        footer.querySelector('[role=status]').textContent = Math.min(total, limit) + ' de ' + total;
        footer.querySelector('button').textContent = total > limit ? 'Ver más' : 'Ver menos';
        footer.dataset.more = String(total > limit);
    }

    if (filter) {
        filter.hidden = false;
        filter.addEventListener('change', () => {
            limit = 3;
            showTasks();
        });
    }
    footer?.querySelector('button').addEventListener('click', () => {
        const more = footer.dataset.more === 'true';
        limit = more ? limit + 5 : 3;
        showTasks();
        if (!more) tasks.scrollIntoView({block: 'start'});
    });
    showTasks();

    function openTask() {
        if (!/^#(?:avance-\d+-[12]|final-\d+|plan-\d+|tramite-\d+)$/.test(location.hash)) return;
        const target = document.getElementById(location.hash.slice(1));
        if (!target) return;
        const form = target.matches('details') ? target : target.querySelector('details.flujo-accion');
        if (form) form.open = true;
        target.scrollIntoView({block:'start'});
    }
    openTask();
    window.addEventListener('hashchange', openTask);
    tasks.addEventListener('click', event => {
        if (event.target.closest('a')?.hash === location.hash) openTask();
    });
}
