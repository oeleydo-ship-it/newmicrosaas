import { isRichTextEmpty, RichTextEditor } from '@/Components/content/RichTextEditor';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { Input, Label } from '@/Components/ui/Input';
import PublicLayout from '@/Layouts/PublicLayout';
import { FOUNDER_BADGES } from '@/lib/founderBadges';
import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { FormEvent } from 'react';
import { FORUM_UPLOAD_URL, PostMediaFields } from './partials/PostMediaFields';

interface Topic {
    id: number;
    name: string;
    slug: string;
    description: string | null;
}

interface ProductOption {
    id: number;
    name: string;
    slug: string;
}

interface Props {
    topics: Topic[];
    products: ProductOption[];
    default_topic: string | null;
}

export default function ForumCreate({ topics, products, default_topic }: Props) {
    const initialTopic = topics.find((t) => t.slug === default_topic)?.id ?? topics[0]?.id ?? '';

    const form = useForm({
        topic_id: initialTopic,
        title: '',
        body: '',
        link_url: '',
        image_url: '',
        video_url: '',
        product_id: '',
        status_badges: [] as string[],
    });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        if (isRichTextEmpty(form.data.body)) {
            form.setError('body', 'Please write something in your post.');
            return;
        }
        form.post('/forum');
    };

    return (
        <PublicLayout>
            <Head title="New Forum Post" />

            <div className="mx-auto max-w-3xl px-4 py-8 sm:px-6 lg:px-8">
                <Link href="/forum" className="mb-4 inline-flex items-center gap-1.5 text-sm text-muted-foreground hover:text-foreground">
                    <ArrowLeft className="h-4 w-4" aria-hidden="true" />
                    Back to Forum
                </Link>

                <h1 className="mb-2 text-2xl font-bold tracking-tight">Create a Community Post</h1>
                <p className="mb-6 text-sm text-muted-foreground">
                    Share a question, workflow, product feedback request, or demo with the community.
                </p>

                <Card className="p-6">
                    <form onSubmit={submit} className="space-y-5">
                        <div>
                            <Label htmlFor="topic_id">Topic</Label>
                            <select
                                id="topic_id"
                                required
                                value={form.data.topic_id}
                                onChange={(e) => form.setData('topic_id', Number(e.target.value))}
                                className="w-full rounded-md border border-border bg-background px-3 py-2 text-sm"
                            >
                                {topics.map((t) => (
                                    <option key={t.id} value={t.id}>
                                        t/{t.slug} — {t.name}
                                    </option>
                                ))}
                            </select>
                            {form.errors.topic_id && <p className="mt-1 text-xs text-destructive">{form.errors.topic_id}</p>}
                        </div>

                        <div>
                            <Label htmlFor="title">Title</Label>
                            <Input
                                id="title"
                                required
                                maxLength={180}
                                placeholder="e.g. What AI coding stack are you using in 2026?"
                                value={form.data.title}
                                onChange={(e) => form.setData('title', e.target.value)}
                            />
                            {form.errors.title && <p className="mt-1 text-xs text-destructive">{form.errors.title}</p>}
                        </div>

                        <div>
                            <Label htmlFor="body">Body</Label>
                            <RichTextEditor
                                id="body"
                                ariaLabel="Post body"
                                value={form.data.body}
                                onChange={(html) => form.setData('body', html)}
                                uploadUrl={FORUM_UPLOAD_URL}
                                placeholder="Write your post… Use the toolbar for headings, lists, links and images."
                                minHeightClass="min-h-[220px]"
                                imageCaptions={false}
                                allowSource={false}
                            />
                            {form.errors.body && <p className="mt-1 text-xs text-destructive">{form.errors.body}</p>}
                        </div>

                        <PostMediaFields
                            imageUrl={form.data.image_url}
                            videoUrl={form.data.video_url}
                            onImageChange={(url) => form.setData('image_url', url)}
                            onVideoChange={(url) => form.setData('video_url', url)}
                            imageError={form.errors.image_url}
                            videoError={form.errors.video_url}
                        />

                        <div className="grid gap-4 sm:grid-cols-2">
                            <div>
                                <Label htmlFor="link_url">External link (optional)</Label>
                                <Input
                                    id="link_url"
                                    type="url"
                                    placeholder="https://..."
                                    value={form.data.link_url}
                                    onChange={(e) => form.setData('link_url', e.target.value)}
                                />
                                {form.errors.link_url && <p className="mt-1 text-xs text-destructive">{form.errors.link_url}</p>}
                            </div>

                            <div>
                                <Label htmlFor="product_id">Link a directory product (optional)</Label>
                                <select
                                    id="product_id"
                                    value={form.data.product_id}
                                    onChange={(e) => form.setData('product_id', e.target.value)}
                                    className="w-full rounded-md border border-border bg-background px-3 py-2 text-sm"
                                >
                                    <option value="">None</option>
                                    {products.map((p) => (
                                        <option key={p.id} value={p.id}>
                                            {p.name}
                                        </option>
                                    ))}
                                </select>
                                {form.errors.product_id && <p className="mt-1 text-xs text-destructive">{form.errors.product_id}</p>}
                            </div>
                        </div>

                        <div>
                            <Label>Founder feedback &amp; status badges (optional)</Label>
                            <div className="mt-2 flex flex-wrap gap-2">
                                {FOUNDER_BADGES.map((b) => {
                                    const active = form.data.status_badges.includes(b.key);
                                    return (
                                        <button
                                            key={b.key}
                                            type="button"
                                            onClick={() =>
                                                form.setData(
                                                    'status_badges',
                                                    active
                                                        ? form.data.status_badges.filter((x) => x !== b.key)
                                                        : [...form.data.status_badges, b.key],
                                                )
                                            }
                                            className={`rounded-full border px-3 py-1 text-xs font-medium transition-colors ${
                                                active
                                                    ? 'border-primary bg-primary text-primary-foreground'
                                                    : 'border-border bg-surface text-foreground hover:bg-muted'
                                            }`}
                                        >
                                            {active ? `✓ ${b.label}` : b.label}
                                        </button>
                                    );
                                })}
                            </div>
                        </div>

                        <div className="flex items-center justify-end gap-3 pt-2">
                            <Link href="/forum" className="text-sm text-muted-foreground hover:text-foreground">
                                Cancel
                            </Link>
                            <Button type="submit" disabled={form.processing}>
                                Publish Post
                            </Button>
                        </div>
                    </form>
                </Card>
            </div>
        </PublicLayout>
    );
}
