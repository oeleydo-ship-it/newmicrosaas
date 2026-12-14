import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import PublicLayout from '@/Layouts/PublicLayout';
import { Head, router } from '@inertiajs/react';
import { ArrowLeftRight } from 'lucide-react';
import { useState } from 'react';

interface ProductOption {
    id: number;
    name: string;
    slug: string;
    tagline: string | null;
    logo_url: string | null;
}

interface Props {
    products: ProductOption[];
    max_products: number;
}

export default function CompareIndex({ products, max_products }: Props) {
    const [selected, setSelected] = useState<string[]>([]);

    const toggle = (slug: string) => {
        setSelected((prev) => {
            if (prev.includes(slug)) return prev.filter((s) => s !== slug);
            if (prev.length >= max_products) return prev;
            return [...prev, slug];
        });
    };

    const go = () => {
        if (selected.length < 2) return;
        const canonical = [...selected].sort().join('-vs-');
        router.visit(`/compare/${canonical}`);
    };

    return (
        <PublicLayout>
            <Head title="Compare AI SaaS Products" />
            <div className="mx-auto max-w-5xl px-4 py-10 sm:px-6 lg:px-8">
                <header className="mb-6 flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <h1 className="text-3xl font-semibold tracking-tight">Compare Products</h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Select between 2 and {max_products} products to compare side by side.
                        </p>
                    </div>
                    <Button onClick={go} disabled={selected.length < 2}>
                        <ArrowLeftRight className="mr-1.5 h-4 w-4" aria-hidden="true" />
                        Compare ({selected.length}/{max_products})
                    </Button>
                </header>

                <ul className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    {products.map((p) => {
                        const checked = selected.includes(p.slug);
                        return (
                            <li key={p.id}>
                                <Card
                                    className={`cursor-pointer p-4 transition-colors ${checked ? 'border-primary bg-primary-soft/30' : ''}`}
                                    onClick={() => toggle(p.slug)}
                                >
                                    <label className="flex cursor-pointer items-start gap-3">
                                        <input
                                            type="checkbox"
                                            checked={checked}
                                            onChange={() => toggle(p.slug)}
                                            className="mt-1 h-4 w-4 rounded border-border"
                                        />
                                        <div className="min-w-0 flex-1">
                                            <span className="block font-semibold text-foreground">{p.name}</span>
                                            {p.tagline && (
                                                <span className="mt-0.5 block line-clamp-2 text-xs text-muted-foreground">
                                                    {p.tagline}
                                                </span>
                                            )}
                                        </div>
                                    </label>
                                </Card>
                            </li>
                        );
                    })}
                </ul>
            </div>
        </PublicLayout>
    );
}
