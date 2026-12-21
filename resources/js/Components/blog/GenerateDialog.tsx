import { formatLabels, modeLabels } from '@/Components/blog/BlogAdmin';
import { Button } from '@/Components/ui/Button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/Dialog';
import { FieldError, Input, Label, NativeSelect, Textarea } from '@/Components/ui/Input';
import { useForm } from '@inertiajs/react';
import { Sparkles } from 'lucide-react';
import { FormEvent, useState } from 'react';

type Field = 'count' | 'primary_keyword' | 'angle' | 'category' | 'min_words' | 'max_words' | 'generate_at' | 'publish_at';

/** Generate one article or several. Without topics, the best ones of the backlog are taken. */
export function GenerateDialog({ topicIds = [], label = 'Generate with AI', variant = 'primary' }: { topicIds?: number[]; label?: string; variant?: 'primary' | 'secondary' }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ topics: '', count: '1', primary_keyword: '', angle: '', category: '', format: '', mode: '', min_words: '', max_words: '', generate_at: '', publish_at: '' });
    const lines = form.data.topics.split('\n').filter((l) => l.trim() !== '').length;
    const picked = topicIds.length;
    const articles = picked || lines || Number(form.data.count) || 1;

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.transform((data) => {
            const filled = Object.fromEntries(Object.entries(data).filter(([key, v]) => v !== '' && !(picked && key === 'topics')));
            return (picked ? { ...filled, topic_ids: topicIds } : filled) as never;
        });
        form.post('/admin/blog/generate', { onSuccess: () => setOpen(false) });
    };
    const field = (name: Field, text: string, props: React.InputHTMLAttributes<HTMLInputElement> = {}) => (
        <div>
            <Label htmlFor={`gen-${name}`}>{text}</Label>
            <Input id={`gen-${name}`} value={form.data[name]} onChange={(e) => form.setData(name, e.target.value)} {...props} />
            <FieldError message={form.errors[name]} />
        </div>
    );

    return (
        <>
            <Button variant={variant} onClick={() => setOpen(true)}>
                <Sparkles className="h-4 w-4" aria-hidden="true" />
                {label}
            </Button>
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="max-h-[90vh] max-w-xl overflow-y-auto">
                    <form onSubmit={submit} className="space-y-4">
                        <DialogHeader>
                            <DialogTitle>Generate {articles === 1 ? 'an article' : `${articles} articles`}</DialogTitle>
                            <DialogDescription>The article is written on the server. You can close this page.</DialogDescription>
                        </DialogHeader>
                        {picked > 0 ? (
                            <p className="text-sm">
                                {picked} {picked === 1 ? 'topic' : 'topics'} selected from the backlog.
                            </p>
                        ) : (
                            <>
                                <div>
                                    <Label htmlFor="gen-topics">Topics, one per line</Label>
                                    <Textarea
                                        id="gen-topics"
                                        rows={3}
                                        value={form.data.topics}
                                        onChange={(e) => form.setData('topics', e.target.value)}
                                        placeholder="Leave empty to use the best topics from the backlog"
                                    />
                                    <FieldError message={form.errors.topics} />
                                </div>
                                {lines === 0 && field('count', 'Number of articles', { type: 'number', min: 1, max: 20 })}
                                {lines === 1 && field('primary_keyword', 'Primary keyword (optional)')}
                            </>
                        )}
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div>
                                <Label htmlFor="gen-format">Format</Label>
                                <NativeSelect id="gen-format" value={form.data.format} onChange={(e) => form.setData('format', e.target.value)}>
                                    <option value="">As the topic suggests</option>
                                    {Object.entries(formatLabels).map(([value, text]) => (
                                        <option key={value} value={value}>
                                            {text}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </div>
                            <div>
                                <Label htmlFor="gen-mode">When it is finished</Label>
                                <NativeSelect id="gen-mode" value={form.data.mode} onChange={(e) => form.setData('mode', e.target.value)}>
                                    <option value="">As in the settings</option>
                                    {Object.entries(modeLabels).map(([value, text]) => (
                                        <option key={value} value={value}>
                                            {text}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </div>
                        </div>
                        <details className="rounded-md border border-border px-3 py-2">
                            <summary className="cursor-pointer text-sm font-medium">More options</summary>
                            <div className="mt-3 grid gap-4 sm:grid-cols-2">
                                {field('min_words', 'Minimum words', { type: 'number', min: 300, max: 4000 })}
                                {field('max_words', 'Maximum words', { type: 'number', min: 300, max: 5000 })}
                                {field('generate_at', 'Generate at (blog timezone)', { type: 'datetime-local' })}
                                {field('publish_at', 'Publish at (blog timezone)', { type: 'datetime-local' })}
                                {field('category', 'Category')}
                                {field('angle', 'Angle or instructions')}
                            </div>
                        </details>
                        <DialogFooter>
                            <Button variant="secondary" onClick={() => setOpen(false)}>
                                Cancel
                            </Button>
                            <Button type="submit" disabled={form.processing}>
                                {form.processing ? 'Queuing…' : 'Generate'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}
