import { router } from '@inertiajs/react';

import { store } from '@/routes/visits';

const countedPages = /^\/($|cart$|checkout$|products\/|collections\/)/;

/**
 * Reports each shop page a visitor opens. Pages can come from the prefetch
 * cache, so the server alone cannot see every view. Staff are not counted.
 */
export function startVisitCounter(): void {
    if (typeof window === 'undefined') {
        return;
    }

    let lastPath: string | null = null;

    router.on('navigate', (event) => {
        const path = window.location.pathname;
        const isEntry = lastPath === null;

        if (path === lastPath) {
            return;
        }

        lastPath = path;

        if (event.detail.page.props.auth?.user || !countedPages.test(path)) {
            return;
        }

        void fetch(store.url(), {
            method: 'POST',
            credentials: 'omit',
            keepalive: true,
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                path,
                entry: isEntry,
                referrer: isEntry ? document.referrer.slice(0, 2000) : null,
            }),
        }).catch(() => undefined);
    });
}
