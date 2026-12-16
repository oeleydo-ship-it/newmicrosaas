<?php

use App\Domain\Submission\Models\Submission;
use App\Models\User;
use Illuminate\Http\UploadedFile;

it('rejects SVG and PHP executable uploads on submission asset endpoints', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->create([
        'user_id' => $user->id,
        'status' => 'ready',
    ]);

    $svg = UploadedFile::fake()->createWithContent('evil.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
    $php = UploadedFile::fake()->createWithContent('shell.php', '<?php system($_GET["c"]);');

    $this->actingAs($user)
        ->postJson("/submissions/{$submission->id}/assets/logo", ['file' => $svg])
        ->assertUnprocessable();

    $this->actingAs($user)
        ->postJson("/submissions/{$submission->id}/assets/logo", ['file' => $php])
        ->assertUnprocessable();
});
