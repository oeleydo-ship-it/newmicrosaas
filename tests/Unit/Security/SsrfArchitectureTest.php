<?php

/**
 * Architecture guard: outbound HTTP on behalf of user-supplied URLs must go through SafeFetcher.
 * Only the cURL transport inside app/Support/Security and the explicit allow-list below may touch raw HTTP APIs.
 *
 * ALLOW-LIST (repo-relative paths, or directory prefixes ending in "/"). Add trusted, fixed-destination API
 * clients here (e.g. Stripe, OpenAI, Meilisearch wrappers) when they are introduced, each with a comment on why
 * its destination is not user-controlled.
 */
const SSRF_ALLOWLIST = [
    'app/Support/Security/CurlTransport.php', // the one place that opens sockets for user URLs (after SafeFetcher validation)
];

/** Forbidden constructs, matched against code with comments removed. */
const SSRF_FORBIDDEN = [
    'Http:: facade call' => '/\bHttp::/',
    'Http facade import' => '/use\s+Illuminate\\\\Support\\\\Facades\\\\Http\b/',
    'curl_init' => '/\bcurl_(?:multi_)?init\s*\(/',
    'new GuzzleHttp\\Client' => '/new\s+\\\\?GuzzleHttp\\\\Client\b/',
    'Guzzle Client import' => '/use\s+GuzzleHttp\\\\Client\s*(?:;|as\b)/',
    'file_get_contents(http' => '/file_get_contents\s*\(\s*[\'"]https?:/i',
    'fopen(http' => '/fopen\s*\(\s*[\'"]https?:/i',
    'raw sockets' => '/\b(?:fsockopen|pfsockopen|stream_socket_client)\s*\(/',
    'Illuminate Http client' => '/Illuminate\\\\Http\\\\Client\\\\/',
];

function ssrfCodeWithoutComments(string $php): string
{
    $out = '';
    foreach (token_get_all($php) as $t) {
        if (is_array($t)) {
            if ($t[0] === T_COMMENT || $t[0] === T_DOC_COMMENT) {
                $out .= str_repeat("\n", substr_count($t[1], "\n"));

                continue;
            }
            $out .= $t[1];
        } else {
            $out .= $t;
        }
    }

    return $out;
}

/** @return list<string> "path: construct" violations */
function ssrfScan(string $root, array $allow): array
{
    $violations = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/app', FilesystemIterator::SKIP_DOTS));
    foreach ($it as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }
        $rel = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
        foreach ($allow as $a) {
            if ($rel === $a || (str_ends_with($a, '/') && str_starts_with($rel, $a))) {
                continue 2;
            }
        }
        $code = ssrfCodeWithoutComments(file_get_contents($file->getPathname()));
        foreach (SSRF_FORBIDDEN as $label => $re) {
            if (preg_match($re, $code)) {
                $violations[] = "{$rel}: {$label}";
            }
        }
    }

    return $violations;
}

it('no_direct_http_calls_outside_safe_fetcher', function () {
    expect(ssrfScan(dirname(__DIR__, 3), SSRF_ALLOWLIST))->toBe([]);
});

it('the architecture scanner actually detects each forbidden construct', function (string $code) {
    $dir = sys_get_temp_dir().'/ssrf-arch-'.bin2hex(random_bytes(4));
    mkdir($dir.'/app', 0777, true);
    file_put_contents($dir.'/app/Bad.php', "<?php\n".$code);
    try {
        expect(ssrfScan($dir, []))->not->toBe([]);
        expect(ssrfScan($dir, ['app/Bad.php']))->toBe([]); // allow-list works
    } finally {
        unlink($dir.'/app/Bad.php');
        rmdir($dir.'/app');
        rmdir($dir);
    }
})->with([
    'Http::get("x");',
    'use Illuminate\Support\Facades\Http;',
    '$h = curl_init($u);',
    '$c = new \GuzzleHttp\Client();',
    'use GuzzleHttp\Client;',
    'file_get_contents("http://x");',
    "fopen('https://x', 'r');",
    '$s = stream_socket_client("tcp://x:80");',
]);

it('the architecture scanner ignores mentions inside comments', function () {
    expect(ssrfCodeWithoutComments("<?php\n// Http::get()\n/* curl_init( */ \$x = 1;"))
        ->not->toContain('curl_init')->not->toContain('Http::');
});
