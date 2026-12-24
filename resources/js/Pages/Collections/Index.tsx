import { AdminFlash } from '@/Components/admin/AdminFlash';
import { Badge } from '@/Components/ui/Badge';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { EmptyState } from '@/Components/ui/EmptyState';
import { Pagination, PaginationLink } from '@/Components/ui/Pagination';
import PublicLayout from '@/Layouts/PublicLayout';
import { PageProps } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { FolderKanban, Lock } from 'lucide-react';

interface CollectionSummary {
    id: number;
    name: string;
    slug: string;
    description: string | null;
    is_public: boolean;
    is_featured: boolean;
    products_count: number;
    author: string;
    author_username: string | null;
}

interface Props {
    collections: { data: CollectionSummary[]; links: PaginationLink[]; total: number };
    mine: CollectionSummary[];
}

function CollectionGrid({ items }: { items: CollectionSummary[] }) {
    return (
        <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            {items.map((c) => (
                <li key={c.id}>
                    <Card className="flex h-full flex-col justify-between p-5 transition-shadow hover:shadow-md">
                        <div>
                            <div className="flex flex-wrap items-center gap-2">
                                <Link href={`/collections/${c.slug}`} className="text-lg font-semibold hover:underline">
                                    {c.name}
                                </Link>
                                {!c.is_public && (
                                    <Badge variant="default">
                                        <Lock className="mr-1 h-3 w-3" aria-hidden="true" />
                                        Private
                                    </Badge>
                                )}
                            </div>
                            {c.description && <p className="mt-1 line-clamp-2 text-sm text-muted-foreground">{c.description}</p>}
                        </div>
                        <p className="mt-4 text-xs text-muted-foreground">
                            {c.products_count} {c.products_count === 1 ? 'product' : 'products'} · Curated by {c.author}
                        </p>
                    </Card>
                </li>
            ))}
        </ul>
    );
}

export default function CollectionsIndex({ collections, mine }: Props) {
    const { auth } = usePage<PageProps>().props;

    return (
        <PublicLayout>
            <Head title="Curated AI &amp; SaaS Product Collections" />
            <div className="mx-auto w-full max-w-[1440px] px-4 py-10 sm:px-6 lg:px-8 xl:px-10">
                <AdminFlash />
                <header className="mb-8 flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <h1 className="text-3xl font-semibold tracking-tight">Collections</h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Curated lists of AI SaaS tools organized by workflow and use case.
                        </p>
                    </div>
                    {auth?.user && (
                        <Button asChild>
                            <Link href="/dashboard/collections/create">New collection</Link>
                        </Button>
                    )}
                </header>

                {mine.length > 0 && (
                    <section aria-labelledby="my-collections" className="mb-10">
                        <h2 id="my-collections" className="mb-3 text-lg font-semibold">
                            Your collections
                        </h2>
                        <CollectionGrid items={mine} />
                    </section>
                )}

                <section aria-labelledby="public-collections">
                    <h2 id="public-collections" className="mb-3 text-lg font-semibold">
                        Public collections
                    </h2>
                    {collections.data.length === 0 ? (
                        <EmptyState
                            icon={<FolderKanban className="h-6 w-6" aria-hidden="true" />}
                            title="No public collections yet"
                            description="Be the first to curate a list of your favorite AI tools."
                            action={
                                auth?.user ? (
                                    <Button asChild>
                                        <Link href="/dashboard/collections/create">Create a collection</Link>
                                    </Button>
                                ) : undefined
                            }
                        />
                    ) : (
                        <CollectionGrid items={collections.data} />
                    )}
                    <Pagination links={collections.links} className="mt-6" />
                </section>
            </div>
        </PublicLayout>
    );
}
