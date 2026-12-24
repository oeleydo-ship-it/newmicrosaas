import { Link } from '@inertiajs/react';

/** Links to generated "Best X Alternatives" pages. */
export function ToolLinks({ tools }: { tools: { name: string; slug: string }[] }) {
    return (
        <ul className="grid grid-cols-2 gap-x-6 gap-y-2.5 text-sm sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5">
            {tools.map((t) => (
                <li key={t.slug} className="min-w-0">
                    <Link href={`/alternatives/${t.slug}`} className="text-muted-foreground hover:text-primary hover:underline">
                        {t.name} alternatives
                    </Link>
                </li>
            ))}
        </ul>
    );
}
