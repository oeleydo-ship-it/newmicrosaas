import { Card } from '@/Components/ui/Card';
import { Link } from '@inertiajs/react';
import { Folder } from 'lucide-react';

export interface CategoryCardData {
    id: number;
    name: string;
    slug: string;
    description: string | null;
    icon: string | null;
    products_count: number;
}

export function CategoryCard({ category }: { category: CategoryCardData }) {
    return (
        <Card className="relative flex h-full gap-3 p-4 transition-shadow hover:shadow-md">
            <div aria-hidden="true" className="flex h-10 w-10 shrink-0 items-center justify-center rounded-md bg-primary-soft text-primary">
                {category.icon ? <span className="text-lg">{category.icon}</span> : <Folder className="h-5 w-5" />}
            </div>
            <div className="min-w-0">
                <h3 className="text-base font-semibold leading-tight">
                    <Link href={`/categories/${category.slug}`} className="after:absolute after:inset-0 hover:underline">
                        {category.name}
                    </Link>
                </h3>
                {category.description && <p className="mt-1 line-clamp-2 text-sm text-muted-foreground">{category.description}</p>}
                <p className="mt-2 text-xs text-muted-foreground">
                    {category.products_count} {category.products_count === 1 ? 'product' : 'products'}
                </p>
            </div>
        </Card>
    );
}
