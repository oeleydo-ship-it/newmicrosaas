import { AdminFlash } from '@/Components/admin/AdminFlash';
import { ProductAssetUploader } from '@/Components/domain/ProductAssetUploader';
import { Badge } from '@/Components/ui/Badge';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { EmptyState } from '@/Components/ui/EmptyState';
import { FieldError, Input, Label, NativeSelect, Textarea } from '@/Components/ui/Input';
import OwnerLayout from '@/Layouts/OwnerLayout';
import { Head, Link, useForm } from '@inertiajs/react';
import { Package } from 'lucide-react';
import { FormEvent } from 'react';

interface OwnedProduct {
    id: number;
    name: string;
    slug: string;
    tagline: string;
    description: string;
    website_url: string;
    pricing_model: string;
    product_type: string;
    status: string;
    logo_url?: string | null;
    screenshot_url?: string | null;
    images?: { id: number; url: string | null; alt?: string | null }[];
    pending_edits: { id: number; proposed_changes: Record<string, string>; created_at: string }[];
}

interface Props {
    products: OwnedProduct[];
    options: { pricing: string[]; types: string[] };
}

function ProductEditor({ product, options }: { product: OwnedProduct; options: Props['options'] }) {
    const form = useForm({
        name: product.name,
        website_url: product.website_url,
        tagline: product.tagline,
        description: product.description,
        pricing_model: product.pricing_model,
        product_type: product.product_type,
    });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.put(`/owner/products/${product.id}`, { preserveScroll: true });
    };

    return (
        <Card className="p-6">
            <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
                <div className="flex items-center gap-2">
                    <Link href={`/products/${product.slug}`} className="text-lg font-semibold hover:underline">
                        {product.name}
                    </Link>
                    <Badge variant="default">{product.status}</Badge>
                </div>
                <Button asChild size="sm" variant="secondary">
                    <Link href={`/owner/analytics?product=${encodeURIComponent(product.slug)}`}>View analytics</Link>
                </Button>
            </div>

            {product.pending_edits.length > 0 && (
                <div role="status" className="mb-4 rounded-md border border-border bg-muted/50 px-3 py-2 text-xs text-muted-foreground">
                    Pending moderator review for name/URL changes ({product.pending_edits.length} request).
                </div>
            )}

            <ProductAssetUploader
                productName={product.name}
                logoUrl={product.logo_url ?? null}
                screenshotUrl={product.screenshot_url ?? null}
                logoUploadUrl={`/owner/products/${product.id}/assets/logo`}
                screenshotUploadUrl={`/owner/products/${product.id}/assets/screenshot`}
                images={product.images ?? []}
                galleryUploadUrl={`/owner/products/${product.id}/assets/gallery`}
                deleteImageBaseUrl={`/owner/products/${product.id}/images`}
            />

            <form onSubmit={submit} className="space-y-4">
                <div className="grid gap-4 sm:grid-cols-2">
                    <div>
                        <Label htmlFor={`name-${product.id}`}>Name (changes require moderation)</Label>
                        <Input
                            id={`name-${product.id}`}
                            value={form.data.name}
                            onChange={(e) => form.setData('name', e.target.value)}
                            required
                        />
                        <FieldError message={form.errors.name} />
                    </div>
                    <div>
                        <Label htmlFor={`url-${product.id}`}>Website URL (changes require moderation)</Label>
                        <Input
                            id={`url-${product.id}`}
                            type="url"
                            value={form.data.website_url}
                            onChange={(e) => form.setData('website_url', e.target.value)}
                            required
                        />
                        <FieldError message={form.errors.website_url} />
                    </div>
                </div>

                <div>
                    <Label htmlFor={`tagline-${product.id}`}>Tagline (publishes immediately)</Label>
                    <Input
                        id={`tagline-${product.id}`}
                        value={form.data.tagline}
                        onChange={(e) => form.setData('tagline', e.target.value)}
                        maxLength={160}
                    />
                    <FieldError message={form.errors.tagline} />
                </div>

                <div>
                    <Label htmlFor={`desc-${product.id}`}>Description (publishes immediately)</Label>
                    <Textarea
                        id={`desc-${product.id}`}
                        rows={4}
                        value={form.data.description}
                        onChange={(e) => form.setData('description', e.target.value)}
                        maxLength={5000}
                    />
                    <FieldError message={form.errors.description} />
                </div>

                <div className="grid gap-4 sm:grid-cols-2">
                    <div>
                        <Label htmlFor={`pricing-${product.id}`}>Pricing model</Label>
                        <NativeSelect
                            id={`pricing-${product.id}`}
                            value={form.data.pricing_model}
                            onChange={(e) => form.setData('pricing_model', e.target.value)}
                        >
                            {options.pricing.map((p) => (
                                <option key={p} value={p}>
                                    {p}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    <div>
                        <Label htmlFor={`type-${product.id}`}>Product type</Label>
                        <NativeSelect
                            id={`type-${product.id}`}
                            value={form.data.product_type}
                            onChange={(e) => form.setData('product_type', e.target.value)}
                        >
                            {options.types.map((t) => (
                                <option key={t} value={t}>
                                    {t}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                </div>

                <Button type="submit" disabled={form.processing}>
                    Save changes
                </Button>
            </form>
        </Card>
    );
}

export default function Products({ products, options }: Props) {
    return (
        <OwnerLayout>
            <Head title="Owned Products" />
            <AdminFlash />
            <h1 className="mb-6 text-2xl font-semibold tracking-tight">Your Products</h1>

            {products.length === 0 ? (
                <EmptyState
                    icon={<Package className="h-6 w-6" aria-hidden="true" />}
                    title="No claimed products yet"
                    description="Verify domain ownership on any published product to manage it here."
                    action={
                        <Button asChild variant="secondary">
                            <Link href="/products">Browse products</Link>
                        </Button>
                    }
                />
            ) : (
                <div className="space-y-6">
                    {products.map((p) => (
                        <ProductEditor key={p.id} product={p} options={options} />
                    ))}
                </div>
            )}
        </OwnerLayout>
    );
}
