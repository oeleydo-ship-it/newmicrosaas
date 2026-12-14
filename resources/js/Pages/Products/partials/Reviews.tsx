import { Button } from '@/Components/ui/Button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/Dialog';
import { FieldError, Input, Label, NativeSelect, Textarea } from '@/Components/ui/Input';
import { PaginationLink, Pagination } from '@/Components/ui/Pagination';
import { useToast } from '@/Components/ui/Toast';
import { cn } from '@/lib/utils';
import { PageProps } from '@/types';
import { zodResolver } from '@hookform/resolvers/zod';
import { Link, router, usePage } from '@inertiajs/react';
import { Flag, Star, ThumbsUp } from 'lucide-react';
import { useMemo, useState } from 'react';
import { useForm } from 'react-hook-form';
import { REPORT_REASONS, ReviewFormValues, reviewSchema } from './reviewSchema';

export interface ReviewItemData {
    id: number;
    rating: number;
    title: string | null;
    body: string;
    helpful_count: number;
    created_at: string | null;
    edited_at: string | null;
    author: string;
    author_username?: string | null;
    mine: boolean;
    viewer_helpful: boolean;
    owner_response: { body: string; responded_at: string | null } | null;
    can: { vote: boolean; report: boolean; respond: boolean; hide: boolean };
    hidden?: boolean;
}

export interface ReviewsProps {
    slug: string;
    reviews: { data: ReviewItemData[]; links: PaginationLink[]; total: number };
    myReview: ReviewItemData | null;
    summary: { average: number | null; count: number; distribution: Record<string, number> };
    viewer: { can_review: boolean; blocked: 'owner' | 'submitter' | 'has_review' | null; is_owner: boolean; min_body: number };
}

const date = (iso: string | null) => (iso ? new Date(iso).toLocaleDateString('en-US', { year: 'numeric', month: 'short', day: 'numeric', timeZone: 'UTC' }) : '');

export function Stars({ value, className }: { value: number; className?: string }) {
    return (
        <span role="img" aria-label={`${value} out of 5 stars`} className={cn('inline-flex items-center gap-0.5', className)}>
            {[1, 2, 3, 4, 5].map((n) => (
                <Star key={n} aria-hidden="true" className={cn('h-4 w-4', n <= Math.round(value) ? 'fill-amber-400 text-amber-400' : 'text-muted-foreground')} />
            ))}
        </span>
    );
}

function StarInput({ value, onChange, invalid }: { value: number | undefined; onChange: (n: number) => void; invalid?: boolean }) {
    return (
        <div role="radiogroup" aria-label="Your rating" aria-invalid={invalid} className="inline-flex gap-1">
            {[1, 2, 3, 4, 5].map((n) => (
                <button
                    key={n}
                    type="button"
                    role="radio"
                    aria-checked={value === n}
                    aria-label={`${n} ${n === 1 ? 'star' : 'stars'}`}
                    onClick={() => onChange(n)}
                    className="rounded p-0.5 focus-visible:outline focus-visible:outline-2 focus-visible:outline-primary"
                >
                    <Star aria-hidden="true" className={cn('h-7 w-7', value !== undefined && n <= value ? 'fill-amber-400 text-amber-400' : 'text-muted-foreground')} />
                </button>
            ))}
        </div>
    );
}

/** Runs an Inertia write, toasts the outcome and surfaces validation errors through `onFieldErrors`. */
function useWrite() {
    const { toast } = useToast();
    const [busy, setBusy] = useState(false);

    function run(method: 'post' | 'put' | 'delete', url: string, data: Record<string, string | number>, opts: { success: string; onDone?: () => void; onFieldErrors?: (e: Record<string, string>) => void }) {
        setBusy(true);
        const common = {
            preserveScroll: true,
            onSuccess: () => {
                toast({ variant: 'success', title: opts.success });
                opts.onDone?.();
            },
            onError: (errors: Record<string, string>) => {
                opts.onFieldErrors?.(errors);
                const first = Object.values(errors)[0];
                toast({ variant: 'destructive', title: 'Could not save', description: first ?? 'Please try again.' });
            },
            onFinish: () => setBusy(false),
        };
        if (method === 'delete') router.delete(url, { ...common, data });
        else router[method](url, data, common);
    }

    return { run, busy };
}

