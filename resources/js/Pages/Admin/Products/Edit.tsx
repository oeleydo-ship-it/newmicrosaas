import AdminLayout from '@/Layouts/AdminLayout';
import { Head } from '@inertiajs/react';
import { ProductForm, ProductFormProps } from './Form';

export default function Edit({ options, product }: Required<ProductFormProps>) {
    return (
        <AdminLayout>
            <Head title={`Edit ${product.name}`} />
            <h1 className="mb-6 text-2xl font-semibold tracking-tight">Edit product</h1>
            <ProductForm key={product.id} options={options} product={product} />
        </AdminLayout>
    );
}
