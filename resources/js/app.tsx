import '../css/app.css';


import { ToastProvider } from '@/Components/ui/Toast';
import { createInertiaApp } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createRoot, hydrateRoot } from 'react-dom/client';

const getSiteName = (): string => {
    const win = window as unknown as { __SITE_NAME__?: string };
    return (win.__SITE_NAME__ && win.__SITE_NAME__.trim()) || import.meta.env.VITE_APP_NAME || 'NewMicroSaaS';
};

createInertiaApp({
    title: (title) => {
        const siteName = getSiteName();
        if (!title) return siteName;
        if (title.toLowerCase().includes(siteName.toLowerCase())) return title;
        return `${title} — ${siteName}`;
    },
    resolve: (name) =>
        resolvePageComponent(
            `./Pages/${name}.tsx`,
            import.meta.glob('./Pages/**/*.tsx'),
        ),
    setup({ el, App, props }) {
        const tree = (
            <ToastProvider>
                <App {...props} />
            </ToastProvider>
        );
        if (import.meta.env.SSR) {
            hydrateRoot(el, tree);
            return;
        }

        createRoot(el).render(tree);
    },
    progress: {
        color: '#F15A29',
    },
});
