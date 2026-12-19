import { Button } from '@/Components/ui/Button';
import PublicLayout from '@/Layouts/PublicLayout';
import { Head, Link } from '@inertiajs/react';

export default function NotFound() {
    return (
        <PublicLayout>
            <Head title="Page not found">
                <meta head-key="robots" name="robots" content="noindex, follow" />
            </Head>
            <div className="mx-auto max-w-2xl px-4 py-24 text-center sm:px-6 lg:px-8">
                <p className="text-sm font-semibold uppercase tracking-wide text-primary">404</p>
                <h1 className="mt-2 text-3xl font-bold tracking-tight sm:text-4xl">Page not found</h1>
                <p className="mt-3 text-base text-muted-foreground">
                    The page you are looking for does not exist or has been moved.
                </p>
                <div className="mt-8 flex flex-wrap justify-center gap-3">
                    <Button asChild>
                        <Link href="/">Back to home</Link>
                    </Button>
                    <Button asChild variant="secondary">
                        <Link href="/products">Browse directory</Link>
                    </Button>
                </div>
            </div>
        </PublicLayout>
    );
}
