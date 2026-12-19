import { Head, usePage } from '@inertiajs/react';

/** Resolved head tags from App\Support\Seo\SeoMeta (server HTML and the `seo_meta` prop share one source). */
export interface SeoMeta {
    title: string;
    description: string;
    canonical: string;
    robots: string;
    og: Record<string, string>;
    twitter: Record<string, string>;
    json_ld: Record<string, unknown>[];
}

/** JSON for an ld+json script: "<" is escaped so text from posts can never close the tag. */
export const encodeJsonLd = (data: unknown): string => JSON.stringify(data).replace(/</g, '\\u003c');

/**
 * Keeps description, robots, canonical, OpenGraph, Twitter and JSON-LD tags in step with the current page.
 * Rendered once around every page (app.tsx / ssr.tsx). The head-keys match the inertia="…" keys the root
 * Blade view prints, so tags are replaced on navigation, never duplicated. A page's own <Head> may still set
 * the same keys; it mounts later and wins. The <title> stays with each page's <Head title>.
 */
export default function SeoHead() {
    const meta = (usePage().props as { seo_meta?: SeoMeta }).seo_meta;
    if (!meta) return null;

    return (
        <Head>
            <meta head-key="description" name="description" content={meta.description} />
            <meta head-key="robots" name="robots" content={meta.robots} />
            <link head-key="canonical" rel="canonical" href={meta.canonical} />
            {Object.entries(meta.og).map(([property, content]) => (
                <meta key={property} head-key={property} property={property} content={content} />
            ))}
            {Object.entries(meta.twitter).map(([name, content]) => (
                <meta key={name} head-key={name} name={name} content={content} />
            ))}
            {meta.json_ld.map((schema, i) => (
                <script
                    key={`ld-${i}`}
                    head-key={`ld-${i}`}
                    type="application/ld+json"
                    dangerouslySetInnerHTML={{ __html: encodeJsonLd(schema) }}
                />
            ))}
        </Head>
    );
}
