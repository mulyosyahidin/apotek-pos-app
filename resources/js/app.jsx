import '../css/app.css';
import './bootstrap';

import { createInertiaApp, router } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createRoot } from 'react-dom/client';

// The store name from Pengaturan (the shared `store` prop), kept current on
// every visit. Not VITE_APP_NAME: that is fixed when the assets are built
// (in CI, from .env.example), so the server's settings never reached it.
let storeName = '';

const rememberStoreName = (page) => {
    storeName = page?.props?.store?.name?.trim() ?? '';
};

// Registered only so the browser offers "Install app"; it caches nothing.
if ('serviceWorker' in navigator && import.meta.env.PROD) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js').catch(() => {});
    });
}

createInertiaApp({
    // "Kasir - Apotek Redho"; without a store name, just "Kasir".
    title: (title) => {
        if (!storeName) {
            return title;
        }

        return title ? `${title} - ${storeName}` : storeName;
    },
    resolve: (name) =>
        resolvePageComponent(
            `./Pages/${name}.jsx`,
            import.meta.glob('./Pages/**/*.jsx'),
        ),
    setup({ el, App, props }) {
        rememberStoreName(props.initialPage);
        router.on('navigate', (event) => rememberStoreName(event.detail.page));

        const root = createRoot(el);

        root.render(<App {...props} />);
    },
    progress: {
        color: '#4B5563',
        showSpinner: true,
    },
});
