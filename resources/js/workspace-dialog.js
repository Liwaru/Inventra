const dialog = document.querySelector('[data-workspace-dialog]');

if (dialog instanceof HTMLDialogElement && typeof dialog.showModal === 'function') {
    const body = dialog.querySelector('[data-modal-body]');
    const errors = dialog.querySelector('[data-modal-errors]');
    const title = dialog.querySelector('#workspace-dialog-title');
    const close = dialog.querySelector('[data-modal-close]');
    let trigger = null;
    let dirty = false;
    let saving = false;
    let load = null;

    function showErrors(message, fields = {}) {
        errors.replaceChildren();
        const summary = document.createElement('p');
        summary.textContent = message;
        errors.append(summary);
        const list = document.createElement('ul');
        for (const [name, messages] of Object.entries(fields)) {
            const field = body.querySelector('form')?.elements.namedItem(name);
            if (field instanceof HTMLElement) {
                field.setAttribute('aria-invalid', 'true');
                field.dataset.modalInvalid = 'true';
                field.setAttribute('aria-describedby', 'workspace-modal-error-' + field.id);
                const note = document.createElement('small');
                note.className = 'field-error';
                note.id = 'workspace-modal-error-' + field.id;
                note.dataset.modalFieldError = 'true';
                note.textContent = messages[0];
                field.after(note);
            }
            for (const error of messages) {
                const item = document.createElement('li');
                item.textContent = error;
                list.append(item);
            }
        }
        if (list.children.length) errors.append(list);
        errors.hidden = false;
        (body.querySelector('[data-modal-invalid]') ?? errors).focus();
    }

    function dismiss() {
        if (!saving && (!dirty || window.confirm('Buang perubahan yang belum disimpan?'))) dialog.close();
    }

    function responseMessage(status) {
        if (status === 403) return 'Anda tidak memiliki izin untuk tindakan ini.';
        if (status === 419 || status === 401) return 'Sesi berakhir. Muat ulang halaman dan masuk kembali.';
        if (status === 404) return 'Data ini sudah tidak tersedia.';
        return 'Permintaan gagal. Silakan coba lagi.';
    }

    close.addEventListener('click', dismiss);
    dialog.addEventListener('cancel', (event) => {
        event.preventDefault();
        dismiss();
    });
    dialog.addEventListener('close', () => {
        load?.abort();
        trigger?.focus();
    });
    body.addEventListener('input', () => { dirty = true; });
    body.addEventListener('change', () => { dirty = true; });

    document.addEventListener('click', async (event) => {
        const link = event.target.closest('a[data-modal]');
        if (!link || event.defaultPrevented || event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey
            || new URL(link.href).origin !== location.origin) return;
        event.preventDefault();
        if (dialog.open) return;
        trigger = link;
        dirty = false;
        title.textContent = link.textContent.trim();
        errors.hidden = true;
        body.textContent = 'Memuat…';
        dialog.showModal();
        const request = new AbortController();
        load = request;
        try {
            const response = await fetch(link.href, {signal: request.signal, cache: 'no-store'});
            if (response.redirected || !response.ok) throw new Error(responseMessage(response.redirected ? 401 : response.status));
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            const content = page.querySelector('[data-modal-content]');
            if (!content) throw new Error('Formulir tidak tersedia.');
            const heading = content.querySelector('h1');
            const introduction = heading?.closest('.operation-heading');
            title.textContent = heading?.textContent ?? title.textContent;
            heading?.remove();
            if (introduction && !introduction.textContent.trim()) introduction.remove();
            for (const id of content.querySelectorAll('[id]')) {
                const old = id.id;
                id.id = 'modal-' + old;
                content.querySelector('label[for="' + CSS.escape(old) + '"]')?.setAttribute('for', id.id);
                content.querySelector('[aria-describedby="' + CSS.escape(old) + '"]')?.setAttribute('aria-describedby', id.id);
            }
            body.replaceChildren(content);
            (link.hash ? body.querySelector('button[type="submit"]') : body.querySelector('input:not([type="hidden"]),select,textarea'))?.focus();
        } catch (error) {
            if (request.signal.aborted) return;
            body.replaceChildren();
            const fallback = document.createElement('a');
            fallback.className = 'operation-link';
            fallback.href = link.href;
            fallback.textContent = 'Buka sebagai halaman';
            body.append(fallback);
            showErrors(error.message || 'Formulir gagal dimuat.');
        }
    });

    dialog.addEventListener('submit', async (event) => {
        const form = event.target;
        event.preventDefault();
        if (saving) return;
        saving = true;
        close.disabled = true;
        const button = event.submitter ?? form.querySelector('button[type="submit"]');
        const data = new FormData(form, event.submitter ?? undefined);
        if (button) button.disabled = true;
        errors.hidden = true;
        for (const error of body.querySelectorAll('[data-modal-field-error]')) error.remove();
        for (const field of body.querySelectorAll('[data-modal-invalid]')) {
            field.removeAttribute('aria-invalid');
            field.removeAttribute('aria-describedby');
            delete field.dataset.modalInvalid;
        }
        try {
            const response = await fetch(form.action, {
                method: 'POST',
                headers: {Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
                body: data,
            });
            if (response.status === 422) {
                const invalid = await response.json();
                showErrors('Periksa data yang Anda masukkan.', invalid.errors ?? {});
                return;
            }
            if (response.redirected || !response.ok) {
                showErrors(responseMessage(response.redirected ? 401 : response.status));
                return;
            }
            const saved = await response.json();
            dirty = false;
            try {
                const refreshed = await fetch(location.href, {cache: 'no-store'});
                if (!refreshed.ok || refreshed.redirected) {
                    const target = new URL(saved.redirect, location.href);
                    location.assign(target.origin === location.origin ? target.href : location.href);
                    return;
                }
                const updated = new DOMParser().parseFromString(await refreshed.text(), 'text/html').querySelector('.workspace-content');
                if (!updated) throw new Error('Daftar tidak tersedia.');
                const current = document.querySelector('.workspace-content');
                const nextTrigger = [...updated.querySelectorAll('[data-modal]')].find((link) => link.href === trigger.href);
                const status = document.createElement('p');
                status.className = 'operation-alert success';
                status.setAttribute('role', 'status');
                status.tabIndex = -1;
                status.textContent = saved.message;
                updated.prepend(status);
                current.replaceWith(updated);
                trigger = nextTrigger ?? status;
                dialog.close();
            } catch {
                body.replaceChildren();
                showErrors('Data tersimpan. Muat ulang halaman untuk menampilkan perubahan.');
            }
        } catch {
            showErrors('Koneksi gagal. Periksa daftar sebelum mencoba menyimpan kembali.');
        } finally {
            saving = false;
            close.disabled = false;
            if (button) button.disabled = false;
        }
    });
}
