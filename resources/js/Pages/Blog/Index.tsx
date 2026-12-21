import { formatDate } from '@/lib/format';
import { Badge } from '@/Components/ui/Badge';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { EmptyState } from '@/Components/ui/EmptyState';
import { Input } from '@/Components/ui/Input';
import { Pagination, PaginationLink } from '@/Components/ui/Pagination';
import PublicLayout from '@/Layouts/PublicLayout';
import { Head, Link, router } from '@inertiajs/react';
import { BookOpen, Clock, Search } from 'lucide-react';
import { FormEvent, useState } from 'react';

interface PostCard {
    id: number;
    title: string;
    slug: string;
    excerpt: string | null;
    cover_image_url: string | null;
    cover_image_alt: string;
    category: string | null;
    tags: string[];
    reading_time_minutes: number;
    author: string;
    published_at: string | null;
}

interface Props {
    featured: PostCard | null;
    posts: { data: PostCard[]; links: PaginationLink[]; total: number };
    categories: string[];
    tags: { name: string; slug: string }[];
    filters: { q: string; category: string; tag: string; tag_name: string | null };
    seo: { title: string; description?: string };
}

export default function Index({ featured, posts, categories, tags, filters, seo }: Props) {
    const [q, setQ] = useState(filters.q);

    const filtered = !!(filters.q || filters.category || filters.tag);
    const onSearch = (e: FormEvent) => {
        e.preventDefault();
        router.get('/blog', q.trim() ? { q: q.trim() } : {}, { preserveState: true });
    };

    return (
        <PublicLayout>
            <Head title={seo.title}>{seo.description && <meta head-key="description" name="description" content={seo.description} />}</Head>

            <div className="mx-auto max-w-[1440px] px-4 py-10 sm:px-6 lg:px-8 xl:px-10">
                <header className="mb-8 flex flex-wrap items-end justify-between gap-4 border-b border-border pb-6">
                    <div>
                        <h1 className="text-3xl font-bold tracking-tight sm:text-4xl">{filters.category || (filters.tag_name ? `#${filters.tag_name}` : 'Blog & Guides')}</h1>
                        <p className="mt-2 max-w-2xl text-sm text-muted-foreground">
                            Curated software roundups, comparisons, SEO guides, and founder insights from across the directory.
                        </p>
                    </div>
                    <form onSubmit={onSearch} className="flex w-full max-w-sm items-center gap-2">
                        <div className="relative flex-1">
                            <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                            <Input
                                value={q}
                                onChange={(e) => setQ(e.target.value)}
                                placeholder="Search articles..."
                                className="pl-9"
                            />
                        </div>
                        <Button type="submit" variant="secondary">
                            Search
                        </Button>
                    </form>
                </header>

                {categories.length > 0 && (
                    <nav aria-label="Blog categories" className="mb-4 flex flex-wrap gap-2">
                        {['', ...categories].map((cat) => {
                            const active = filters.category === cat && !filters.tag;
                            return (
                                <Link
                                    key={cat}
                                    href={cat ? `/blog?category=${encodeURIComponent(cat)}` : '/blog'}
                                    aria-current={active ? 'page' : undefined}
                                    className={`rounded-full px-3 py-1 text-xs font-medium transition-colors ${
                                        active ? 'bg-primary text-primary-foreground' : 'border border-border bg-surface text-muted-foreground hover:text-foreground'
                                    }`}
                                >
                                    {cat || 'All topics'}
                                </Link>
                            );
                        })}
                    </nav>
                )}
                {tags.length > 0 && (
                    <nav aria-label="Blog tags" className="mb-8 flex flex-wrap gap-x-3 gap-y-1 text-xs">
                        {tags.map((t) => (
                            <Link
                                key={t.slug}
                                href={`/blog?tag=${t.slug}`}
                                aria-current={filters.tag === t.slug ? 'page' : undefined}
                                className={filters.tag === t.slug ? 'font-semibold text-primary' : 'text-muted-foreground hover:text-foreground'}
                            >
                                #{t.name}
                            </Link>
                        ))}
                    </nav>
                )}

                {featured && (
                    <Link href={`/blog/${featured.slug}`} className="mb-10 block group">
                        <Card className="overflow-hidden p-6 transition-shadow hover:shadow-md sm:p-8">
                            <div className="grid gap-6 lg:grid-cols-12 lg:items-center">
                                <div className="lg:col-span-7">
                                    <div className="mb-3 flex flex-wrap items-center gap-2">
                                        <Badge variant="primary">Featured</Badge>
                                        {featured.category && <Badge variant="default">{featured.category}</Badge>}
                                        <span className="inline-flex items-center gap-1 text-xs text-muted-foreground">
                                            <Clock className="h-3.5 w-3.5" />
                                            {featured.reading_time_minutes} min read
                                        </span>
                                    </div>
                                    <h2 className="text-2xl font-bold tracking-tight group-hover:text-primary sm:text-3xl">
                                        {featured.title}
                                    </h2>
                                    {featured.excerpt && (
                                        <p className="mt-3 text-sm leading-relaxed text-muted-foreground">{featured.excerpt}</p>
                                    )}
                                    <p className="mt-4 text-xs text-muted-foreground">
                                        By {featured.author}
                                        {featured.published_at ? ` · ${formatDate(featured.published_at)}` : ''}
                                    </p>
                                </div>
                                {featured.cover_image_url && (
                                    <div className="lg:col-span-5">
                                        <div className="aspect-[16/9] w-full overflow-hidden rounded-lg border border-border bg-muted/30">
                                            <img
                                                src={featured.cover_image_url}
                                                alt={featured.cover_image_alt}
                                                className="h-full w-full object-contain"
                                            />
                                        </div>
                                    </div>
                                )}
                            </div>
                        </Card>
                    </Link>
                )}

                {posts.data.length === 0 && !featured ? (
                    <EmptyState
                        icon={<BookOpen className="h-6 w-6" aria-hidden="true" />}
                        title={filtered ? 'No matching articles' : 'No blog articles yet'}
                        description={filtered ? 'Try another search or topic.' : 'Check back soon for curated AI & SaaS guides, comparisons, and roundups.'}
                    />
                ) : (
                    <div className="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                        {posts.data.map((post) => (
                            <Link key={post.id} href={`/blog/${post.slug}`} className="group block">
                                <Card className="flex h-full flex-col overflow-hidden transition-shadow hover:shadow-md">
                                    {post.cover_image_url && (
                                        <div className="aspect-[16/9] w-full overflow-hidden border-b border-border bg-muted/30">
                                            <img loading="lazy"
                                                src={post.cover_image_url}
                                                alt={post.cover_image_alt}
                                                className="h-full w-full object-contain transition-transform duration-200 group-hover:scale-[1.02]"
                                            />
                                        </div>
                                    )}
                                    <div className="flex flex-1 flex-col p-5">
                                        <div className="mb-2 flex items-center gap-2 text-xs text-muted-foreground">
                                            {post.category && <Badge variant="default">{post.category}</Badge>}
                                            <span className="inline-flex items-center gap-1">
                                                <Clock className="h-3 w-3" />
                                                {post.reading_time_minutes} min
                                            </span>
                                        </div>
                                        <h2 className="text-lg font-semibold leading-snug group-hover:text-primary">{post.title}</h2>
                                        {post.excerpt && (
                                            <p className="mt-2 line-clamp-3 flex-1 text-sm text-muted-foreground">{post.excerpt}</p>
                                        )}
                                        <p className="mt-4 pt-3 border-t border-border text-xs text-muted-foreground">
                                            {post.author}
                                            {post.published_at ? ` · ${formatDate(post.published_at)}` : ''}
                                        </p>
                                    </div>
                                </Card>
                            </Link>
                        ))}
                    </div>
                )}

                <Pagination links={posts.links} className="mt-8" />
            </div>
        </PublicLayout>
    );
}
