import { Modal, Toast } from 'bootstrap';

const $ = (selector, root = document) => root.querySelector(selector);
const csrfToken = () => $('meta[name="csrf-token"]')?.content ?? '';

/* ------------------------------------------------------------------ Toast */
export function toast(message, type = 'success') {
    const container = $('#toastContainer');
    if (!container) return;

    const el = document.createElement('div');
    el.className = `toast align-items-center text-bg-${type} border-0`;
    el.setAttribute('role', type === 'danger' ? 'alert' : 'status');
    el.setAttribute('aria-live', type === 'danger' ? 'assertive' : 'polite');
    el.setAttribute('aria-atomic', 'true');

    const row = document.createElement('div');
    row.className = 'd-flex';
    const body = document.createElement('div');
    body.className = 'toast-body';
    body.textContent = message;
    const close = document.createElement('button');
    close.type = 'button';
    close.className = 'btn-close btn-close-white me-2 m-auto';
    close.setAttribute('data-bs-dismiss', 'toast');
    close.setAttribute('aria-label', 'Tutup');

    row.append(body, close);
    el.append(row);
    container.append(el);
    el.addEventListener('hidden.bs.toast', () => el.remove());
    new Toast(el, { delay: 4500 }).show();
}
window.toast = toast;

/* ---------------------------------------------------------------- Konfirmasi */
function confirmDialog(message, label = 'Ya, lanjutkan') {
    const el = $('#confirmModal');
    if (!el) return Promise.resolve(window.confirm(message));

    $('[data-confirm-message]', el).textContent = message;
    const yes = $('[data-confirm-yes]', el);
    yes.textContent = label;
    const modal = Modal.getOrCreateInstance(el);

    return new Promise((resolve) => {
        let result = false;
        const onYes = () => { result = true; modal.hide(); };
        const onHidden = () => {
            yes.removeEventListener('click', onYes);
            el.removeEventListener('hidden.bs.modal', onHidden);
            resolve(result);
        };
        yes.addEventListener('click', onYes);
        el.addEventListener('hidden.bs.modal', onHidden);
        modal.show();
    });
}

/* ------------------------------------------------------- Validasi dari server */
function clearErrors(form) {
    form.querySelectorAll('.is-invalid').forEach((field) => field.classList.remove('is-invalid'));
    form.querySelectorAll('.invalid-feedback').forEach((node) => node.remove());
}

function showErrors(form, errors) {
    let first = null;
    const unmatched = [];

    Object.entries(errors).forEach(([key, messages]) => {
        const field = form.querySelector(`[name="${CSS.escape(key)}"]`)
            ?? form.querySelector(`[name="${CSS.escape(key)}[]"]`);

        if (!field) {
            unmatched.push(messages[0]);
            return;
        }

        field.classList.add('is-invalid');
        const feedback = document.createElement('div');
        feedback.className = 'invalid-feedback';
        feedback.textContent = messages[0];
        const group = field.closest('[data-error-group]');
        if (group) {
            feedback.classList.add('d-block');
            group.append(feedback);
        } else {
            field.insertAdjacentElement('afterend', feedback);
        }
        first ??= field;
    });

    first?.focus();
    if (unmatched.length) toast(unmatched[0], 'danger');
}

function setBusy(form, busy) {
    form.querySelectorAll('[type="submit"]').forEach((button) => { button.disabled = busy; });
}

/* ------------------------------------------------------------- Region (tabel) */
let regionRequest = null;

async function loadRegion(region, url) {
    if (!region) return;
    regionRequest?.abort();
    regionRequest = new AbortController();
    region.classList.add('is-loading');

    try {
        const response = await fetch(url, {
            headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' },
            signal: regionRequest.signal,
        });
        if (!response.ok) throw new Error(String(response.status));

        const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
        const fresh = doc.getElementById(region.id);
        if (!fresh) {
            window.location.href = url;
            return;
        }
        region.innerHTML = fresh.innerHTML;
        history.replaceState(null, '', url);
    } catch (error) {
        if (error.name !== 'AbortError') toast('Gagal memuat data. Coba lagi.', 'danger');
    } finally {
        region.classList.remove('is-loading');
    }
}

function liveUrl(form) {
    const params = new URLSearchParams();
    new FormData(form).forEach((value, key) => {
        if (value !== '' && key !== '_token') params.append(key, value);
    });
    const query = params.toString();
    return form.action.split('?')[0] + (query ? `?${query}` : '');
}

