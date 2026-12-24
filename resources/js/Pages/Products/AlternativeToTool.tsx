import { ProductCard, ProductCardData } from '@/Components/domain/ProductCard';
import { ToolLinks } from '@/Components/domain/ToolLinks';
import { Button } from '@/Components/ui/Button';
import { EmptyState } from '@/Components/ui/EmptyState';
import PublicLayout from '@/Layouts/PublicLayout';
import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Layers } from 'lucide-react';

interface Props {
    tool: { name: string; slug: string };
    alternatives: ProductCardData[];
    related_tools: { name: string; slug: string }[];
    seo: {
        title: string;
        description: string;
        canonical: string;
        json_ld: Record<string, unknown>;
    };
}

export default function AlternativeToTool({ tool, alternatives, related_tools, seo }: Props) {
    return (
        <PublicLayout>
            <Head title={seo.title}>
                <meta head-key="description" name="description" content={seo.description} />
                <link head-key="canonical" rel="canonical" href={seo.canonical} />
                <meta head-key="og:title" property="og:title" content={seo.title} />
                <meta head-key="og:description" property="og:description" content={seo.description} />
                <meta head-key="og:url" property="og:url" content={seo.canonical} />
            </Head>

            <script
                type="application/ld+json"
                dangerouslySetInnerHTML={{ __html: JSON.stringify(seo.json_ld).replace(/</g, '\\u003c') }}
            />

            <div className="mx-auto w-full max-w-[1440px] px-4 py-10 sm:px-6 lg:px-8 xl:px-10">
                <Link href="/alternatives" className="mb-4 inline-flex items-center gap-1.5 text-sm text-muted-foreground hover:text-foreground">
                    <ArrowLeft className="h-4 w-4" aria-hidden="true" />
                    All Alternatives
                </Link>

                <header className="mb-8 border-b border-border pb-6">
                    <h1 className="text-3xl font-bold tracking-tight sm:text-4xl">
                        Best {tool.name} Alternatives ({new Date().getFullYear()})
                    </h1>
                    <p className="mt-2 max-w-2xl text-sm text-muted-foreground">{seo.description}</p>
                </header>

                {alternatives.length === 0 ? (
                    <EmptyState
                        icon={<Layers className="h-6 w-6" aria-hidden="true" />}
                        title={`No ${tool.name} alternatives listed yet`}
                        description={`Building an indie or micro-SaaS alternative to ${tool.name}? Submit your product and tag ${tool.name} in "Alternative To".`}
                        action={
                            <Button asChild>
                                <Link href="/submit">Submit your alternative</Link>
                            </Button>
                        }
                    />
                ) : (
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        {alternatives.map((p) => (
                            <ProductCard key={p.id} product={p} />
                        ))}
                    </div>
                )}

                {related_tools.length > 0 && (
                    <section aria-labelledby="related-tools" className="mt-12 border-t border-border pt-8">
                        <h2 id="related-tools" className="mb-4 text-lg font-semibold">
                            Related alternatives
                        </h2>
                        <ToolLinks tools={related_tools} />
                    </section>
                )}
            </div>
        </PublicLayout>
    );
}
