const marker = '_simrs_debug';
const startText = 'Buka menu atau jalankan tindakan untuk melihat request.';

function initializeDebugPanel() {
    if (!document.querySelector('[data-debug-panel]')) return;

    let enabled = false;
    let sequence = 0;
    let result = '';
    const nativeFetch = window.fetch.bind(window);

    function render() {
        const panel = document.querySelector('[data-debug-panel]');
        if (!panel) return;
        panel.querySelector('[data-debug-output]').hidden = !enabled;
        const toggle = panel.querySelector('[data-debug-toggle]');
        toggle.textContent = enabled ? 'Tutup debug' : 'Debug sesi';
        toggle.setAttribute('aria-expanded', String(enabled));
        panel.querySelector('[data-debug-result]').textContent = result;
    }

    function show(encoded) {
        try {
            const bytes = Uint8Array.from(atob(encoded), character => character.charCodeAt(0));
            const report = JSON.parse(new TextDecoder().decode(bytes));
            const lines = report.entries.map(({ category, message, sql, sqlstate, connection, component, duration_ms, file, line }) => [
                `[${category}] ${message}`,
                [connection && `DB ${connection}`, sqlstate && `SQLSTATE ${sqlstate}`, component, duration_ms != null && `${duration_ms} ms`].filter(Boolean).join(' · '),
                sql,
                file && `${file}:${line}`,
            ].filter(Boolean).join('\n'));
            result = [`Request ${report.requestId.slice(0, 8)}`, ...lines, report.truncated && 'Sebagian detail dipotong.'].filter(Boolean).join('\n\n');
            render();
        } catch {
            result = 'Detail debug tidak dapat dibaca.';
            render();
        }
    }

    const meta = document.querySelector('meta[name="simrs-debug-response"]');
    const pageUrl = new URL(window.location.href);
    if (pageUrl.searchParams.has(marker)) {
        pageUrl.searchParams.delete(marker);
        history.replaceState(history.state, '', pageUrl);
    }
    if (meta?.content) {
        enabled = true;
        show(meta.content);
        meta.remove();
    }

    function debugUrl(value) {
        const url = new URL(value, window.location.href);
        if (url.origin !== window.location.origin || url.searchParams.has('signature')) return null;
        url.searchParams.set(marker, '1');
        return url;
    }

    document.addEventListener('click', event => {
        if (event.target.closest('[data-debug-toggle]')) {
            enabled = !enabled;
            sequence++;
            result = enabled ? startText : '';
            render();
            return;
        }
        if (!enabled) return;
        if (event.target.closest('[data-debug-reload]')) {
            const url = debugUrl(location.href);
            if (url) location.assign(url);
            return;
        }
        const link = event.target.closest('a[href]');
        if (!link || link.hasAttribute('download') || (link.target && link.target !== '_self')
            || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        const href = link.getAttribute('href');
        if (href.startsWith('#')) return;
        const url = debugUrl(link.href);
        if (!url) return;
        link.href = url;
        setTimeout(() => link.setAttribute('href', href), 0);
    }, true);

    document.addEventListener('submit', event => {
        if (!enabled || !(event.target instanceof HTMLFormElement)) return;
        const form = event.target;
        if (form.target && form.target !== '_self') return;
        const url = debugUrl(form.action);
        if (!url) return;
        if (form.method === 'get') {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = marker;
            input.value = '1';
            form.append(input);
            setTimeout(() => input.remove(), 0);
            return;
        }
        const action = form.getAttribute('action');
        form.action = url;
        setTimeout(() => action === null ? form.removeAttribute('action') : form.setAttribute('action', action), 0);
    }, true);

    window.fetch = async (input, init) => {
        if (!enabled) return nativeFetch(input, init);
        const url = new URL(input instanceof Request ? input.url : input, window.location.href);
        if (url.origin !== window.location.origin || url.searchParams.has('signature')) {
            return nativeFetch(input, init);
        }
        const current = ++sequence;
        const headers = new Headers(init?.headers ?? (input instanceof Request ? input.headers : undefined));
        headers.set('X-Simrs-Debug', '1');
        try {
            const response = await nativeFetch(input, { ...init, headers });
            if (enabled && current === sequence) {
                const encoded = response.headers.get('Server-Timing')?.match(/simrs-debug;desc="([A-Za-z0-9+/=]+)"/)?.[1];
                if (encoded) {
                    show(encoded);
                } else {
                    result = 'Respons ini tidak memiliki detail debug.';
                    render();
                }
            }
            return response;
        } catch (error) {
            if (enabled && current === sequence) {
                result = 'Request gagal mencapai server.';
                render();
            }
            throw error;
        }
    };

    document.addEventListener('livewire:navigated', render);
    window.addEventListener('pagehide', () => {
        enabled = false;
        sequence++;
        result = '';
        render();
    });
    render();
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initializeDebugPanel, { once: true });
} else {
    initializeDebugPanel();
}
