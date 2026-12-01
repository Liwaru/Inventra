import './bootstrap';
import './workspace-dialog';

const scheduleForm = document.querySelector('[data-school-sessions]');
if (scheduleForm) {
    const sessions = JSON.parse(scheduleForm.dataset.schoolSessions);
    const start = scheduleForm.elements.namedItem('start_session');
    const end = scheduleForm.elements.namedItem('end_session');
    const preview = scheduleForm.querySelector('[data-session-preview]');
    const update = () => {
        preview.hidden = !sessions[start.value] || !sessions[end.value];
        if (!preview.hidden) {
            preview.textContent = Number(end.value) < Number(start.value)
                ? 'Sesi selesai harus sama dengan atau setelah sesi mulai.'
                : 'Mulai ' + sessions[start.value].start + ' WIB · Batas kembali ' + sessions[end.value].end + ' WIB';
        }
    };
    start.addEventListener('change', update);
    end.addEventListener('change', update);
    update();
}

const operationButtons = new Map();

document.addEventListener('click', (event) => {
    if (event.target.closest('[data-print]')) window.print();
});

document.addEventListener('submit', (event) => {
    const form = event.target;
    if (event.defaultPrevented || !(form instanceof HTMLFormElement)) return;

    if (form.dataset.confirm && !form.dataset.confirmed) {
        const dialog = document.getElementById(form.dataset.confirm);
        if (dialog instanceof HTMLDialogElement && typeof dialog.showModal === 'function') {
            event.preventDefault();
            if (dialog.open) return;
            dialog.returnValue = '';
            dialog.addEventListener('close', () => {
                if (dialog.returnValue !== 'confirm') return;
                form.dataset.confirmed = 'true';
                try { form.requestSubmit(); } finally { delete form.dataset.confirmed; }
            }, {once: true});
            dialog.showModal();
            return;
        }
    }

    if (form.hasAttribute('data-operation-submit')) {
        const button = form.querySelector('button[type="submit"]');
        if (button?.disabled) {
            event.preventDefault();
        } else if (button) {
            operationButtons.set(button, button.textContent);
            button.disabled = true;
            button.textContent = 'Memproses...';
        }
    }
});

window.addEventListener('pageshow', () => {
    for (const [button, label] of operationButtons) {
        button.disabled = false;
        button.textContent = label;
    }
    operationButtons.clear();
});

const loginForm = document.querySelector('[data-login-form]');

if (loginForm) {
    const password = loginForm.querySelector('#password');
    const toggle = loginForm.querySelector('[data-password-toggle]');
    const eyeSlash = toggle.querySelector('[data-eye-slash]');
    const submit = loginForm.querySelector('button[type="submit"]');
    const submitLabel = submit.querySelector('[data-submit-label]');

    toggle.hidden = false;
    toggle.addEventListener('click', () => {
        const visible = password.type === 'password';
        password.type = visible ? 'text' : 'password';
        toggle.setAttribute('aria-label', visible ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
        eyeSlash.toggleAttribute('hidden', !visible);
    });

    loginForm.querySelector('[data-form-feedback]')?.focus();

    loginForm.addEventListener('submit', () => {
        submit.disabled = true;
        submitLabel.textContent = 'Memproses…';
    });

    window.addEventListener('pageshow', () => {
        submit.disabled = false;
        submitLabel.textContent = 'Masuk';
    });
}
