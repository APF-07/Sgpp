// Iconos de Lucide, licencia en lucide-license.txt
const icons = {
    email: '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/>',
    password: '<rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
    eye: '<path d="M2 12s3.6-6 10-6 10 6 10 6-3.6 6-10 6-10-6-10-6Z"/><circle cx="12" cy="12" r="2.5"/><path d="m4 4 16 16"/>'
};
const icon = name => '<svg viewBox="0 0 24 24" aria-hidden="true">' + icons[name] + '</svg>';

for (const input of document.querySelectorAll('input[type=email],input[type=password]')) {
    const field = document.createElement('div');
    field.className = 'campo';
    field.innerHTML = icon(input.type);
    input.before(field);
    field.append(input);
    if (input.type === 'email') {
        const complete = () => {
            const name = input.value.trim();
            if (/^[a-z0-9._+-]+$/i.test(name) && name.length <= 241) input.value = name + '@undac.edu.pe';
        };
        input.addEventListener('blur', complete);
        input.addEventListener('keydown', event => { if (event.key === 'Enter') complete(); });
        continue;
    }
    field.classList.add('clave');
    const toggle = document.createElement('button');
    toggle.type = 'button';
    toggle.className = 'mostrar';
    toggle.innerHTML = icon('eye');
    toggle.setAttribute('aria-controls', input.id);
    function reveal(show) {
        input.type = show ? 'text' : 'password';
        toggle.title = show ? 'Ocultar contraseña' : 'Mostrar contraseña';
        toggle.setAttribute('aria-label', toggle.title);
        toggle.setAttribute('aria-pressed', String(show));
    }
    reveal(false);
    toggle.addEventListener('click', () => reveal(input.type === 'password'));
    field.append(toggle);
    const notice = document.createElement('p');
    notice.className = 'mayus';
    notice.hidden = true;
    notice.setAttribute('role', 'status');
    notice.textContent = 'Bloq Mayús está activado.';
    field.after(notice);
    const check = event => { notice.hidden = !event.getModifierState('CapsLock'); };
    input.addEventListener('keydown', check);
    input.addEventListener('keyup', check);
    input.addEventListener('blur', () => { notice.hidden = true; });
    window.addEventListener('pagehide', () => reveal(false));
}

const submit = document.querySelector('.principal');
if (submit) {
    const label = submit.textContent;
    submit.form.addEventListener('submit', event => {
        if (submit.hasAttribute('aria-busy')) return event.preventDefault();
        submit.setAttribute('aria-busy', 'true');
        submit.textContent = submit.value === 'ingresar' ? 'Ingresando…' : 'Procesando…';
    });
    window.addEventListener('pageshow', () => {
        submit.removeAttribute('aria-busy');
        submit.textContent = label;
    });
}