function ReviewForm({ slug, existing, minBody, onClose }: { slug: string; existing?: ReviewItemData; minBody: number; onClose?: () => void }) {
    const schema = useMemo(() => reviewSchema(minBody), [minBody]);
    const form = useForm<ReviewFormValues>({
        resolver: zodResolver(schema),
        defaultValues: { rating: existing?.rating as number, title: existing?.title ?? '', body: existing?.body ?? '' },
    });
    const { run, busy } = useWrite();
    const { errors } = form.formState;
    const rating = form.watch('rating');

    const submit = form.handleSubmit((values) => {
        const url = existing ? `/reviews/${existing.id}` : `/products/${encodeURIComponent(slug)}/reviews`;
        run(existing ? 'put' : 'post', url, values, {
            success: existing ? 'Review updated' : 'Review published',
            onDone: () => {
                if (!existing) form.reset({ rating: undefined as unknown as number, title: '', body: '' });
                onClose?.();
            },
            onFieldErrors: (e) => {
                for (const key of ['rating', 'title', 'body'] as const) if (e[key]) form.setError(key, { message: e[key] });
                if (e.review) form.setError('root', { message: e.review });
            },
        });
    });

    return (
        <form onSubmit={submit} noValidate className="space-y-4" aria-label={existing ? 'Edit your review' : 'Write a review'}>
            <div>
                <Label>Rating</Label>
                <StarInput value={rating} onChange={(n) => form.setValue('rating', n, { shouldValidate: true })} invalid={!!errors.rating} />
                <FieldError id="rating-error" message={errors.rating?.message} />
            </div>
            <div>
                <Label htmlFor="review-title">Title (optional)</Label>
                <Input id="review-title" {...form.register('title')} aria-invalid={!!errors.title} aria-describedby="review-title-error" />
                <FieldError id="review-title-error" message={errors.title?.message} />
            </div>
            <div>
                <Label htmlFor="review-body">Your review</Label>
                <Textarea id="review-body" rows={5} {...form.register('body')} aria-invalid={!!errors.body} aria-describedby="review-body-error" />
                <FieldError id="review-body-error" message={errors.body?.message} />
            </div>
            {errors.root?.message && (
                <p role="alert" className="text-sm text-destructive">
                    {errors.root.message}
                </p>
            )}
            <div className="flex gap-2">
                <Button type="submit" disabled={busy}>
                    {existing ? 'Save changes' : 'Post review'}
                </Button>
                {onClose && (
                    <Button type="button" variant="secondary" onClick={onClose}>
                        Cancel
                    </Button>
                )}
            </div>
        </form>
    );
}

