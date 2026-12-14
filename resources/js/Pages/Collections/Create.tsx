import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { FieldError, Input, Label, Textarea } from '@/Components/ui/Input';
import DashboardLayout from '@/Layouts/DashboardLayout';
import { Head, Link, useForm } from '@inertiajs/react';
import { FormEvent } from 'react';

export default function CollectionCreate() {
    const form = useForm({
        name: '',
        description: '',
        is_public: true,
    });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/collections');
    };

    return (
        <DashboardLayout>
            <Head title="New Collection" />
            <div className="mb-6 flex items-center justify-between gap-3">
                <h1 className="text-2xl font-semibold tracking-tight">New collection</h1>
                <Button asChild variant="secondary">
                    <Link href="/collections">Back</Link>
                </Button>
            </div>

            <Card className="max-w-2xl p-6">
                <form onSubmit={submit} className="space-y-4">
                    <div>
                        <Label htmlFor="name">Collection name</Label>
                        <Input
                            id="name"
                            value={form.data.name}
                            onChange={(e) => form.setData('name', e.target.value)}
                            maxLength={120}
                            required
                            aria-invalid={!!form.errors.name}
                        />
                        <FieldError message={form.errors.name} />
                    </div>

                    <div>
                        <Label htmlFor="description">Description (optional)</Label>
                        <Textarea
                            id="description"
                            rows={3}
                            value={form.data.description}
                            onChange={(e) => form.setData('description', e.target.value)}
                            maxLength={1000}
                            aria-invalid={!!form.errors.description}
                        />
                        <FieldError message={form.errors.description} />
                    </div>

                    <div className="flex items-start gap-3">
                        <input
                            id="is_public"
                            type="checkbox"
                            className="mt-1 h-4 w-4 rounded border-border"
                            checked={form.data.is_public}
                            onChange={(e) => form.setData('is_public', e.target.checked)}
                        />
                        <div>
                            <Label htmlFor="is_public" className="mb-0">
                                Public collection
                            </Label>
                            <p className="text-xs text-muted-foreground">
                                Uncheck to keep this collection private (visible only to you and admins).
                            </p>
                        </div>
                    </div>

                    <Button type="submit" disabled={form.processing}>
                        Create collection
                    </Button>
                </form>
            </Card>
        </DashboardLayout>
    );
}
