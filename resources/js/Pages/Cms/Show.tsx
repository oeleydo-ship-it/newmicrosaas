import { MarkdownContent } from '@/Components/content/MarkdownContent';
import PublicLayout from '@/Layouts/PublicLayout';
import { Head } from '@inertiajs/react';

interface Props {
    page: {
        title: string;
        slug: string;
        excerpt: string | null;
        content: string;
        updated_at: string | null;
        published_at: string | null;
        seo: {
            meta_title: string;
            meta_description: string | null;
            meta_keywords: string | null;
            canonical_url: string;
            og_image_url: string | null;
            noindex: boolean;
        };
    };
}

export default function Show({ page }: Props) {
    return (
        <PublicLayout>
            <Head title={page.seo.meta_title}>
                {page.seo.meta_description && <meta name="description" content={page.seo.meta_description} />}
                {page.seo.meta_keywords && <meta name="keywords" content={page.seo.meta_keywords} />}
                <link rel="canonical" href={page.seo.canonical_url} />
                <meta property="og:title" content={page.seo.meta_title} />
                {page.seo.meta_description && <meta property="og:description" content={page.seo.meta_description} />}
                <meta property="og:type" content="website" />
                <meta property="og:url" content={page.seo.canonical_url} />
                {page.seo.og_image_url && <meta property="og:image" content={page.seo.og_image_url} />}
                {page.seo.noindex && <meta name="robots" content="noindex, nofollow" />}
            </Head>

            <article className="mx-auto max-w-3xl px-4 py-12 sm:px-6 lg:px-8">
                <header className="mb-8 border-b border-border pb-6">
                    <h1 className="text-3xl font-bold tracking-tight sm:text-4xl">{page.title}</h1>
                    {page.excerpt && <p className="mt-3 text-lg text-muted-foreground">{page.excerpt}</p>}
                    {page.updated_at && (
                        <p className="mt-3 text-xs text-muted-foreground">
                            Last updated {new Date(page.updated_at).toLocaleDateString()}
                        </p>
                    )}
                </header>

                <MarkdownContent content={page.content} />
            </article>
        </PublicLayout>
    );
}