function ReportDialog({ review, onClose }: { review: ReviewItemData; onClose: () => void }) {
    const [reason, setReason] = useState<string>(REPORT_REASONS[0].value);
    const [details, setDetails] = useState('');
    const { run, busy } = useWrite();

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Report this review</DialogTitle>
                    <DialogDescription>Tell our moderators what is wrong. Reports are private.</DialogDescription>
                </DialogHeader>
                <div className="space-y-3">
                    <div>
                        <Label htmlFor="report-reason">Reason</Label>
                        <NativeSelect id="report-reason" value={reason} onChange={(e) => setReason(e.target.value)}>
                            {REPORT_REASONS.map((r) => (
                                <option key={r.value} value={r.value}>
                                    {r.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    <div>
                        <Label htmlFor="report-details">Details (optional)</Label>
                        <Textarea id="report-details" rows={3} maxLength={1000} value={details} onChange={(e) => setDetails(e.target.value)} />
                    </div>
                </div>
                <DialogFooter>
                    <Button variant="secondary" onClick={onClose}>
                        Cancel
                    </Button>
                    <Button disabled={busy} onClick={() => run('post', `/reviews/${review.id}/report`, { reason, details }, { success: 'Report sent', onDone: onClose })}>
                        Send report
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

function ResponseForm({ review, onClose }: { review: ReviewItemData; onClose: () => void }) {
    const [body, setBody] = useState(review.owner_response?.body ?? '');
    const [error, setError] = useState<string | null>(null);
    const { run, busy } = useWrite();

    return (
        <form
            className="mt-3 space-y-2"
            aria-label="Respond to this review"
            onSubmit={(e) => {
                e.preventDefault();
                if (body.trim().length < 2) return setError('Write a response first.');
                setError(null);
                run('put', `/reviews/${review.id}/response`, { body }, { success: 'Response saved', onDone: onClose, onFieldErrors: (er) => setError(er.body ?? null) });
            }}
        >
            <Label htmlFor={`response-${review.id}`}>Your response as the owner</Label>
            <Textarea id={`response-${review.id}`} rows={3} maxLength={2000} value={body} onChange={(e) => setBody(e.target.value)} aria-invalid={!!error} />
            <FieldError message={error ?? undefined} />
            <div className="flex gap-2">
                <Button type="submit" size="sm" disabled={busy}>
                    Save response
                </Button>
                <Button type="button" size="sm" variant="secondary" onClick={onClose}>
                    Cancel
                </Button>
            </div>
        </form>
    );
}

function ReviewItem({ review, authed, minBody, slug, mine = false }: { review: ReviewItemData; authed: boolean; minBody: number; slug: string; mine?: boolean }) {
    const [mode, setMode] = useState<'view' | 'edit' | 'report' | 'respond' | 'delete'>('view');
    const { run, busy } = useWrite();
    const loginPrompt = () => router.visit('/login');

    function toggleHelpful() {
        if (!authed) return loginPrompt();
        const url = `/reviews/${review.id}/helpful`;
        if (review.viewer_helpful) router.delete(url, { preserveScroll: true });
        else router.post(url, {}, { preserveScroll: true });
    }

    if (mode === 'edit') {
        return (
            <li className="rounded-lg border border-border p-4">
                <ReviewForm slug={slug} existing={review} minBody={minBody} onClose={() => setMode('view')} />
            </li>
        );
    }

    return (
        <li className="rounded-lg border border-border p-4">
            <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                <Stars value={review.rating} />
                {review.title && <h3 className="font-semibold">{review.title}</h3>}
            </div>
            <p className="mt-1 text-xs text-muted-foreground">
                {mine ? 'You' : review.author_username ? <Link href={`/u/${review.author_username}`} className="hover:underline">{review.author}</Link> : review.author} · {date(review.created_at)}
                {review.edited_at && ' · edited'}
            </p>
            {review.hidden && (
                <p role="status" className="mt-2 rounded-md bg-muted px-3 py-2 text-sm">
                    This review was hidden by our moderators and is not visible to others or counted in the rating.
                </p>
            )}
            <p className="mt-2 whitespace-pre-line text-sm">{review.body}</p>

            {review.owner_response && mode !== 'respond' && (
                <div className="mt-3 rounded-md border-l-2 border-primary bg-muted/50 px-3 py-2 text-sm">
                    <p className="text-xs font-semibold text-muted-foreground">Response from the owner{review.owner_response.responded_at && ` · ${date(review.owner_response.responded_at)}`}</p>
                    <p className="mt-1 whitespace-pre-line">{review.owner_response.body}</p>
                </div>
            )}
            {mode === 'respond' && <ResponseForm review={review} onClose={() => setMode('view')} />}

            <div className="mt-3 flex flex-wrap items-center gap-2">
                {!mine && (review.can.vote || !authed) && (
                    <Button variant="secondary" size="sm" aria-pressed={review.viewer_helpful} onClick={toggleHelpful}>
                        <ThumbsUp className="h-4 w-4" aria-hidden="true" />
                        Helpful ({review.helpful_count})
                    </Button>
                )}
                {(mine || (authed && !review.can.vote)) && review.helpful_count > 0 && <span className="text-xs text-muted-foreground">{review.helpful_count} found this helpful</span>}
                {mine && !review.hidden && (
                    <>
                        <Button variant="ghost" size="sm" onClick={() => setMode('edit')}>
                            Edit
                        </Button>
                        <Button variant="ghost" size="sm" onClick={() => setMode('delete')}>
                            Delete
                        </Button>
                    </>
                )}
                {review.can.respond && mode !== 'respond' && (
                    <>
                        <Button variant="ghost" size="sm" onClick={() => setMode('respond')}>
                            {review.owner_response ? 'Edit response' : 'Respond'}
                        </Button>
                        {review.owner_response && (
                            <Button variant="ghost" size="sm" disabled={busy} onClick={() => run('delete', `/reviews/${review.id}/response`, {}, { success: 'Response removed' })}>
                                Remove response
                            </Button>
                        )}
                    </>
                )}
                {!mine && (review.can.report || !authed) && (
                    <Button variant="ghost" size="sm" onClick={() => (authed ? setMode('report') : loginPrompt())}>
                        <Flag className="h-4 w-4" aria-hidden="true" />
                        Report
                    </Button>
                )}
            </div>

            {mode === 'report' && <ReportDialog review={review} onClose={() => setMode('view')} />}
            {mode === 'delete' && (
                <Dialog open onOpenChange={(o) => !o && setMode('view')}>
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>Delete your review?</DialogTitle>
                            <DialogDescription>It will be removed and your rating will no longer count. You can write a new review afterwards.</DialogDescription>
                        </DialogHeader>
                        <DialogFooter>
                            <Button variant="secondary" onClick={() => setMode('view')}>
                                Cancel
                            </Button>
                            <Button variant="destructive" disabled={busy} onClick={() => run('delete', `/reviews/${review.id}`, {}, { success: 'Review deleted', onDone: () => setMode('view') })}>
                                Delete review
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
            )}
        </li>
    );
}

export function Reviews({ slug, reviews, myReview, summary, viewer }: ReviewsProps) {
    const { auth } = usePage<PageProps>().props;
    const authed = !!auth?.user;
    const others = reviews.data.filter((r) => !r.mine);

    return (
        <div className="space-y-6">
            {summary.count > 0 && summary.average !== null ? (
                <div className="flex flex-wrap items-center gap-6">
                    <div>
                        <p className="text-4xl font-semibold">{summary.average.toFixed(1)}</p>
                        <Stars value={summary.average} />
                        <p className="mt-1 text-sm text-muted-foreground">
                            {summary.count} {summary.count === 1 ? 'review' : 'reviews'}
                        </p>
                    </div>
                    <ul aria-label="Rating breakdown" className="min-w-48 flex-1 space-y-1 text-sm">
                        {[5, 4, 3, 2, 1].map((n) => {
                            const c = summary.distribution[String(n)] ?? 0;
                            return (
                                <li key={n} className="flex items-center gap-2">
                                    <span className="w-12 text-muted-foreground">{n} star</span>
                                    <span className="h-2 flex-1 overflow-hidden rounded bg-muted" aria-hidden="true">
                                        <span className="block h-full bg-amber-400" style={{ width: `${summary.count ? (c / summary.count) * 100 : 0}%` }} />
                                    </span>
                                    <span className="w-8 text-right text-muted-foreground">{c}</span>
                                </li>
                            );
                        })}
                    </ul>
                </div>
            ) : (
                <p className="rounded-md border border-dashed border-border px-4 py-5 text-sm text-muted-foreground">No reviews yet. Be the first to share your experience.</p>
            )}

            <div>
                {!authed && (
                    <p className="text-sm">
                        <Link href="/login" className="font-medium text-primary hover:underline">
                            Log in
                        </Link>{' '}
                        to write a review, mark reviews helpful or report them.
                    </p>
                )}
                {authed && viewer.can_review && (
                    <div className="rounded-lg border border-border p-4">
                        <h3 className="mb-3 font-semibold">Write a review</h3>
                        <ReviewForm slug={slug} minBody={viewer.min_body} />
                    </div>
                )}
                {authed && viewer.blocked === 'owner' && <p className="text-sm text-muted-foreground">You own this product, so you cannot review it. You can respond to reviews below.</p>}
                {authed && viewer.blocked === 'submitter' && <p className="text-sm text-muted-foreground">You submitted this product, so you cannot review it.</p>}
            </div>

            {myReview && (
                <section aria-label="Your review">
                    <h3 className="mb-2 text-sm font-semibold text-muted-foreground">Your review</h3>
                    <ul>
                        <ReviewItem review={myReview} authed minBody={viewer.min_body} slug={slug} mine />
                    </ul>
                </section>
            )}

            {others.length > 0 && (
                <ul className="space-y-4">
                    {others.map((r) => (
                        <ReviewItem key={r.id} review={r} authed={authed} minBody={viewer.min_body} slug={slug} />
                    ))}
                </ul>
            )}
            <Pagination links={reviews.links} />
        </div>
    );
}
