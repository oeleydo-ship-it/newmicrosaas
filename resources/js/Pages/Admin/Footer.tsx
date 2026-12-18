import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { FieldError, Input, Label, NativeSelect, Textarea } from '@/Components/ui/Input';
import AdminLayout from '@/Layouts/AdminLayout';
import { Head, router, useForm } from '@inertiajs/react';
import { ArrowDown, ArrowLeft, ArrowRight, ArrowUp, ExternalLink, Plus, RotateCcw, Trash2 } from 'lucide-react';
import { FormEvent } from 'react';

interface FooterLink {
    label: string;
    href: string;
    new_tab: boolean;
}

interface FooterColumn {
    title: string;
    links: FooterLink[];
}

interface Props {
    footer: { columns: FooterColumn[]; tagline: string; copyright: string };
    customised: boolean;
    limits: { columns: number; links: number };
    suggestions: { label: string; href: string }[];
}

function move<T>(list: T[], from: number, to: number): T[] {
    if (to < 0 || to >= list.length) return list;
    const next = [...list];
    const [item] = next.splice(from, 1);
    next.splice(to, 0, item);
    return next;
}

export default function Footer({ footer, customised, limits, suggestions }: Props) {
    const form = useForm({
        columns: footer.columns,
        tagline: footer.tagline,
        copyright: footer.copyright,
    });
    const columns = form.data.columns;
    const errors = form.errors as Record<string, string | undefined>;

    const setColumns = (next: FooterColumn[]) => form.setData('columns', next);
    const updateColumn = (ci: number, patch: Partial<FooterColumn>) =>
        setColumns(columns.map((c, i) => (i === ci ? { ...c, ...patch } : c)));
    const updateLink = (ci: number, li: number, patch: Partial<FooterLink>) =>
        updateColumn(ci, { links: columns[ci].links.map((l, i) => (i === li ? { ...l, ...patch } : l)) });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.put('/admin/footer', { preserveScroll: true });
    };

    const reset = () => {
        if (!window.confirm('Reset the footer to the default links? Your custom columns will be removed.')) return;
        router.delete('/admin/footer', {
            preserveScroll: true,
            onSuccess: () => window.location.reload(),
        });
    };

    return (
        <AdminLayout>
            <Head title="Footer — Admin" />
            <div className="mb-6 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">Footer</h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Choose the columns and links shown in the footer of every public page.{' '}
                        {customised ? 'Showing your saved footer.' : 'Showing the default footer: save to customise it.'}
                    </p>
                </div>
                <div className="flex gap-2">
                    {customised && (
                        <Button type="button" variant="secondary" onClick={reset}>
                            <RotateCcw className="mr-1.5 h-4 w-4" aria-hidden="true" />
                            Reset to default
                        </Button>
                    )}
                    <Button asChild variant="secondary">
                        <a href="/" target="_blank" rel="noopener noreferrer">
                            <ExternalLink className="mr-1.5 h-4 w-4" aria-hidden="true" />
                            View site
                        </a>
                    </Button>
                </div>
            </div>

            <form onSubmit={submit} className="space-y-6">
                <Card className="space-y-4 p-6">
                    <div>
                        <Label htmlFor="tagline">Text under the logo</Label>
                        <Textarea
                            id="tagline"
                            rows={2}
                            value={form.data.tagline}
                            onChange={(e) => form.setData('tagline', e.target.value)}
                            placeholder="Leave empty to use the site tagline from Settings"
                        />
                        <FieldError message={errors.tagline} />
                    </div>
                    <div>
                        <Label htmlFor="copyright">Copyright line</Label>
                        <Input
                            id="copyright"
                            value={form.data.copyright}
                            onChange={(e) => form.setData('copyright', e.target.value)}
                            placeholder="© {year} {site}. All rights reserved."
                        />
                        <p className="mt-1 text-xs text-muted-foreground">
                            Leave empty for the default. <code className="rounded bg-muted px-1">{'{year}'}</code> and{' '}
                            <code className="rounded bg-muted px-1">{'{site}'}</code> are filled in automatically.
                        </p>
                        <FieldError message={errors.copyright} />
                    </div>
                </Card>

                <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                    {columns.map((column, ci) => (
                        <Card key={ci} className="space-y-3 p-4">
                            <div className="flex items-end gap-2">
                                <div className="flex-1">
                                    <Label htmlFor={`col-${ci}`}>Column heading</Label>
                                    <Input
                                        id={`col-${ci}`}
                                        value={column.title}
                                        onChange={(e) => updateColumn(ci, { title: e.target.value })}
                                        maxLength={40}
                                        required
                                    />
                                </div>
                                <Button type="button" size="icon" variant="ghost" aria-label="Move column left" disabled={ci === 0} onClick={() => setColumns(move(columns, ci, ci - 1))}>
                                    <ArrowLeft className="h-4 w-4" aria-hidden="true" />
                                </Button>
                                <Button type="button" size="icon" variant="ghost" aria-label="Move column right" disabled={ci === columns.length - 1} onClick={() => setColumns(move(columns, ci, ci + 1))}>
                                    <ArrowRight className="h-4 w-4" aria-hidden="true" />
                                </Button>
                                <Button
                                    type="button"
                                    size="icon"
                                    variant="ghost"
                                    aria-label={`Delete column ${column.title}`}
                                    onClick={() => setColumns(columns.filter((_, i) => i !== ci))}
                                >
                                    <Trash2 className="h-4 w-4" aria-hidden="true" />
                                </Button>
                            </div>
                            <FieldError message={errors[`columns.${ci}.title`]} />

                            <ul className="space-y-3">
                                {column.links.map((link, li) => (
                                    <li key={li} className="rounded-md border border-border p-3">
                                        <div className="grid gap-2">
                                            <Input
                                                aria-label="Link label"
                                                value={link.label}
                                                onChange={(e) => updateLink(ci, li, { label: e.target.value })}
                                                placeholder="Label"
                                                maxLength={60}
                                                required
                                            />
                                            <Input
                                                aria-label="Link URL"
                                                value={link.href}
                                                onChange={(e) => updateLink(ci, li, { href: e.target.value })}
                                                placeholder="/about or https://…"
                                                maxLength={500}
                                                required
                                            />
                                        </div>
                                        <FieldError message={errors[`columns.${ci}.links.${li}.label`]} />
                                        <FieldError message={errors[`columns.${ci}.links.${li}.href`]} />
                                        <div className="mt-2 flex items-center justify-between">
                                            <label className="inline-flex items-center gap-2 text-xs text-muted-foreground">
                                                <input
                                                    type="checkbox"
                                                    checked={link.new_tab}
                                                    onChange={(e) => updateLink(ci, li, { new_tab: e.target.checked })}
                                                />
                                                Open in new tab
                                            </label>
                                            <div className="flex">
                                                <Button type="button" size="icon" variant="ghost" aria-label="Move link up" disabled={li === 0} onClick={() => updateColumn(ci, { links: move(column.links, li, li - 1) })}>
                                                    <ArrowUp className="h-4 w-4" aria-hidden="true" />
                                                </Button>
                                                <Button type="button" size="icon" variant="ghost" aria-label="Move link down" disabled={li === column.links.length - 1} onClick={() => updateColumn(ci, { links: move(column.links, li, li + 1) })}>
                                                    <ArrowDown className="h-4 w-4" aria-hidden="true" />
                                                </Button>
                                                <Button type="button" size="icon" variant="ghost" aria-label={`Remove link ${link.label}`} onClick={() => updateColumn(ci, { links: column.links.filter((_, i) => i !== li) })}>
                                                    <Trash2 className="h-4 w-4" aria-hidden="true" />
                                                </Button>
                                            </div>
                                        </div>
                                    </li>
                                ))}
                            </ul>

                            {column.links.length < limits.links && (
                                <div className="flex flex-wrap gap-2">
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="secondary"
                                        onClick={() => updateColumn(ci, { links: [...column.links, { label: '', href: '', new_tab: false }] })}
                                    >
                                        <Plus className="mr-1 h-4 w-4" aria-hidden="true" />
                                        Add link
                                    </Button>
                                    {suggestions.length > 0 && (
                                        <NativeSelect
                                            aria-label="Add a page"
                                            className="h-8 w-auto text-sm"
                                            value=""
                                            onChange={(e) => {
                                                const page = suggestions.find((s) => s.href === e.target.value);
                                                if (page) updateColumn(ci, { links: [...column.links, { ...page, new_tab: false }] });
                                            }}
                                        >
                                            <option value="">Add a page…</option>
                                            {suggestions.map((s) => (
                                                <option key={s.href} value={s.href}>
                                                    {s.label} ({s.href})
                                                </option>
                                            ))}
                                        </NativeSelect>
                                    )}
                                </div>
                            )}
                        </Card>
                    ))}

                    {columns.length < limits.columns && (
                        <button
                            type="button"
                            onClick={() => setColumns([...columns, { title: 'New column', links: [] }])}
                            className="flex min-h-40 items-center justify-center gap-2 rounded-lg border border-dashed border-border text-sm text-muted-foreground hover:bg-muted hover:text-foreground"
                        >
                            <Plus className="h-4 w-4" aria-hidden="true" />
                            Add column
                        </button>
                    )}
                </div>
                <FieldError message={errors.columns} />

                <div className="sticky bottom-0 flex justify-end border-t border-border bg-background/95 py-4 backdrop-blur">
                    <Button type="submit" disabled={form.processing}>
                        {form.processing ? 'Saving…' : 'Save footer'}
                    </Button>
                </div>
            </form>
        </AdminLayout>
    );
}
