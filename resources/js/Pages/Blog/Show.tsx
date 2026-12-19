import { MarkdownContent } from '@/Components/content/MarkdownContent';
import { encodeJsonLd } from '@/Components/seo/SeoHead';
import { Badge } from '@/Components/ui/Badge';
import { Card } from '@/Components/ui/Card';
import PublicLayout from '@/Layouts/PublicLayout';
import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Calendar, Clock } from 'lucide-react';

interface RelatedCard {
    id: number;
    title: string;
    slug: string;
    excerpt: string | null;
    category: string | null;
    reading_time_minutes: number;
}

interface Props {
    post: {
        id: number;
        title: string;
        slug: string;
        excerpt: string | null;
        content: string;
        cover_image_url: string | null;
        category: string | null;
        tags: string[];
        reading_time_minutes: number;
        views_count: number;
        author: string;
        published_at: string | null;
        updated_at: string | null;
        faq_schema: { question: string; answer: string }[];
        seo: {
            meta_title: string;
            meta_description: string;
            focus_keyword: string | null;
            canonical_url: string;
            og_image_url: string | null;
            noindex: boolean;
            json_ld: Record<string, unknown>;
        };
    };
    related: RelatedCard[];
}

export default function Show({ post, related }: Props) {
    const faqJsonLd =
        post.faq_schema.length > 0
            ? {
                  '@context': 'https://schema.org',
                  '@type': 'FAQPage',
                  mainEntity: post.faq_schema.map((f) => ({
                      '@type': 'Question',
                      name: f.question,
                      acceptedAnswer: { '@type': 'Answer', text: f.answer },
                  })),
              }
            : null;

    return (
        <PublicLayout>
            <Head title={post.seo.meta_title}>
                {post.seo.meta_description && <meta head-key="description" name="description" content={post.seo.meta_description} />}
                <link head-key="canonical" rel="canonical" href={post.seo.canonical_url} />
                <meta head-key="og:title" property="og:title" content={post.seo.meta_title} />
                {post.seo.meta_description && <meta head-key="og:description" property="og:description" content={post.seo.meta_description} />}
                <meta head-key="og:type" property="og:type" content="article" />
                <meta head-key="og:url" property="og:url" content={post.seo.canonical_url} />
                {post.seo.og_image_url && <meta head-key="og:image" property="og:image" content={post.seo.og_image_url} />}
                <meta head-key="twitter:card" name="twitter:card" content="summary_large_image" />
                <meta head-key="twitter:title" name="twitter:title" content={post.seo.meta_title} />
                {post.seo.meta_description && <meta head-key="twitter:description" name="twitter:description" content={post.seo.meta_description} />}
                {post.seo.noindex && <meta head-key="robots" name="robots" content="noindex, nofollow" />}
            </Head>

            {faqJsonLd && <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: encodeJsonLd(faqJsonLd) }} />}

            <article className="mx-auto max-w-3xl px-4 py-10 sm:px-6 lg:px-8">
                <Link href="/blog" className="mb-6 inline-flex items-center gap-1.5 text-sm text-muted-foreground hover:text-foreground">
                    <ArrowLeft className="h-4 w-4" />
                    Back to Blog
                </Link>

                <header className="mb-8">
                    <div className="mb-3 flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                        {post.category && <Badge variant="primary">{post.category}</Badge>}
                        <span className="inline-flex items-center gap-1">
                            <Clock className="h-3.5 w-3.5" />
                            {post.reading_time_minutes} min read
                        </span>
                        {post.published_at && (
                            <span className="inline-flex items-center gap-1">
                                <Calendar className="h-3.5 w-3.5" />
                                {new Date(post.published_at).toLocaleDateString()}
                            </span>
                        )}
                        <span>By {post.author}</span>
                    </div>

                    <h1 className="text-3xl font-bold tracking-tight sm:text-4xl">{post.title}</h1>
                    {post.excerpt && <p className="mt-3 text-lg leading-relaxed text-muted-foreground">{post.excerpt}</p>}

                    {post.cover_image_url && (
                        <div className="mt-6 overflow-hidden rounded-xl border border-border bg-muted/30">
                            <img
                                src={post.cover_image_url}
                                alt={post.title}
                                className="mx-auto max-h-[520px] w-full object-contain"
                            />
                        </div>
                    )}
                </header>

                <MarkdownContent content={post.content} />

                {post.faq_schema.length > 0 && (
                    <section className="mt-10 rounded-xl border border-border bg-surface p-6">
                        <h2 className="mb-4 text-xl font-semibold">Frequently Asked Questions</h2>
                        <div className="space-y-4">
                            {post.faq_schema.map((item, i) => (
                                <div key={i} className="border-b border-border pb-4 last:border-b-0 last:pb-0">
                                    <h3 className="font-medium text-foreground">{item.question}</h3>
                                    <p className="mt-1 text-sm leading-relaxed text-muted-foreground">{item.answer}</p>
                                </div>
                            ))}
                        </div>
                    </section>
                )}

                {post.tags.length > 0 && (
                    <div className="mt-8 flex flex-wrap gap-2 border-t border-border pt-6">
                        {post.tags.map((tag) => (
                            <Badge key={tag} variant="default">
                                #{tag}
                            </Badge>
                        ))}
                    </div>
                )}

                {related.length > 0 && (
                    <section className="mt-12 border-t border-border pt-8">
                        <h2 className="mb-4 text-lg font-semibold">Related Articles</h2>
                        <div className="grid gap-4 sm:grid-cols-3">
                            {related.map((r) => (
                                <Link key={r.id} href={`/blog/${r.slug}`} className="group block">
                                    <Card className="h-full p-4 transition-shadow hover:shadow-md">
                                        <p className="text-xs text-muted-foreground">{r.reading_time_minutes} min read</p>
                                        <h3 className="mt-1 text-sm font-semibold group-hover:text-primary">{r.title}</h3>
                                    </Card>
                                </Link>
                            ))}
                        </div>
                    </section>
                )}
            </article>
        </PublicLayout>
    );
}
