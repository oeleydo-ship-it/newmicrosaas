<?php

namespace App\Domain\Indexing\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** IndexNow (Bing and the other engines that take part; Google does not). https://www.bing.com/indexnow/getstarted */
class IndexNowClient
{
    public function __construct(private readonly IndexingSettings $settings) {}

    /**
     * @param  list<string>  $urls
     * @return int the HTTP status: 200, or 202 while the key file is still being checked
     *
     * @throws SubmissionFailed
     */
    public function submit(array $urls): int
    {
        $key = (string) $this->settings->indexNowKey();
        try {
            $response = Http::timeout(20)->connectTimeout(5)->withoutRedirecting()->asJson()->post((string) config('indexing.indexnow.endpoint'), [
                'host' => IndexingSettings::host(),
                'key' => $key,
                'keyLocation' => IndexingSettings::absolute("/{$key}.txt"),
                'urlList' => $urls,
            ]);
        } catch (ConnectionException) {
            throw new SubmissionFailed('Bing (IndexNow) could not be reached.', temporary: true);
        }

        if (in_array($response->status(), [200, 202], true)) {
            return $response->status();
        }

        throw SubmissionFailed::answer($response->status(), $response->header('Retry-After'), match ($response->status()) {
            400 => 'Bing did not understand the request (400).',
            403 => 'Bing could not confirm the key (403). Open the key file: it must show the key and must not be blocked by a firewall or the web server.',
            422 => 'Bing says the pages do not belong to '.IndexingSettings::host().' or the key does not fit (422). Check APP_URL.',
            429 => 'Too many requests to Bing (429).',
            default => "Bing answered with an error ({$response->status()}).",
        });
    }
}
