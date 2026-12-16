<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Admin\Models\AuditLog;
use App\Domain\Catalog\Models\Product;
use App\Domain\Extraction\Models\ExtractionResult;
use App\Domain\Submission\Actions\ApproveSubmission;
use App\Domain\Submission\Actions\RejectSubmission;
use App\Domain\Submission\Enums\SubmissionStatus;
use App\Domain\Submission\Models\Submission;
use App\Domain\Submission\Services\SubmissionAssets;
use App\Domain\Submission\Services\SubmissionPreview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Moderation queue of submitted listings. Moderators, admins and super admins (route middleware + SubmissionPolicy::review). */
class SubmissionController extends AdminController
{
    private const PER_PAGE = 20;

    private const STATUSES = ['submitted', 'approved', 'rejected'];

    public function index(Request $request): Response
    {
        $this->authorize('review', new Submission);

        $status = in_array($request->query('status'), [...self::STATUSES, 'all'], true) ? (string) $request->query('status') : 'submitted';
        $from = $this->date($request->query('from'));
        $to = $this->date($request->query('to'));

        $page = Submission::query()
            ->with(['user:id,name', 'product:id,name,slug,website_host,status'])
            ->whereIn('status', $status === 'all' ? self::STATUSES : [$status])
            ->when($from, fn ($q) => $q->where('submitted_at', '>=', $from->startOfDay()))
            ->when($to, fn ($q) => $q->where('submitted_at', '<=', $to->endOfDay()))
            ->orderByRaw($status === 'submitted' ? 'submitted_at asc nulls last' : 'submitted_at desc nulls last')->orderBy('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $results = ExtractionResult::query()->whereIn('submission_id', $page->pluck('id'))->get()->keyBy('submission_id');

        $page->through(fn (Submission $s) => [
            'id' => $s->id,
            'status' => $s->status->value,
            'product_name' => $s->product?->name ?? $s->domain,
            'domain' => $s->domain,
            'submitter' => $s->user?->name,
            'submitted_at' => $s->submitted_at?->toIso8601String(),
            'is_own' => $s->user_id === $request->user()->id && ! $request->user()->hasRole(\App\Domain\Identity\Models\Role::SUPER_ADMIN),
            'flags' => $this->flags($s, $results->get($s->id)),
        ]);

        return Inertia::render('Admin/Submissions/Index', [
            'submissions' => $page,
            'filters' => ['status' => $status, 'from' => $from?->toDateString() ?? '', 'to' => $to?->toDateString() ?? ''],
            'statuses' => ['submitted', 'approved', 'rejected', 'all'],
        ]);
    }

    public function show(Request $request, Submission $submission): Response
    {
        $this->authorize('review', $submission);
        abort_unless(in_array($submission->status, [SubmissionStatus::Submitted, SubmissionStatus::Approved, SubmissionStatus::Rejected], true) && $submission->product_id !== null, 404);

        $submission->load(['user:id,name,created_at', 'reviewer:id,name']);
        $product = Product::withTrashed()->with(['categories:id,name,slug', 'tags:id,name,slug', 'features', 'links'])->findOrFail($submission->product_id);
        $result = ExtractionResult::query()->where('submission_id', $submission->id)->with('sources')->first();
        $original = SubmissionPreview::draft($result);

        return Inertia::render('Admin/Submissions/Show', [
            'submission' => [
                'id' => $submission->id,
                'status' => $submission->status->value,
                'domain' => $submission->domain,
                'submitted_url' => $submission->submitted_url,
                'submitter' => $submission->user?->name,
                'submitter_since' => $submission->user?->created_at?->toDateString(),
                'submitted_at' => $submission->submitted_at?->toIso8601String(),
                'reviewed_at' => $submission->reviewed_at?->toIso8601String(),
                'reviewed_by' => $submission->reviewer?->name,
                'rejection_reason' => $submission->rejection_reason,
                'is_own' => $submission->user_id === $request->user()->id && ! $request->user()->hasRole(\App\Domain\Identity\Models\Role::SUPER_ADMIN),
            ],
            'product' => [
                'id' => $product->id,
                'name' => $product->name,
                'slug' => $product->slug,
                'status' => $product->status->value,
                'tagline' => $product->tagline,
                'description' => $product->description,
                'website_url' => $product->website_url,
                'pricing_model' => $product->pricing_model,
                'product_type' => $product->product_type,
                'categories' => $product->categories->map->only(['id', 'name'])->values()->all(),
                'tags' => $product->tags->pluck('name')->values()->all(),
                'features' => $product->features->pluck('title')->values()->all(),
                'links' => $product->links->map->only(['label', 'url'])->values()->all(),
            ],
            'suggested' => ['name' => $original['name'], 'tagline' => $original['tagline'], 'description' => $original['description']],
            'provenance' => SubmissionPreview::provenance($result),
            'sources' => $result?->sources->map(fn ($s) => [
                'field' => $s->field, 'source' => $s->source, 'confidence' => (float) $s->confidence, 'excerpt' => $s->value_excerpt,
            ])->values()->all() ?? [],
            'flags' => $this->flags($submission, $result),
            'assets' => [
                'logo_url' => SubmissionAssets::url($submission, $result, 'logo'),
                'screenshot_url' => SubmissionAssets::url($submission, $result, 'screenshot'),
            ],
            'history' => $this->history($submission, $product),
            'presets' => config('submission.rejection_presets'),
            'can' => ['moderate' => $submission->status === SubmissionStatus::Submitted && ($submission->user_id !== $request->user()->id || $request->user()->hasRole(\App\Domain\Identity\Models\Role::SUPER_ADMIN))],
        ]);
    }

    public function approve(Request $request, Submission $submission, ApproveSubmission $action): RedirectResponse
    {
        $this->authorize('review', $submission);
        $outcome = $action->handle($request->user(), $submission);

        return $outcome->applied
            ? $this->toast(redirect()->route('admin.submissions.index'), "Approved \"{$outcome->product->name}\". It is now live.")
            : $this->toast(redirect()->route('admin.submissions.show', $submission), 'Already approved. Nothing changed.', 'default');
    }

    public function reject(Request $request, Submission $submission, RejectSubmission $action): RedirectResponse
    {
        $this->authorize('review', $submission);
        $presets = (array) config('submission.rejection_presets');
        $data = $request->validate([
            'preset' => ['required', 'string', Rule::in(array_keys($presets))],
            'note' => ['nullable', 'string', 'max:500', Rule::requiredIf($request->input('preset') === 'other')],
        ]);

        $reason = $data['preset'] === 'other' ? trim((string) $data['note']) : $presets[$data['preset']].(filled($data['note'] ?? null) ? ' '.trim($data['note']) : '');
        $outcome = $action->handle($request->user(), $submission, $reason);

        return $outcome->applied
            ? $this->toast(redirect()->route('admin.submissions.index'), "Rejected \"{$outcome->product->name}\". The submitter was notified.")
            : $this->toast(redirect()->route('admin.submissions.show', $submission), 'Already rejected. Nothing changed.', 'default');
    }

    /** @return array{low_confidence: list<string>, unmapped_category: bool, duplicate_suspicion: bool} */
    private function flags(Submission $s, ?ExtractionResult $result): array
    {
        $product = $s->relationLoaded('product') ? $s->product : $s->product()->first();
        $unmapped = in_array('unknown_category', (array) ($result?->data['moderation_flags'] ?? []), true)
            || SubmissionPreview::unmatchedCategories($result) !== []
            || ($product !== null && ! $product->categories()->exists());

        $duplicate = false;
        if ($product !== null) {
            $duplicate = Product::withTrashed()->whereKeyNot($product->id)
                ->where(function ($q) use ($product) {
                    $q->whereRaw('lower(name) = ?', [mb_strtolower($product->name)]);
                    if ($product->website_host !== null) {
                        $q->orWhere('website_host', $product->website_host);
                    }
                })->exists();
        }

        return ['low_confidence' => SubmissionPreview::lowConfidenceFields($result), 'unmapped_category' => $unmapped, 'duplicate_suspicion' => $duplicate];
    }

    /** @return list<array{at: string, action: string, actor: string|null, detail: string|null}> */
    private function history(Submission $submission, Product $product): array
    {
        return AuditLog::query()->with('actor:id,name')
            ->where(fn ($q) => $q->where(fn ($w) => $w->where('subject_type', $product->getMorphClass())->where('subject_id', $product->id))
                ->orWhere(fn ($w) => $w->where('subject_type', $submission->getMorphClass())->where('subject_id', $submission->id)))
            ->orderBy('created_at')->orderBy('id')->limit(50)->get()
            ->map(fn (AuditLog $l) => [
                'at' => $l->created_at?->toIso8601String() ?? '',
                'action' => $l->action,
                'actor' => $l->actor?->name,
                'detail' => isset($l->meta['reason']) ? (string) $l->meta['reason'] : null,
            ])->all();
    }

    private function date(mixed $value): ?Carbon
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        try {
            return Carbon::createFromFormat('!Y-m-d', $value);
        } catch (\Throwable) {
            return null;
        }
    }
}
