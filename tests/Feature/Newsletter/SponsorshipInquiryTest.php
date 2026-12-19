<?php

use App\Domain\Admin\Models\AuditLog;
use App\Domain\Newsletter\Models\SponsorshipInquiry;
use App\Http\Controllers\SponsorshipInquiryController;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia as Assert;

function validInquiry(array $over = []): array
{
    return array_merge([
        'name' => 'Ada Founder',
        'email' => 'Ada@Example.com',
        'company' => 'NoteBot',
        'website' => 'https://notebot.example',
        'message' => 'We are launching an AI meeting notes tool for small teams and want to reach founders.',
        'timing' => 'Flexible, ideally next month',
    ], $over);
}

beforeEach(fn () => RateLimiter::clear('sponsor-inquiry'));

it('shows the public sponsorship page without prices or availability promises', function () {
    $response = $this->get('/newsletter/sponsor')->assertOk();

    $response->assertInertia(fn (Assert $page) => $page
        ->component('Newsletter/Sponsor')
        ->where('honeypot', SponsorshipInquiryController::HONEYPOT)
        ->where('seo.canonical', url('/newsletter/sponsor')));

    $source = file_get_contents(resource_path('js/Pages/Newsletter/Sponsor.tsx'));
    expect($source)->not->toMatch('/[$€£]\s?\d/')
        ->and($source)->toContain('Availability and pricing are not')
        ->and($source)->toContain('does not reserve a slot');
});

it('links to the sponsorship page from the homepage newsletter box', function () {
    expect(file_get_contents(resource_path('js/Pages/Home.tsx')))->toContain('href="/newsletter/sponsor"');
});

it('stores a valid inquiry for review without sending email', function () {
    Mail::fake();

    $this->from('/newsletter/sponsor')
        ->post('/newsletter/sponsor', validInquiry())
        ->assertRedirect('/newsletter/sponsor')
        ->assertSessionHasNoErrors()
        ->assertSessionHas('toast.variant', 'success');

    $inquiry = SponsorshipInquiry::sole();
    expect($inquiry->email)->toBe('ada@example.com')
        ->and($inquiry->status)->toBe('new')
        ->and($inquiry->company)->toBe('NoteBot')
        ->and($inquiry->ip_hash)->toHaveLength(64)
        ->and($inquiry->ip_hash)->not->toContain('127.0.0.1');
    Mail::assertNothingOutgoing();
});

it('records the signed-in user when there is one', function () {
    $user = roleUser('user');

    $this->actingAs($user)->post('/newsletter/sponsor', validInquiry())->assertSessionHasNoErrors();

    expect(SponsorshipInquiry::sole()->user_id)->toBe($user->id);
});

it('validates required fields, email, website scheme and message length', function (array $over, string $field) {
    $this->post('/newsletter/sponsor', validInquiry($over))->assertSessionHasErrors($field);
    expect(SponsorshipInquiry::count())->toBe(0);
})->with([
    'missing name' => [['name' => ''], 'name'],
    'bad email' => [['email' => 'not-an-email'], 'email'],
    'missing company' => [['company' => ' '], 'company'],
    'javascript website' => [['website' => 'javascript:alert(1)'], 'website'],
    'ftp website' => [['website' => 'ftp://files.example.com'], 'website'],
    'short message' => [['message' => 'Hi there'], 'message'],
    'whitespace message' => [['message' => str_repeat(' ', 40)], 'message'],
    'huge message' => [['message' => str_repeat('a', 3001)], 'message'],
]);

it('quietly drops submissions that fill the honeypot', function () {
    $this->post('/newsletter/sponsor', validInquiry([SponsorshipInquiryController::HONEYPOT => 'spam']))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('toast.variant', 'success');

    expect(SponsorshipInquiry::count())->toBe(0);
});

it('throttles repeated submissions from one address', function () {
    foreach (range(1, 3) as $_) {
        $this->post('/newsletter/sponsor', validInquiry())->assertSessionHasNoErrors();
    }

    $this->post('/newsletter/sponsor', validInquiry())->assertStatus(429);
    expect(SponsorshipInquiry::count())->toBe(3);
});

it('requires a CSRF token', function () {
    // Laravel skips the CSRF check while running tests; swap in the real middleware without that skip.
    app()->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
    {
        protected function runningUnitTests()
        {
            return false;
        }
    });

    $this->post('/newsletter/sponsor', validInquiry())->assertStatus(419);
    expect(SponsorshipInquiry::count())->toBe(0);
});

it('lets admins review, filter and update inquiries with an audit trail', function () {
    $admin = roleUser('admin');
    $inquiry = SponsorshipInquiry::create(validInquiry(['email' => 'ada@example.com']));
    SponsorshipInquiry::create(validInquiry(['company' => 'Other Co']))->forceFill(['status' => 'spam'])->save();

    $this->actingAs($admin)->get('/admin/sponsorship-inquiries')->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/SponsorshipInquiries')
            ->has('inquiries.data', 2)
            ->where('counts.new', 1)
            ->where('counts.spam', 1)
            ->missing('inquiries.data.0.ip_hash'));

    $this->actingAs($admin)->get('/admin/sponsorship-inquiries?status=new')
        ->assertInertia(fn (Assert $page) => $page->has('inquiries.data', 1)->where('inquiries.data.0.company', 'NoteBot'));

    $this->actingAs($admin)
        ->patch("/admin/sponsorship-inquiries/{$inquiry->id}", ['status' => 'contacted', 'admin_notes' => 'Replied with options'])
        ->assertSessionHasNoErrors();

    $inquiry->refresh();
    expect($inquiry->status)->toBe('contacted')
        ->and($inquiry->admin_notes)->toBe('Replied with options')
        ->and($inquiry->reviewed_by)->toBe($admin->id)
        ->and($inquiry->reviewed_at)->not->toBeNull()
        ->and(AuditLog::where('action', 'sponsorship_inquiry.updated')->exists())->toBeTrue();

    $this->actingAs($admin)
        ->patch("/admin/sponsorship-inquiries/{$inquiry->id}", ['status' => 'booked'])
        ->assertSessionHasErrors('status');
});

it('keeps inquiries away from guests, members and moderators', function () {
    $inquiry = SponsorshipInquiry::create(validInquiry());

    $this->get('/admin/sponsorship-inquiries')->assertRedirect('/login');
    $this->patch("/admin/sponsorship-inquiries/{$inquiry->id}", ['status' => 'closed'])->assertRedirect('/login');

    foreach (['user', 'moderator'] as $role) {
        $u = roleUser($role);
        $this->actingAs($u)->get('/admin/sponsorship-inquiries')->assertForbidden();
        $this->actingAs($u)->patch("/admin/sponsorship-inquiries/{$inquiry->id}", ['status' => 'closed'])->assertForbidden();
    }

    expect($inquiry->fresh()->status)->toBe('new');
});

it('lets super admins review inquiries too', function () {
    $this->actingAs(roleUser('super_admin'))->get('/admin/sponsorship-inquiries')->assertOk();
});
