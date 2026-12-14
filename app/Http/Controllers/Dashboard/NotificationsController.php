<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class NotificationsController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $page = $user->notifications()->latest()->paginate((int) config('community.notifications.per_page'))->withQueryString();
        $page->setCollection(collect(self::present($page->getCollection())));

        return Inertia::render('Dashboard/Notifications', [
            'notifications' => $page,
            'unread' => $user->unreadNotifications()->count(),
        ]);
    }

    public function read(Request $request, string $id): RedirectResponse
    {
        $request->user()->notifications()->whereKey($id)->firstOrFail()->markAsRead();

        return back();
    }

    public function readAll(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return back();
    }

    /**
     * @param  Collection<int, DatabaseNotification>  $notifications
     * @return list<array<string, mixed>>
     */
    public static function present(Collection $notifications): array
    {
        return $notifications->map(fn (DatabaseNotification $n) => [
            'id' => $n->id,
            'message' => (string) ($n->data['message'] ?? 'Notification'),
            'url' => is_string($n->data['url'] ?? null) && str_starts_with($n->data['url'], '/') && ! str_starts_with($n->data['url'], '//') ? $n->data['url'] : null,
            'read' => $n->read_at !== null,
            'created_at' => $n->created_at?->toIso8601String(),
        ])->values()->all();
    }
}
