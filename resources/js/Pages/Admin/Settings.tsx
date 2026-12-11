import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head } from '@inertiajs/react';

export default function Page() {
    return (
        <AuthenticatedLayout
            header={<h2 className="text-xl font-semibold leading-tight text-gray-800">Admin settings</h2>}
        >
            <Head title="Admin settings" />
            <div className="py-12">
                <div className="mx-auto max-w-7xl p-6 text-gray-900 sm:px-6 lg:px-8">Admin settings</div>
            </div>
        </AuthenticatedLayout>
    );
}
