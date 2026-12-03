const pageSelector = 'main[data-clinic-page]';

export async function loadPage(url, signal) {
    const response = await fetch(url, {
        headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
        signal,
    });
    if (!response.ok || new URL(response.url).origin !== location.origin || !response.headers.get('content-type')?.includes('text/html')) return null;
    const page = new DOMParser().parseFromString(await response.text(), 'text/html');
    const content = page.querySelector(pageSelector);
    return content ? { page, content, url: response.url } : null;
}

export function mountPage(container, content) {
    const incoming = document.importNode(content, true);
    const scripts = [...incoming.querySelectorAll('script:not([src]):not([type])')];
    container.replaceChildren(...incoming.childNodes);
    for (const original of scripts) {
        const script = document.createElement('script');
        script.textContent = original.textContent;
        original.replaceWith(script);
    }
    window.renderIcons?.();
    document.dispatchEvent(new CustomEvent('petdiatria:page-mounted', { detail: { container } }));
}

let activeRequest;
export async function navigate(url, { historyMode = 'push', focus = true } = {}) {
    const current = document.querySelector(pageSelector);
    if (!current) return;
    activeRequest?.abort();
    const request = new AbortController();
    activeRequest = request;
    current.setAttribute('aria-busy', 'true');
    try {
        const result = await loadPage(url, request.signal);
        if (request.signal.aborted) return;
        if (!result) {
            location.assign(url);
            return;
        }

        const destination = new URL(result.url);
        destination.hash = new URL(url, location.href).hash;
        if (historyMode === 'push' && destination.href !== location.href) history.pushState(null, '', destination);
        if (historyMode === 'replace') history.replaceState(null, '', destination);
        document.title = result.page.title;
        mountPage(current, result.content);
        syncNavigation(result.page);
        if (focus) {
            current.focus({ preventScroll: true });
            const anchor = destination.hash && document.getElementById(destination.hash.slice(1));
            if (anchor) anchor.scrollIntoView();
            else window.scrollTo(0, 0);
        }
        return true;
    } catch (error) {
        if (!request.signal.aborted) location.assign(url);
    } finally {
        if (activeRequest === request) current.removeAttribute('aria-busy');
    }
}

function syncNavigation(page) {
    const selector = '[data-clinic-nav] a[href]';
    const states = new Map(
        [...page.querySelectorAll(selector)].map(link => [
            link.closest('[data-clinic-nav]').dataset.clinicNav + link.getAttribute('href'), link,
        ]),
    );
    for (const link of document.querySelectorAll(selector)) {
        const updated = states.get(link.closest('[data-clinic-nav]').dataset.clinicNav + link.getAttribute('href'));
        if (!updated) continue;
        link.className = updated.className;
        const active = updated.getAttribute('aria-current');
        if (active) link.setAttribute('aria-current', active);
        else link.removeAttribute('aria-current');
    }
}

export function initNavigation() {
    if (!document.querySelector(pageSelector)) return;
    window.addEventListener('petdiatria:navigate', event => {
        const url = new URL(event.detail, location.href);
        if (url.origin === location.origin) navigate(url);
    });
    document.addEventListener('click', event => {
        const link = event.target.closest?.('a[href]');
        if (!link || event.defaultPrevented || event.button || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey
            || link.target || link.hasAttribute('download') || link.matches('[data-native-nav], [data-modal], [data-drawer]')
            || link.closest('dialog')) return;
        const url = new URL(link.href);
        if (url.origin !== location.origin || (url.pathname === location.pathname && url.search === location.search && url.hash)
            || /\/(?:exportar|storage|descargar|descarga|comprobante|carnet|consentimiento|receta)(?:\/|$)/.test(url.pathname)
            || !link.closest(`${pageSelector}, [data-clinic-nav], header`)) return;
        event.preventDefault();
        document.dispatchEvent(new CustomEvent('petdiatria:navigation-start'));
        navigate(url);
    });
    document.addEventListener('submit', event => {
        const form = event.target;
        if (event.defaultPrevented || !form.matches('form[data-clinic-filter]')) return;
        event.preventDefault();
        const url = new URL(form.action);
        url.search = new URLSearchParams(new FormData(form, event.submitter));
        navigate(url);
    });
    window.addEventListener('popstate', () => {
        document.dispatchEvent(new CustomEvent('petdiatria:navigation-start'));
        navigate(location.href, { historyMode: 'none' });
    });
}
