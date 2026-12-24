import { AdminFlash } from '@/Components/admin/AdminFlash';
import { ProductCard, ProductCardData } from '@/Components/domain/ProductCard';
import { Badge } from '@/Components/ui/Badge';
import { Button } from '@/Components/ui/Button';
import { EmptyState } from '@/Components/ui/EmptyState';
import PublicLayout from '@/Layouts/PublicLayout';
import { Head, Link } from '@inertiajs/react';
import { FolderKanban, Lock } from 'lucide-react';

interface CollectionProduct extends ProductCardData {
    position: number;
    note: string | null;
}

interface Props {
    collection: {
        id: number;
        name: string;
        slug: string;
        description: string | null;
        is_public: boolean;
        author: string;
        author_username: string | null;
        can_edit: boolean;
        updated_at: string | null;
    };
    products: CollectionProduct[];
    seo: { title: string; canonical: string; noindex: boolean };
}

export default function CollectionShow({ collection, products, seo }: Props) {
    return (
        <PublicLayout>
            <Head title={seo.title}>
                <link head-key="canonical" rel="canonical" href={seo.canonical} />
                {seo.noindex && <meta head-key="robots" name="robots" content="noindex, follow" />}
            </Head>
            <div className="mx-auto w-full max-w-[1440px] px-4 py-10 sm:px-6 lg:px-8 xl:px-10">
                <AdminFlash />
                <div className="mb-4 text-sm text-muted-foreground">
                    <Link href="/collections" className="hover:underline">
                        Collections
                    </Link>{' '}
                    / <span>{collection.name}</span>
                </div>

                <header className="mb-8 flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <div className="flex flex-wrap items-center gap-2">
                            <h1 className="text-3xl font-semibold tracking-tight">{collection.name}</h1>
                            {!collection.is_public && (
                                <Badge variant="default">
                                    <Lock className="mr-1 h-3 w-3" aria-hidden="true" />
                                    Private
                                </Badge>
                            )}
                        </div>
                        {collection.description && <p className="mt-2 max-w-2xl text-sm text-muted-foreground">{collection.description}</p>}
                        <p className="mt-2 text-xs text-muted-foreground">
                            Curated by{' '}
                            {collection.author_username ? (
                                <Link href={`/u/${collection.author_username}`} className="font-medium text-foreground hover:underline">
                                    {collection.author}
                                </Link>
                            ) : (
                                collection.author
                            )}{' '}
                            · {products.length} {products.length === 1 ? 'product' : 'products'}
                        </p>
                    </div>
                    {collection.can_edit && (
                        <Button asChild variant="secondary">
                            <Link href={`/collections/${collection.slug}/edit`}>Edit collection</Link>
                        </Button>
                    )}
                </header>

                {products.length === 0 ? (
                    <EmptyState
                        icon={<FolderKanban className="h-6 w-6" aria-hidden="true" />}
                        title="This collection has no products yet"
                        description={
                            collection.can_edit
                                ? 'Edit the collection to add and order products.'
                                : 'Products added to this collection will appear here.'
                        }
                        action={
                            collection.can_edit ? (
                                <Button asChild>
                                    <Link href={`/collections/${collection.slug}/edit`}>Add products</Link>
                                </Button>
                            ) : undefined
                        }
                    />
                ) : (
                    <ol className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        {products.map((p, i) => (
                            <li key={p.id} className="flex flex-col gap-1">
                                <span className="text-xs font-semibold text-muted-foreground">#{i + 1}</span>
                                <ProductCard product={p} />
                                {p.note && <p className="px-1 text-xs text-muted-foreground">{p.note}</p>}
                            </li>
                        ))}
                    </ol>
                )}
            </div>
        </PublicLayout>
    );
}
