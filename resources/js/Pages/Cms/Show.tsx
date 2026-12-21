import { formatDate } from '@/lib/format';
import { MarkdownContent } from '@/Components/content/MarkdownContent';
import PublicLayout from '@/Layouts/PublicLayout';
import { Head, Link, usePage } from '@inertiajs/react';
import { Pencil } from 'lucide-react';

interface Props {
    page: {
        id: number;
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
    const isAdmin = (usePage().props as { auth?: { is_admin?: boolean } }).auth?.is_admin === true;
    return (
        <PublicLayout>
            <Head title={page.seo.meta_title}>
                {page.seo.meta_description && <meta head-key="description" name="description" content={page.seo.meta_description} />}
                {page.seo.meta_keywords && <meta head-key="keywords" name="keywords" content={page.seo.meta_keywords} />}
                <link head-key="canonical" rel="canonical" href={page.seo.canonical_url} />
                <meta head-key="og:title" property="og:title" content={page.seo.meta_title} />
                {page.seo.meta_description && <meta head-key="og:description" property="og:description" content={page.seo.meta_description} />}
                <meta head-key="og:type" property="og:type" content="website" />
                <meta head-key="og:url" property="og:url" content={page.seo.canonical_url} />
                {page.seo.og_image_url && <meta head-key="og:image" property="og:image" content={page.seo.og_image_url} />}
                {page.seo.noindex && <meta head-key="robots" name="robots" content="noindex, nofollow" />}
            </Head>

            <article className="mx-auto max-w-3xl px-4 py-12 sm:px-6 lg:px-8">
                <header className="mb-8 border-b border-border pb-6">
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <h1 className="text-3xl font-bold tracking-tight sm:text-4xl">{page.title}</h1>
                        {isAdmin && (
                            <Link
                                href={`/admin/pages/${page.id}/edit`}
                                className="inline-flex items-center gap-1.5 rounded-md border border-border px-3 py-1.5 text-sm text-muted-foreground hover:text-foreground"
                            >
                                <Pencil className="h-3.5 w-3.5" aria-hidden="true" />
                                Edit page
                            </Link>
                        )}
                    </div>
                    {page.excerpt && <p className="mt-3 text-lg text-muted-foreground">{page.excerpt}</p>}
                    {page.updated_at && (
                        <p className="mt-3 text-xs text-muted-foreground">
                            Last updated {formatDate(page.updated_at)}
                        </p>
                    )}
                </header>

                <MarkdownContent content={page.content} />
            </article>
        </PublicLayout>
    );
}
