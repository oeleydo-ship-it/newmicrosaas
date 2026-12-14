import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { FieldError, Input, Label, Textarea } from '@/Components/ui/Input';
import DashboardLayout from '@/Layouts/DashboardLayout';
import { Head, Link, useForm } from '@inertiajs/react';
import { FormEvent } from 'react';

interface Props {
    launch: {
        id: number;
        slug: string;
        status: string;
        launch_date: string;
        tagline: string;
        description: string | null;
        product: { id: number; name: string; slug: string };
    };
    today: string;
    timezone: string;
    require_approval: boolean;
    limits: { tagline_max: number; description_max: number };
}

export default function Edit({ launch, today, timezone, require_approval, limits }: Props) {
    const form = useForm({
        launch_date: launch.launch_date,
        tagline: launch.tagline,
        description: launch.description ?? '',
        save_as_draft: launch.status === 'draft',
    });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.put(`/owner/launches/${launch.id}`);
    };

    return (
        <DashboardLayout>
            <Head title={`Edit launch — ${launch.product.name}`} />
            <div className="mb-6 flex items-center justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">Edit launch: {launch.product.name}</h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Launches go live at 00:00 {timezone} on your chosen launch date.
                    </p>
                </div>
                <Button asChild variant="secondary">
                    <Link href="/owner/launches">Back</Link>
                </Button>
            </div>

            <Card className="max-w-2xl p-6">
                <form onSubmit={submit} className="space-y-4">
                    <div>
                        <Label htmlFor="launch_date">Launch date ({timezone})</Label>
                        <Input
                            id="launch_date"
                            type="date"
                            min={today}
                            value={form.data.launch_date}
                            onChange={(e) => form.setData('launch_date', e.target.value)}
                            required
                            aria-invalid={!!form.errors.launch_date}
                        />
                        <FieldError message={form.errors.launch_date} />
                    </div>

                    <div>
                        <Label htmlFor="tagline">Launch tagline</Label>
                        <Input
                            id="tagline"
                            value={form.data.tagline}
                            onChange={(e) => form.setData('tagline', e.target.value)}
                            maxLength={limits.tagline_max}
                            required
                            aria-invalid={!!form.errors.tagline}
                        />
                        <FieldError message={form.errors.tagline} />
                    </div>

                    <div>
                        <Label htmlFor="description">Launch notes (optional)</Label>
                        <Textarea
                            id="description"
                            rows={5}
                            value={form.data.description}
                            onChange={(e) => form.setData('description', e.target.value)}
                            maxLength={limits.description_max}
                            aria-invalid={!!form.errors.description}
                        />
                        <FieldError message={form.errors.description} />
                    </div>

                    <div className="flex items-start gap-3">
                        <input
                            id="save_as_draft"
                            type="checkbox"
                            className="mt-1 h-4 w-4 rounded border-border"
                            checked={form.data.save_as_draft}
                            onChange={(e) => form.setData('save_as_draft', e.target.checked)}
                        />
                        <div>
                            <Label htmlFor="save_as_draft" className="mb-0">
                                Save as draft
                            </Label>
                            <p className="text-xs text-muted-foreground">
                                Keep this launch private until you are ready to schedule it.
                            </p>
                        </div>
                    </div>

                    <div className="flex items-center gap-3 pt-2">
                        <Button type="submit" disabled={form.processing}>
                            {form.data.save_as_draft
                                ? 'Save draft'
                                : require_approval
                                  ? 'Save and submit for approval'
                                  : 'Save changes'}
                        </Button>
                    </div>
                </form>
            </Card>
        </DashboardLayout>
    );
}
