import '../css/app.css';


import { renderPage } from '@/Components/seo/renderPage';
import { ToastProvider } from '@/Components/ui/Toast';
import { withSiteName } from '@/lib/siteTitle';
import { createInertiaApp } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createRoot, hydrateRoot } from 'react-dom/client';

const getSiteName = (): string => {
    const win = window as unknown as { __SITE_NAME__?: string };
    return (win.__SITE_NAME__ && win.__SITE_NAME__.trim()) || import.meta.env.VITE_APP_NAME || 'NewMicroSaaS';
};

createInertiaApp({
    title: (title) => withSiteName(title, getSiteName()),
    resolve: (name) =>
        resolvePageComponent(
            `./Pages/${name}.tsx`,
            import.meta.glob('./Pages/**/*.tsx'),
        ),
    setup({ el, App, props }) {
        const tree = (
            <ToastProvider>
                <App {...props}>{renderPage as never}</App>
            </ToastProvider>
        );
        // Server-rendered markup (Inertia SSR) is present: hydrate it instead of
        // wiping it. import.meta.env.SSR is always false in the client bundle.
        // The plain Blade fallback (views/seo/fallback) is not React markup: render() replaces it.
        if (el.hasChildNodes() && !el.querySelector(':scope > [data-server-fallback]')) {
            hydrateRoot(el, tree);
            return;
        }

        createRoot(el).render(tree);
    },
    progress: {
        color: '#F15A29',
    },
});
