import AdminLayout from '@/Layouts/AdminLayout';
import { Head } from '@inertiajs/react';
import { ProductForm, ProductFormProps } from './Form';

export default function Create({ options }: Pick<ProductFormProps, 'options'>) {
    return (
        <AdminLayout>
            <Head title="New product" />
            <h1 className="mb-6 text-2xl font-semibold tracking-tight">New product</h1>
            <ProductForm options={options} />
        </AdminLayout>
    );
}
