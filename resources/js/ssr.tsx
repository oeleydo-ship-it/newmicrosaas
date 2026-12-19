import { renderPage } from '@/Components/seo/renderPage';
import { ToastProvider } from '@/Components/ui/Toast';
import { createInertiaApp } from '@inertiajs/react';
import createServer from '@inertiajs/react/server';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import ReactDOMServer from 'react-dom/server';
import { route } from '../../vendor/tightenco/ziggy';

const defaultAppName = import.meta.env.VITE_APP_NAME || 'NewMicroSaaS';

createServer((page) => {
    const settings = (page.props as { settings?: Record<string, unknown> })?.settings;
    const siteName =
        (typeof settings?.app_name === 'string' && settings.app_name.trim()) || defaultAppName;

    return createInertiaApp({
        page,
        render: ReactDOMServer.renderToString,
        title: (title) => {
            if (!title) return siteName;
            if (title.toLowerCase().includes(siteName.toLowerCase())) return title;
            return `${title} — ${siteName}`;
        },
        resolve: (name) =>
            resolvePageComponent(
                `./Pages/${name}.tsx`,
                import.meta.glob('./Pages/**/*.tsx'),
            ),
        setup: ({ App, props }) => {
            /* eslint-disable */
            (global as any).route = (name: any, params: any, absolute: any) =>
                route(name, params as any, absolute, {
                    ...page.props.ziggy,
                    location: new URL(page.props.ziggy.location),
                });
            /* eslint-enable */

            return (
                <ToastProvider>
                    <App {...props}>{renderPage as never}</App>
                </ToastProvider>
            );
        },
    });
});
