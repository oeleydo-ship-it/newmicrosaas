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
}

interface Props {
    post: {
        id: number;
        slug: string;
        topic_id: number;
        title: string;
        body: string;
        link_url: string;
        image_url?: string;
        video_url?: string;
        status_badges: string[];
    };
    topics: Topic[];
}

export default function ForumEdit({ post, topics }: Props) {
    const form = useForm({
        topic_id: post.topic_id,
        title: post.title,
        body: post.body,
        link_url: post.link_url,
        image_url: post.image_url ?? '',
        video_url: post.video_url ?? '',
        status_badges: post.status_badges,
    });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        if (isRichTextEmpty(form.data.body)) {
            form.setError('body', 'Please write something in your post.');
            return;
        }
        form.put(`/forum/${post.slug}`);
    };

    return (
        <PublicLayout>
            <Head title={`Edit: ${post.title} — Community Forum`} />
            <div className="mx-auto max-w-3xl px-4 py-8 sm:px-6 lg:px-8">
                <Link href={`/forum/${post.slug}`} className="mb-4 inline-flex items-center gap-1.5 text-sm text-muted-foreground hover:text-foreground">
                    <ArrowLeft className="h-4 w-4" aria-hidden="true" />
                    Back to Post
                </Link>

                <h1 className="mb-6 text-2xl font-bold tracking-tight">Edit Forum Post</h1>

                <Card className="p-6">
                    <form onSubmit={submit} className="space-y-5">
                        <div>
                            <Label htmlFor="topic_id">Category</Label>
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
                        </div>

                        <div>
                            <Label htmlFor="title">Title</Label>
                            <Input id="title" value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} required />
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
                                placeholder="Write your post…"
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

                        <div>
                            <Label htmlFor="link_url">External link (optional)</Label>
                            <Input id="link_url" type="url" value={form.data.link_url} onChange={(e) => form.setData('link_url', e.target.value)} />
                            {form.errors.link_url && <p className="mt-1 text-xs text-destructive">{form.errors.link_url}</p>}
                        </div>

                        <div>
                            <Label>Founder status badges</Label>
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
                                            className={`rounded-full border px-3 py-1 text-xs font-medium ${
                                                active ? 'border-primary bg-primary text-primary-foreground' : 'border-border bg-surface text-foreground'
                                            }`}
                                        >
                                            {active ? `✓ ${b.label}` : b.label}
                                        </button>
                                    );
                                })}
                            </div>
                        </div>

                        <div className="flex justify-end gap-3">
                            <Link href={`/forum/${post.slug}`} className="text-sm text-muted-foreground hover:text-foreground">
                                Cancel
                            </Link>
                            <Button type="submit" disabled={form.processing}>
                                Save changes
                            </Button>
                        </div>
                    </form>
                </Card>
            </div>
        </PublicLayout>
    );
}
