<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Content\Automation\TextSimilarity;
use App\Domain\Content\Automation\TopicBacklog;
use App\Domain\Content\Models\BlogAutomationSettings;
use App\Domain\Content\Models\BlogGenerationRun;
use App\Domain\Content\Models\BlogTopic;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** The topic backlog: ideas and keywords from people, proposals from the AI. */
class BlogTopicController extends Controller
{
    public function __construct(private readonly TopicBacklog $topics) {}

    public function index(Request $request): Response
    {
        $status = (string) $request->query('status', 'backlog');
        $q = trim((string) $request->query('q', ''));

        return Inertia::render('Admin/Blog/Topics', [
            'topics' => BlogTopic::query()->when($status !== 'all', fn ($query) => $query->where('status', $status))
                ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w->where('title', 'ilike', '%'.addcslashes($q, '%_\\').'%')->orWhere('primary_keyword', 'ilike', '%'.addcslashes($q, '%_\\').'%')))
                ->orderByDesc('priority')->orderByDesc('id')->paginate(30)->withQueryString()
                ->through(fn (BlogTopic $t) => $t->only(['id', 'title', 'primary_keyword', 'secondary_keywords', 'format', 'category', 'angle', 'source', 'status', 'relevance', 'priority', 'search_volume', 'keyword_difficulty'])
                    + ['expires_at' => $t->expires_at?->toIso8601String(), 'sources' => array_map(fn ($s) => ['outlet' => $s['outlet'], 'title' => $s['title'], 'url' => $s['url']], $t->sources ?? [])]),
            'filters' => ['status' => $status, 'q' => $q], 'formats' => BlogTopic::FORMATS,
            'counts' => BlogTopic::query()->toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'searching' => BlogGenerationRun::query()->active()->where('kind', 'discovery')->exists(), 'categories' => BlogAutomationSettings::current()->categories ?? [],
        ]);
    }

    /** One idea or keyword per line. */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['lines' => ['required', 'string', 'max:20000'], 'kind' => ['required', Rule::in(['topic', 'keyword'])], 'category' => ['nullable', 'string', 'max:80'], 'priority' => ['nullable', 'integer', 'between:0,200']]);
        $lines = array_slice(array_values(array_unique(array_filter(array_map('trim', preg_split('/\r?\n/', $data['lines']) ?: [])))), 0, 200);
        $added = 0;
        foreach ($lines as $line) {
            $added += $this->topics->add(['title' => $line, 'primary_keyword' => $data['kind'] === 'keyword' ? $line : null, 'relevance' => 80, 'category' => $data['category'] ?? null]
                + (isset($data['priority']) ? ['priority' => $data['priority']] : []), $data['kind'] === 'keyword' ? 'keyword' : 'manual', $request->user()) ? 1 : 0;
        }
        if ($added === 0) {
            throw ValidationException::withMessages(['lines' => 'Everything on this list is already planned or written.']);
        }

        return back()->with('toast', BlogAutomationController::toast("{$added} added".(($skipped = count($lines) - $added) ? ", {$skipped} skipped as duplicates." : '.')));
    }

    public function update(Request $request, BlogTopic $topic): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:240'], 'primary_keyword' => ['nullable', 'string', 'max:120'], 'secondary_keywords' => ['nullable', 'array', 'max:10'], 'secondary_keywords.*' => ['string', 'max:120'],
            'format' => ['required', Rule::in(BlogTopic::FORMATS)], 'category' => ['nullable', 'string', 'max:80'], 'angle' => ['nullable', 'string', 'max:1000'], 'priority' => ['required', 'integer', 'between:0,200'],
            'search_volume' => ['nullable', 'integer', 'min:0', 'max:100000000'], 'keyword_difficulty' => ['nullable', 'integer', 'between:0,100'], 'status' => ['nullable', Rule::in(['backlog', 'rejected'])],
        ]);
        if (in_array($topic->status, ['used', 'in_use'], true)) {
            throw ValidationException::withMessages(['title' => 'This topic is already being used.']);
        }
        if ($data['title'] !== $topic->title) {
            if ($twin = $this->topics->duplicate($data['title'], '', $topic->id)) {
                throw ValidationException::withMessages(['title' => "Too similar to \"{$twin}\"."]);
            }
            $data['fingerprint'] = TextSimilarity::fingerprint($data['title']);
        }
        if ($topic->status === 'expired' && ($data['status'] ?? '') === 'backlog') {
            $data['expires_at'] = now()->addDays((int) config('blog.trends.keep_days'));
        }
        $topic->update(array_filter($data, fn ($v, $k) => $k !== 'status' || $v !== null, ARRAY_FILTER_USE_BOTH));

        return back()->with('toast', BlogAutomationController::toast('Topic saved.'));
    }

    public function destroy(BlogTopic $topic): RedirectResponse
    {
        if ($topic->status === 'in_use') {
            return back()->with('toast', BlogAutomationController::toast('This topic is in the calendar. Cancel that entry first.', 'error'));
        }
        $topic->delete();

        return back()->with('toast', BlogAutomationController::toast('Topic deleted.'));
    }
}
