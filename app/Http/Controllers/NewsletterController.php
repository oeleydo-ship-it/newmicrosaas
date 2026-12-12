<?php

namespace App\Http\Controllers;

use App\Domain\Newsletter\Mail\ConfirmSubscription;
use App\Domain\Newsletter\Models\NewsletterSubscriber;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class NewsletterController extends Controller
{
    private const GENERIC = 'Check your inbox to confirm your subscription.';

    public function subscribe(Request $request): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email:rfc', 'max:254'],
            'topics' => ['nullable', 'array'],
            'topics.*' => ['string', Rule::in(NewsletterSubscriber::TOPICS)],
        ]);

        $email = Str::lower(trim($data['email']));
        $topics = array_values(array_unique($data['topics'] ?? [])) ?: ['weekly_trending'];

        try {
            $token = $this->store($email, $topics);
        } catch (UniqueConstraintViolationException) {
            // Concurrent first-time subscribe: the other request already created and mailed it.
            $token = null;
        }

        if ($token !== null) {
            Mail::to($email)->queue(new ConfirmSubscription($token));
        }

        return $request->expectsJson()
            ? response()->json(['message' => self::GENERIC])
            : back()->with('newsletter', self::GENERIC);
    }

    private function store(string $email, array $topics): ?string
    {
        return DB::transaction(function () use ($email, $topics) {
            $sub = NewsletterSubscriber::query()->whereRaw('lower(email) = ?', [$email])->lockForUpdate()->first();

            // Confirmed addresses and recently mailed ones: do nothing, answer identically.
            if ($sub && ($sub->status === 'confirmed' || $sub->confirmation_sent_at?->gt(now()->subHour()))) {
                return null;
            }

            $token = Str::random(64);
            $sub ??= new NewsletterSubscriber(['email' => $email, 'unsubscribe_token' => Str::random(64)]);
            $sub->fill([
                'status' => 'pending',
                'topics' => $topics,
                'confirm_token' => NewsletterSubscriber::hashToken($token),
                'confirmation_sent_at' => now(),
                'unsubscribed_at' => null,
            ])->save();

            return $token;
        });

    }

    public function showConfirm(string $token): Response
    {
        $valid = NewsletterSubscriber::query()
            ->where('confirm_token', NewsletterSubscriber::hashToken($token))->where('status', 'pending')->exists();

        return $valid ? Inertia::render('Newsletter/Status', ['state' => 'confirm', 'token' => $token]) : $this->status('invalid');
    }

    public function showUnsubscribe(string $token): Response
    {
        $valid = NewsletterSubscriber::query()->where('unsubscribe_token', $token)->exists();

        return $valid ? Inertia::render('Newsletter/Status', ['state' => 'unsubscribe', 'token' => $token]) : $this->status('invalid');
    }

    public function confirm(string $token): Response
    {
        $sub = NewsletterSubscriber::query()
            ->where('confirm_token', NewsletterSubscriber::hashToken($token))
            ->where('status', 'pending')
            ->first();

        if (! $sub || ! hash_equals((string) $sub->confirm_token, NewsletterSubscriber::hashToken($token))) {
            return $this->status('invalid');
        }

        $sub->update(['status' => 'confirmed', 'confirmed_at' => now(), 'confirm_token' => null]);

        return $this->status('confirmed');
    }

    public function unsubscribe(string $token): Response
    {
        $sub = NewsletterSubscriber::query()->where('unsubscribe_token', $token)->first();

        if (! $sub || ! hash_equals($sub->unsubscribe_token, $token)) {
            return $this->status('invalid');
        }

        if ($sub->status !== 'unsubscribed') {
            $sub->update(['status' => 'unsubscribed', 'unsubscribed_at' => now(), 'confirm_token' => null]);
        }

        return $this->status('unsubscribed');
    }

    private function status(string $state): Response
    {
        return Inertia::render('Newsletter/Status', ['state' => $state]);
    }
}
