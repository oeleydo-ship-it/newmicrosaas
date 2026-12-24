import type { SeoMeta } from '@/Components/seo/SeoHead';
import { renderPage } from '@/Components/seo/renderPage';
import { ToastProvider } from '@/Components/ui/Toast';
import { withSiteName } from '@/lib/siteTitle';
import { createInertiaApp } from '@inertiajs/react';
import createServer from '@inertiajs/react/server';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import ReactDOMServer from 'react-dom/server';
import { route } from '../../vendor/tightenco/ziggy';

const defaultAppName = import.meta.env.VITE_APP_NAME || 'NewMicroSaaS';

createServer((page) => {
    // The name the server resolved (saved setting, else APP_NAME), as in the Blade head and window.__SITE_NAME__.
    const siteName = (page.props as { seo_meta?: SeoMeta }).seo_meta?.og['og:site_name'] || defaultAppName;

    return createInertiaApp({
        page,
        render: ReactDOMServer.renderToString,
        title: (title) => withSiteName(title, siteName),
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