let liveTimer;
document.addEventListener('input', (event) => {
    const form = event.target.closest('form[data-live-table]');
    if (!form) return;
    clearTimeout(liveTimer);
    liveTimer = setTimeout(() => loadRegion($(form.dataset.liveTable), liveUrl(form)), 300);
});

/* --------------------------------------------------------- Modal tambah/ubah */
function prepareForm(modalEl, mode, options = {}) {
    const form = $('form', modalEl);
    if (!form) return;

    form.dataset.createUrl ??= form.getAttribute('action');
    clearErrors(form);
    form.reset();

    let spoof = form.querySelector('input[name="_method"]');
    if (mode === 'edit') {
        form.setAttribute('action', options.url);
        if (!spoof) {
            spoof = document.createElement('input');
            spoof.type = 'hidden';
            spoof.name = '_method';
            form.prepend(spoof);
        }
        spoof.value = 'PUT';

        Object.entries(options.values ?? {}).forEach(([name, value]) => {
            if (Array.isArray(value)) {
                form.querySelectorAll(`[name="${name}[]"]`).forEach((box) => {
                    box.checked = value.map(String).includes(box.value);
                });
                return;
            }

            const box = form.querySelector(`input[type="checkbox"][name="${name}"]`);
            if (box) {
                box.checked = Boolean(value);
                return;
            }

            const field = form.elements[name];
            if (!field || field instanceof RadioNodeList) return;
            if (field.type === 'checkbox') field.checked = Boolean(value);
            else field.value = value ?? '';
        });
    } else {
        form.setAttribute('action', form.dataset.createUrl);
        spoof?.remove();
    }

    const title = $('[data-modal-title]', modalEl);
    const text = mode === 'edit' ? modalEl.dataset.titleEdit : modalEl.dataset.titleCreate;
    if (title && text) title.textContent = text;
}

document.addEventListener('click', (event) => {
    const create = event.target.closest('[data-create-modal]');
    if (create) {
        const modalEl = $(create.dataset.createModal);
        prepareForm(modalEl, 'create');
        Modal.getOrCreateInstance(modalEl).show();
        return;
    }

    const edit = event.target.closest('[data-edit-modal]');
    if (edit) {
        const modalEl = $(edit.dataset.editModal);
        let values = {};
        try { values = JSON.parse(edit.dataset.values ?? '{}'); } catch { values = {}; }
        prepareForm(modalEl, 'edit', { url: edit.dataset.updateUrl, values });
        Modal.getOrCreateInstance(modalEl).show();
        return;
    }

    const pageLink = event.target.closest('[data-live-region] .pagination a[href]');
    if (pageLink) {
        event.preventDefault();
        loadRegion(pageLink.closest('[data-live-region]'), pageLink.href);
    }
});

/* ------------------------------------------------------------ Form via AJAX */
document.addEventListener('submit', async (event) => {
    const form = event.target;

    if (form.matches('form[data-live-table]')) {
        event.preventDefault();
        loadRegion($(form.dataset.liveTable), liveUrl(form));
        return;
    }

    if (!form.matches('form[data-ajax]')) return;
    event.preventDefault();

    if (form.dataset.confirm) {
        const ok = await confirmDialog(form.dataset.confirm, form.dataset.confirmLabel ?? undefined);
        if (!ok) return;
    }

    clearErrors(form);
    setBusy(form, true);

    try {
        const response = await fetch(form.action, {
            method: 'POST',
            body: new FormData(form),
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrfToken(),
            },
        });
        const data = await response.json().catch(() => ({}));

        if (response.status === 422 && data.errors) {
            showErrors(form, data.errors);
            return;
        }
        if (!response.ok) {
            toast(data.message ?? 'Terjadi kesalahan. Coba lagi.', 'danger');
            return;
        }

        const modalEl = form.closest('.modal');
        if (modalEl) Modal.getInstance(modalEl)?.hide();
        toast(data.message ?? 'Berhasil disimpan.');

        if (form.dataset.refresh) await loadRegion($(form.dataset.refresh), window.location.href);
        if (form.dataset.redirect) window.location.href = form.dataset.redirect;
    } catch {
        toast('Koneksi bermasalah. Periksa jaringan Anda lalu coba lagi.', 'danger');
    } finally {
        setBusy(form, false);
    }
});

/* ------------------------------------------------------------------ Flash */
function showFlash() {
    const flash = $('#flash');
    if (!flash) return;
    if (flash.dataset.success) toast(flash.dataset.success);
    if (flash.dataset.error) toast(flash.dataset.error, 'danger');
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', showFlash);
else showFlash();
