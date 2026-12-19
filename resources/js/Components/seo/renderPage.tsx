import SeoHead from '@/Components/seo/SeoHead';
import { ComponentType, createElement, Fragment, ReactElement, ReactNode } from 'react';

type LayoutFn = (page: ReactNode) => ReactNode;
type PageComponent = ComponentType<Record<string, unknown>> & { layout?: LayoutFn | ComponentType<Record<string, unknown>>[] };

/**
 * Inertia's default page rendering (including persistent layouts), with the shared <SeoHead> beside it.
 * Passed as the render-prop child of <App>.
 */
export function renderPage({ Component, props, key }: { Component: PageComponent; props: Record<string, unknown>; key: unknown }): ReactElement {
    let child: ReactNode = createElement(Component, { key: key as string, ...props });
    if (typeof Component.layout === 'function') {
        child = (Component.layout as LayoutFn)(child);
    } else if (Array.isArray(Component.layout)) {
        // Outermost layout first: wrap from the innermost one outwards.
        for (const Layout of [...Component.layout].reverse()) {
            child = createElement(Layout, { ...props, children: child });
        }
    }

    return createElement(Fragment, null, createElement(SeoHead), child);
}
