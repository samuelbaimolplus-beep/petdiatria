import { loadPage, mountPage, navigate } from './navigation';

export default function initModalManager() {
    const dialog = document.querySelector('#clinic-action-dialog');
    if (!dialog) return;
    const content = dialog.querySelector('[data-dialog-content]');
    const status = dialog.querySelector('[role="status"]');
    let request;
    let submitting = false;

    dialog.addEventListener('cancel', event => {
        if (submitting) event.preventDefault();
    });
    dialog.addEventListener('close', () => {
        request?.abort();
        content.replaceChildren();
    });
    dialog.querySelector('[data-dialog-close]').addEventListener('click', () => {
        if (!submitting) dialog.close();
    });
    document.addEventListener('petdiatria:navigation-start', () => {
        if (dialog.open && !submitting) dialog.close();
    });

    async function cargar(url) {
        request?.abort();
        const loading = new AbortController();
        request = loading;
        status.textContent = 'Cargando…';
        try {
            const result = await loadPage(url, loading.signal);
            if (loading.signal.aborted) return;
            if (!result) {
                location.assign(url);
                return;
            }
            result.content.querySelectorAll('[data-page-navigation]').forEach(node => node.remove());
            mountPage(content, result.content);
            status.textContent = '';
        } catch (error) {
            if (!loading.signal.aborted) status.textContent = 'No se pudo cargar el formulario. Vuelve a intentarlo.';
        }
    }

    document.addEventListener('click', event => {
        const link = event.target.closest?.('a[data-modal], a[data-drawer]');
        if (!link || event.defaultPrevented || event.button || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey
            || new URL(link.href).origin !== location.origin) return;
        event.preventDefault();
        if (submitting) return;
        dialog.classList.toggle('clinic-drawer', link.hasAttribute('data-drawer'));
        content.replaceChildren();
        if (!dialog.open) dialog.showModal();
        cargar(link.href);
    });

    content.addEventListener('click', event => {
        const link = event.target.closest?.('a[href]');
        if (!link || !link.hasAttribute('data-modal-close')) return;
        event.preventDefault();
        if (!submitting) dialog.close();
    });

    content.addEventListener('submit', event => {
        const form = event.target;
        if (event.defaultPrevented || form.method !== 'get') return;
        event.preventDefault();
        const url = new URL(form.action);
        url.search = new URLSearchParams(new FormData(form, event.submitter));
        cargar(url);
    });

    document.addEventListener('submit', async event => {
        const form = event.target;
        const dentroDelDialogo = content.contains(form) && form.matches('form[data-modal-submit]');
        if (event.defaultPrevented || (!dentroDelDialogo && !form.matches('form[data-inline-submit]'))) return;
        const feedback = dentroDelDialogo ? status : form.querySelector('[data-async-status]');
        event.preventDefault();
        if (submitting) return;
        submitting = true;
        const submitter = event.submitter;
        const data = new FormData(form, submitter);
        submitter?.setAttribute('disabled', '');
        form.querySelectorAll('[data-modal-error]').forEach(node => node.remove());
        feedback.textContent = 'Guardando…';
        try {
            const response = await fetch(form.action, {
                method: form.method, body: data,
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            const result = await response.json();
            if (response.status === 422) {
                for (const [key, errors] of Object.entries(result.errors ?? {})) {
                    const name = key.replace(/\.([^.]+)/g, '[$1]');
                    const field = [...form.elements].find(item =>
                        item.name === name || item.name === `${key}[]`);
                    if (!field) continue;
                    const message = document.createElement('p');
                    message.dataset.modalError = '';
                    message.className = 'mt-1 text-sm text-rose-700';
                    message.textContent = errors.join(' ');
                    field.insertAdjacentElement('afterend', message);
                }
                feedback.textContent = Object.values(result.errors ?? {}).flat().join(' ') || result.message;
                return;
            }
            if (!response.ok || !result.message) throw new Error(result.message);
            if (dentroDelDialogo) dialog.close();
            window.Alpine.store('toast').success(result.message);
            const detail = { ...result, form: form.action };
            document.dispatchEvent(new CustomEvent('petdiatria:record-updated', { detail }));
            const destino = dentroDelDialogo ? location.href : (result.refresh ?? location.href);
            await navigate(destino, { historyMode: 'replace', focus: false });
        } catch (error) {
            feedback.textContent = error.message || 'No se pudo confirmar el guardado. Revisa el listado antes de reintentar.';
        } finally {
            submitting = false;
            submitter?.removeAttribute('disabled');
        }
    });
}
