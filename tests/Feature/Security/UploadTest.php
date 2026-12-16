<?php

use App\Domain\Extraction\Models\ExtractionResult;
use App\Domain\Submission\Models\Submission;
use App\Domain\Submission\Services\SubmissionAssets;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

it('rejects PHP/XXE uploads and sanitizes SVG uploads on submission asset endpoints', function () {
    Storage::fake('local');
    config()->set('screenshots.disk', 'local');

    $user = User::factory()->create();
    $submission = Submission::factory()->create([
        'user_id' => $user->id,
        'status' => 'ready',
    ]);

    $svg = UploadedFile::fake()->createWithContent(
        'logo.svg',
        '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><script>alert(1)</script><rect width="16" height="16"/></svg>'
    );
    $xxeSvg = UploadedFile::fake()->createWithContent(
        'xxe.svg',
        '<!DOCTYPE svg [<!ENTITY xxe SYSTEM "file:///etc/passwd">]><svg xmlns="http://www.w3.org/2000/svg"><text>&xxe;</text></svg>'
    );
    $php = UploadedFile::fake()->createWithContent('shell.php', '<?php system($_GET["c"]);');

    $this->actingAs($user)
        ->postJson("/submissions/{$submission->id}/assets/logo", ['file' => $svg])
        ->assertOk()
        ->assertJsonPath('message', 'Logo updated.');

    $result = ExtractionResult::query()->where('submission_id', $submission->id)->first();
    $entry = SubmissionAssets::slot($result, 'logo');
    expect($entry)->not->toBeNull();
    expect($entry['mime'])->toBe('image/svg+xml');
    $stored = Storage::disk('local')->get($entry['path']);
    expect($stored)->toContain('<svg');
    expect($stored)->not->toContain('<script');
    expect($stored)->not->toContain('onload');
    expect($stored)->not->toContain('alert(1)');

    $stream = $this->actingAs($user)->get("/submissions/{$submission->id}/assets/logo");
    $stream->assertOk();
    expect($stream->headers->get('Content-Type'))->toContain('image/svg+xml');
    expect($stream->headers->get('Content-Security-Policy'))->toContain('sandbox');

    $this->actingAs($user)
        ->postJson("/submissions/{$submission->id}/assets/logo", ['file' => $xxeSvg])
        ->assertUnprocessable();

    $this->actingAs($user)
        ->postJson("/submissions/{$submission->id}/assets/logo", ['file' => $php])
        ->assertUnprocessable();
});
