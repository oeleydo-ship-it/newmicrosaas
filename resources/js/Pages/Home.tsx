import { CategoryCard, CategoryCardData } from '@/Components/domain/CategoryCard';
import { NewsletterForm } from '@/Components/domain/NewsletterForm';
import { ProductCard, ProductCardData } from '@/Components/domain/ProductCard';
import { Button } from '@/Components/ui/Button';
import { EmptyState } from '@/Components/ui/EmptyState';
import { Input } from '@/Components/ui/Input';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/Components/ui/Tabs';
import PublicLayout from '@/Layouts/PublicLayout';
import { Head, Link } from '@inertiajs/react';
import { Rocket, Search } from 'lucide-react';
import { ReactNode } from 'react';

interface Feed {
    featured: ProductCardData[];
    trending: Record<'today' | 'week' | 'month' | 'all', ProductCardData[]>;
    todayLaunches: ProductCardData[];
    recent: ProductCardData[];
    topRated: ProductCardData[];
    categories: CategoryCardData[];
}

function Section({ id, title, action, children }: { id: string; title: string; action?: ReactNode; children: ReactNode }) {
    return (
        <section aria-labelledby={id} className="mx-auto max-w-7xl px-4 py-10 sm:px-6 lg:px-8">
            <div className="mb-5 flex items-end justify-between gap-4">
                <h2 id={id} className="text-2xl font-semibold tracking-tight">
                    {title}
                </h2>
                {action}
            </div>
            {children}
        </section>
    );
}

function ProductGrid({ products, empty }: { products: ProductCardData[]; empty: { title: string; description: string } }) {
    if (products.length === 0) {
        return <EmptyState icon={<Rocket className="h-6 w-6" aria-hidden="true" />} title={empty.title} description={empty.description} />;
    }
    return (
        <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            {products.map((p) => (
                <li key={p.id}>
                    <ProductCard product={p} />
                </li>
            ))}
        </ul>
    );
}

const windows = [
    ['today', 'Today'],
    ['week', 'This Week'],
    ['month', 'This Month'],
    ['all', 'All Time'],
] as const;

export default function Home({ feed, popularSearches }: { feed: Feed; popularSearches: string[] }) {
    return (
        <PublicLayout>
            <Head title="Discover the next generation of software and digital products" />

            <section className="border-b border-border bg-gradient-to-b from-primary-soft/60 to-background">
                <div className="mx-auto max-w-4xl px-4 py-16 text-center sm:px-6 sm:py-24">
                    <h1 className="text-4xl font-bold tracking-tight sm:text-5xl">Discover the next generation of software and digital products.</h1>
                    <p className="mx-auto mt-4 max-w-2xl text-lg text-muted-foreground">
                        Explore innovative SaaS products, AI tools, applications, and websites. Discover alternatives, share reviews, and support your
                        favorite launches.
                    </p>
                    <form action="/search" method="get" role="search" className="mx-auto mt-8 flex max-w-2xl gap-2">
                        <div className="relative flex-1">
                            <label htmlFor="home-search" className="sr-only">
                                Search products
                            </label>
                            <Search className="pointer-events-none absolute left-3 top-1/2 h-5 w-5 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
                            <Input id="home-search" name="q" type="search" placeholder="Search SaaS, AI tools, apps..." className="h-12 pl-10 text-base" />
                        </div>
                        <Button type="submit" size="lg" className="h-12">
                            Search
                        </Button>
                    </form>
                    <p className="mt-4 flex flex-wrap items-center justify-center gap-2 text-sm text-muted-foreground">
                        <span>Popular:</span>
                        {popularSearches.map((term) => (
                            <Link
                                key={term}
                                href={`/search?q=${encodeURIComponent(term)}`}
                                className="rounded-full border border-border bg-surface px-3 py-1 hover:text-foreground"
                            >
                                {term}
                            </Link>
                        ))}
                    </p>
                    <div className="mt-8 flex flex-wrap justify-center gap-3">
                        <Button asChild size="lg">
                            <Link href="/submit">Submit Website</Link>
                        </Button>
                        <Button asChild size="lg" variant="secondary">
                            <Link href="/categories">Browse Categories</Link>
                        </Button>
                    </div>
                </div>
            </section>

            <Section id="featured" title="Featured Products">
                <ProductGrid products={feed.featured} empty={{ title: 'No featured products yet', description: 'Featured products will be showcased here.' }} />
            </Section>

            <Section id="trending" title="Trending Products">
                <Tabs defaultValue="week">
                    <TabsList aria-label="Trending window">
                        {windows.map(([key, label]) => (
                            <TabsTrigger key={key} value={key}>
                                {label}
                            </TabsTrigger>
                        ))}
                    </TabsList>
                    {windows.map(([key]) => (
                        <TabsContent key={key} value={key}>
                            <ProductGrid
                                products={feed.trending[key]}
                                empty={{ title: 'Nothing trending yet', description: 'Products gaining traction in this period will appear here.' }}
                            />
                        </TabsContent>
                    ))}
                </Tabs>
            </Section>

            <Section
                id="launches"
                title="Today's Launches"
                action={
                    <Link href="/launches" className="text-sm font-medium text-primary hover:underline">
                        View all launches
                    </Link>
                }
            >
                <ProductGrid products={feed.todayLaunches} empty={{ title: 'No launches today', description: 'Check back soon for new launches.' }} />
            </Section>

            <Section id="recent" title="Recently Added">
                <ProductGrid products={feed.recent} empty={{ title: 'No products yet', description: 'Newly published products will show up here.' }} />
            </Section>

            <Section id="top-rated" title="Top Rated">
                <ProductGrid products={feed.topRated} empty={{ title: 'No rated products yet', description: 'Products with reviews will be ranked here.' }} />
            </Section>

            <Section
                id="categories"
                title="Popular Categories"
                action={
                    <Link href="/categories" className="text-sm font-medium text-primary hover:underline">
                        All categories
                    </Link>
                }
            >
                {feed.categories.length === 0 ? (
                    <EmptyState title="No categories yet" description="Categories will appear here once they are created." />
                ) : (
                    <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        {feed.categories.map((c) => (
                            <li key={c.id}>
                                <CategoryCard category={c} />
                            </li>
                        ))}
                    </ul>
                )}
            </Section>

            <section aria-labelledby="newsletter" className="border-t border-border bg-muted/40">
                <div className="mx-auto max-w-7xl px-4 py-16 text-center sm:px-6 lg:px-8">
                    <h2 id="newsletter" className="text-2xl font-semibold tracking-tight">
                        Stay in the loop
                    </h2>
                    <p className="mx-auto mb-6 mt-2 max-w-xl text-muted-foreground">Get the best new products and trending tools in your inbox.</p>
                    <NewsletterForm />
                </div>
            </section>
        </PublicLayout>
    );
}
