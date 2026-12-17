import { ProductAssetUploader } from '@/Components/domain/ProductAssetUploader';
import AdminLayout from '@/Layouts/AdminLayout';
import { Head } from '@inertiajs/react';
import { ProductForm, ProductFormProps } from './Form';

type EditProduct = NonNullable<ProductFormProps['product']> & {
    logo_url?: string | null;
    screenshot_url?: string | null;
    images?: { id: number; url: string | null; alt?: string | null }[];
};

export default function Edit({ options, product }: { options: ProductFormProps['options']; product: EditProduct }) {
    return (
        <AdminLayout>
            <Head title={`Edit ${product.name}`} />
            <h1 className="mb-6 text-2xl font-semibold tracking-tight">Edit product</h1>
            <ProductAssetUploader
                productName={product.name}
                logoUrl={product.logo_url ?? null}
                screenshotUrl={product.screenshot_url ?? null}
                logoUploadUrl={`/admin/products/${product.id}/assets/logo`}
                screenshotUploadUrl={`/admin/products/${product.id}/assets/screenshot`}
                images={product.images ?? []}
                galleryUploadUrl={`/admin/products/${product.id}/assets/gallery`}
                deleteImageBaseUrl={`/admin/products/${product.id}/images`}
            />
            <ProductForm key={product.id} options={options} product={product} />
        </AdminLayout>
    );
}
