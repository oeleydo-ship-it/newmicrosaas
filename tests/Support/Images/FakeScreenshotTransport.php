<?php

namespace Tests\Support\Images;

use App\Domain\Extraction\Screenshot\ScreenshotServiceResponse;
use App\Domain\Extraction\Screenshot\ScreenshotServiceTransport;
use App\Domain\Extraction\Screenshot\ScreenshotServiceUnavailable;

class FakeScreenshotTransport implements ScreenshotServiceTransport
{
    /** @var list<array{path: string, json: array, headers: array, timeout: int}> */
    public array $calls = [];

    public function __construct(public ScreenshotServiceResponse|\Throwable $reply) {}

    public function post(string $path, array $json, array $headers, int $timeoutSeconds): ScreenshotServiceResponse
    {
        $this->calls[] = ['path' => $path, 'json' => $json, 'headers' => $headers, 'timeout' => $timeoutSeconds];
        if ($this->reply instanceof \Throwable) {
            throw $this->reply;
        }

        return $this->reply;
    }

    public static function ok(array $shots, array $errors = []): self
    {
        $screens = [];
        foreach ($shots as $viewport => $bytes) {
            $info = getimagesizefromstring($bytes);
            $screens[$viewport] = ['mime' => 'image/png', 'width' => $info[0], 'height' => $info[1], 'data' => base64_encode($bytes)];
        }

        return new self(new ScreenshotServiceResponse(200, ['request_id' => 'x', 'screenshots' => $screens, 'errors' => $errors]));
    }

    public static function status(int $status, array $body = []): self
    {
        return new self(new ScreenshotServiceResponse($status, $body));
    }

    public static function down(string $reason = 'unavailable'): self
    {
        return new self(new ScreenshotServiceUnavailable($reason));
    }
}
