import { ProductCard, ProductCardData } from '@/Components/domain/ProductCard';
import { Badge } from '@/Components/ui/Badge';
import { Button } from '@/Components/ui/Button';
import { EmptyState } from '@/Components/ui/EmptyState';
import PublicLayout from '@/Layouts/PublicLayout';
import { Head, Link } from '@inertiajs/react';
import { ArrowLeftRight, Layers } from 'lucide-react';

interface AlternativeCard extends ProductCardData {
    compare_url: string;
    is_curated: boolean;
}

interface Props {
    product: {
        id: number;
        name: string;
        slug: string;
        tagline: string | null;
        logo_url: string | null;
        pricing_model: string;
        categories: { name: string; slug: string }[];
    };
    alternatives: AlternativeCard[];
    seo: { canonical: string };
}

export default function Alternatives({ product, alternatives, seo }: Props) {
    return (
        <PublicLayout>
            <Head title={`Best ${product.name} Alternatives`}>
                <link head-key="canonical" rel="canonical" href={seo.canonical} />
            </Head>
            <div className="mx-auto w-full max-w-[1440px] px-4 py-10 sm:px-6 lg:px-8 xl:px-10">
                <div className="mb-4 text-sm text-muted-foreground">
                    <Link href="/alternatives" className="hover:underline">
                        Alternatives
                    </Link>{' '}
                    /{' '}
                    <Link href={`/products/${product.slug}`} className="hover:underline">
                        {product.name}
                    </Link>
                </div>

                <header className="mb-8 flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h1 className="text-3xl font-semibold tracking-tight">Best {product.name} Alternatives</h1>
                        {product.tagline && <p className="mt-1 text-base text-muted-foreground">{product.tagline}</p>}
                    </div>
                    <Button asChild variant="secondary">
                        <Link href={`/products/${product.slug}`}>Back to {product.name}</Link>
                    </Button>
                </header>

                {alternatives.length === 0 ? (
                    <EmptyState
                        icon={<Layers className="h-6 w-6" aria-hidden="true" />}
                        title={`No alternatives found for ${product.name} yet`}
                        description="Alternatives require matching categories and overlapping tags or features."
                        action={
                            <Button asChild variant="secondary">
                                <Link href="/products">Browse all products</Link>
                            </Button>
                        }
                    />
                ) : (
                    <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        {alternatives.map((alt) => (
                            <li key={alt.id} className="flex flex-col gap-2">
                                <div className="relative">
                                    {alt.is_curated && (
                                        <div className="mb-1">
                                            <Badge variant="primary">Editor pick</Badge>
                                        </div>
                                    )}
                                    <ProductCard product={alt} />
                                </div>
                                <Button asChild size="sm" variant="secondary" className="w-full">
                                    <Link href={alt.compare_url}>
                                        <ArrowLeftRight className="mr-1.5 h-3.5 w-3.5" aria-hidden="true" />
                                        Compare {product.name} vs {alt.name}
                                    </Link>
                                </Button>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </PublicLayout>
    );
}
