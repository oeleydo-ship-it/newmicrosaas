<?php

/**
 * Architecture guard: outbound HTTP on behalf of user-supplied URLs must go through SafeFetcher.
 *
 * Scanned: app/, routes/, database/, bootstrap/, config/ (*.php) and resources/views (*.php, *.blade.php).
 * Not scanned: vendor/ (third-party clients such as Scout/Meilisearch live there and are configured with fixed hosts),
 *  tests/, storage/. Fully-qualified (\\copy) and namespace-relative calls are judged like plain ones;
 * `use function <url function> as alias` is flagged outright (an alias would hide later calls). Dynamic calls ($fn(...), call_user_func) cannot be detected statically; code review covers those.
 *
 * Two rule families, both evaluated on code with comments removed:
 *   1. SSRF_FORBIDDEN: constructs that are never acceptable outside the allow-list, whatever their arguments.
 *   2. SSRF_URL_CAPABLE_CALLS: functions/methods that fetch a URL when given one (file_get_contents, fopen, copy, ...).
 *      Allowed only when the first argument is made solely of string literals without a "scheme://" prefix,
 *      __DIR__/__FILE__ and path helpers called with literals (base_path('x')). Variable or computed arguments are flagged.
 *
 * ALLOW-LIST: repo-relative path => reason. Add trusted, fixed-destination API clients (Stripe, OpenAI, ...) here when they
 * are introduced, each with a reason why the destination is not user-controlled. Nothing outside app/Support/Security
 * may ever be allow-listed for user-supplied URLs.
 */
const SSRF_ALLOWLIST = [
    'app/Support/Security/CurlTransport.php' => 'the one place that opens sockets for user URLs, after SafeFetcher validation and with a pinned IP',
    'app/Infrastructure/CurlScreenshotServiceTransport.php' => 'client for the internal screenshot service only: base URL is fixed operator config (config/screenshots.php, validated in the constructor), path allow-list is [/capture, /render], no redirects, no env proxies, size-capped response; user URLs only travel in the JSON body, and the service applies its own SSRF controls (docs/SCREENSHOTS.md)',
    'app/Domain/Billing/Services/StripeClient.php' => 'Stripe REST client: the base URL is the constant https://api.stripe.com/v1/, paths are code literals (plus a rawurlencoded Stripe subscription id from our own database), never user-supplied URLs; 20 s timeout',
    'app/Infrastructure/BlogAiHttp.php' => 'AI providers of the blog automation; destinations are fixed hosts in config/blog.php, redirects are off, and no user or model URL is ever passed to it',
    'app/Http/Controllers/Auth/OAuthController.php' => 'Google and GitHub sign-in: every address is a constant (oauth2.googleapis.com, www.googleapis.com, github.com, api.github.com); the user only supplies the one-time code, in the request body',
    'app/Infrastructure/OpenAiSearchTranslator.php' => 'AI search: api.openai.com or the base URL a Super Admin configured; the visitor\'s text only travels in the JSON body',
    'app/Domain/Extraction/Screenshot/PublicFallbackScreenshotCapturer.php' => 'public screenshot services at constant hosts (apiflash, screenshotone, microlink, thum.io, wp.com); the user URL is only a parameter for them, after UrlNormalizer, DNS and IpGuard checks',
    'app/Domain/Indexing/Services/IndexNowClient.php' => 'IndexNow (Bing): the address is fixed operator config (config/indexing.php), redirects are off, 20 s timeout; the site\'s own page addresses only travel in the JSON body',
    'app/Domain/Indexing/Services/GoogleSearchConsole.php' => 'Google Search Console: hosts are constants (oauth2.googleapis.com, www.googleapis.com), the token address in a pasted key is ignored, redirects are off; the property and sitemap address are rawurlencoded path segments',
    'app/Infrastructure/OpenAiHttpClientFactory.php' => 'PSR-18 client with timeouts for the OpenAI SDK; destination is fixed by the SDK (api.openai.com), never user-supplied, and no user URL is ever passed to it',
];

const SSRF_SCAN_DIRS = ['app', 'routes', 'database', 'bootstrap', 'config', 'resources/views'];

/** Forbidden anywhere outside the allow-list, regardless of arguments. */
const SSRF_FORBIDDEN = [
    'curl_init' => '/\bcurl_init\s*\(/',
    'curl_exec' => '/\bcurl_exec\s*\(/',
    'curl_setopt' => '/\bcurl_setopt(?:_array)?\s*\(/',
    'curl_multi_*' => '/\bcurl_multi_[a-z_]+\s*\(/',
    'Http:: facade call' => '/\bHttp::/',
    'Http facade import' => '/use\s+Illuminate\\\\Support\\\\Facades\\\\Http\b/',
    'Illuminate Http client' => '/Illuminate\\\\Http\\\\Client\\\\/',
    'Facades\\Http reference' => '/Facades\\\\Http\b/',
    'new GuzzleHttp\\Client' => '/new\s+\\\\?GuzzleHttp\\\\Client\b/',
    'GuzzleHttp\\Client reference' => '/GuzzleHttp\\\\Client\b(?!Exception)/',
    'Symfony HttpClient' => '/Symfony\\\\Component\\\\HttpClient\\\\|\bHttpClient::create\b/',
    'stream_context_create' => '/\bstream_context_create\s*\(/',
    'raw sockets' => '/\b(?:fsockopen|pfsockopen|stream_socket_client)\s*\(/',
    'SoapClient' => '/\bnew\s+\\\\?SoapClient\b/',
];

/** Plain function calls that accept URLs. */
const SSRF_URL_FUNCTIONS = ['file_get_contents', 'fopen', 'copy', 'get_headers', 'getimagesize', 'simplexml_load_file', 'file', 'readfile', 'parse_ini_file', 'md5_file', 'sha1_file'];

/** Method calls that accept URLs, flagged only in files that mention one of the listed classes. */
const SSRF_URL_METHODS = ['loadHTMLFile' => ['DOMDocument'], 'load' => ['DOMDocument', 'XMLReader'], 'open' => ['XMLReader']];

/** HttpTransport may only be referenced by these files (everything else must go through SafeFetcher). */
const SSRF_HTTP_TRANSPORT_USERS = [
    'app/Support/Security/HttpTransport.php',
    'app/Support/Security/SafeFetcher.php',
    'app/Support/Security/CurlTransport.php',   // implements it
    'app/Providers/AppServiceProvider.php',     // container binding
];

const SSRF_PATH_HELPERS = ['base_path', 'storage_path', 'resource_path', 'public_path', 'database_path', 'app_path', 'config_path'];

function ssrfStripComments(string $php): string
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

/** @return list<string> */
function ssrfFiles(string $root): array
{
    $files = [];
    foreach (SSRF_SCAN_DIRS as $dir) {
        if (! is_dir("{$root}/{$dir}")) {
            continue;
        }
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$root}/{$dir}", FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if (str_ends_with($file->getFilename(), '.php')) {
                $files[] = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
            }
        }
    }
    sort($files);

    return $files;
}

/**
 * Tokens of the first argument of the call whose "(" is at $open, or null when it cannot be parsed.
 *
 * @param  list<array|string>  $tokens
 */
function ssrfFirstArgumentIsSafeLiteral(array $tokens, int $open): bool
{
    $depth = 0;
    $helperDepth = null;
    $sawAny = false;
    $n = count($tokens);
    for ($i = $open + 1; $i < $n; $i++) {
        $t = $tokens[$i];
        $id = is_array($t) ? $t[0] : null;
        $text = is_array($t) ? $t[1] : $t;
        if ($id === T_WHITESPACE) {
            continue;
        }
        if ($depth === 0 && ($text === ',' || $text === ')')) {
            return $sawAny;
        }
        $sawAny = true;
        if ($id === T_CONSTANT_ENCAPSED_STRING) {
            // Any "scheme://" literal (http, ftp, php, data, phar, glob...) is not a local path.
            if (preg_match('/^[\'"]\s*[A-Za-z][A-Za-z0-9+.\-]*:\/\//', $text)) {
                return false;
            }

            continue;
        }
        if ($id === T_DIR || $id === T_FILE || $text === '.') {
            continue;
        }
        if ($id === T_STRING && in_array($text, SSRF_PATH_HELPERS, true)) {
            continue;
        }
        if ($text === '(') {
            // only allowed directly after a path helper
            $prev = $i - 1;
            while ($prev > 0 && is_array($tokens[$prev]) && $tokens[$prev][0] === T_WHITESPACE) {
                $prev--;
            }
            if (! (is_array($tokens[$prev]) && in_array($tokens[$prev][1], SSRF_PATH_HELPERS, true))) {
                return false;
            }
            $depth++;

            continue;
        }
        if ($text === ')') {
            $depth--;

            continue;
        }

        return false; // variable, constant, concatenated call, array, ...
    }

    return false;
}

/** @return list<string> */
function ssrfScanCode(string $code, string $rel): array
{
    $violations = [];
    $stripped = ssrfStripComments($code);

    foreach (SSRF_FORBIDDEN as $label => $re) {
        if (preg_match($re, $stripped)) {
            $violations[] = "{$rel}: {$label}";
        }
    }

    if (str_ends_with($rel, '.blade.php')) {
        // Blade expressions ({{ }}, @php) are not PHP tokens; views must not fetch anything at all.
        foreach (SSRF_URL_FUNCTIONS as $fn) {
            if (preg_match('/(?<![>:\\w$])'.$fn.'\s*\(/', $stripped)) {
                $violations[] = "{$rel}: {$fn}() in a Blade view";
            }
        }
    }

    // Aliasing a URL-capable function hides later calls from the scan, so the import itself is flagged outright.
    if (preg_match('/\buse\s+function\s+[^;]*\\b(?:'.implode('|', SSRF_URL_FUNCTIONS).')\\b/i', $stripped)) {
        $violations[] = "{$rel}: use function <url-capable function> (aliasing is not allowed)";
    }

    $tokens = token_get_all($stripped);
    $n = count($tokens);
    for ($i = 0; $i < $n; $i++) {
        // PHP 8 tokenizes \\file_get_contents as T_NAME_FULLY_QUALIFIED and namespace\\x as T_NAME_RELATIVE: judge them by
        // their last segment exactly like a plain T_STRING.
        if (! is_array($tokens[$i]) || ! in_array($tokens[$i][0], [T_STRING, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE, T_NAME_QUALIFIED], true)) {
            continue;
        }
        $name = $tokens[$i][1];
        if ($tokens[$i][0] !== T_STRING) {
            $name = substr($name, (int) strrpos($name, '\\') + 1);
        }
        $prev = $i - 1;
        while ($prev >= 0 && is_array($tokens[$prev]) && $tokens[$prev][0] === T_WHITESPACE) {
            $prev--;
        }
        $next = $i + 1;
        while ($next < $n && is_array($tokens[$next]) && $tokens[$next][0] === T_WHITESPACE) {
            $next++;
        }
        if (($tokens[$next] ?? null) !== '(') {
            continue;
        }
        $prevText = $prev >= 0 ? (is_array($tokens[$prev]) ? $tokens[$prev][1] : $tokens[$prev]) : '';
        $prevId = $prev >= 0 && is_array($tokens[$prev]) ? $tokens[$prev][0] : null;
        $isMethod = in_array($prevText, ['->', '?->', '::'], true);

        if (! $isMethod && $prevId !== T_FUNCTION && $prevId !== T_NEW && in_array(strtolower($name), SSRF_URL_FUNCTIONS, true)) {
            if (! ssrfFirstArgumentIsSafeLiteral($tokens, $next)) {
                $violations[] = "{$rel}: {$name}() with a non-literal or URL argument";
            }
        }
        if ($isMethod && isset(SSRF_URL_METHODS[$name])) {
            foreach (SSRF_URL_METHODS[$name] as $class) {
                if (str_contains($stripped, $class)) {
                    if (! ssrfFirstArgumentIsSafeLiteral($tokens, $next)) {
                        $violations[] = "{$rel}: ->{$name}() ({$class}) with a non-literal or URL argument";
                    }
                    break;
                }
            }
        }
    }

    return $violations;
}

/** @return list<string> */
function ssrfScan(string $root, array $allow): array
{
    $violations = [];
    foreach (ssrfFiles($root) as $rel) {
        if (array_key_exists($rel, $allow)) {
            continue;
        }
        $violations = array_merge($violations, ssrfScanCode(file_get_contents("{$root}/{$rel}"), $rel));
    }

    return $violations;
}

/** @return list<string> files that reference HttpTransport but are not entitled to */
function ssrfHttpTransportUsers(string $root): array
{
    $bad = [];
    foreach (ssrfFiles($root) as $rel) {
        if (in_array($rel, SSRF_HTTP_TRANSPORT_USERS, true)) {
            continue;
        }
        if (preg_match('/\bHttpTransport\b/', ssrfStripComments(file_get_contents("{$root}/{$rel}")))) {
            $bad[] = $rel;
        }
    }

    return $bad;
}

it('no_direct_http_calls_outside_safe_fetcher', function () {
    expect(ssrfScan(dirname(__DIR__, 3), SSRF_ALLOWLIST))->toBe([]);
});

it('only SafeFetcher (and its binding) resolves HttpTransport', function () {
    expect(ssrfHttpTransportUsers(dirname(__DIR__, 3)))->toBe([]);
});

it('the HttpTransport rule detects an offender', function () {
    $dir = sys_get_temp_dir().'/ssrf-ht-'.bin2hex(random_bytes(4));
    mkdir($dir.'/app', 0777, true);
    file_put_contents($dir.'/app/Rogue.php', "<?php\nclass Rogue { function f(\\App\\Support\\Security\\HttpTransport \$t) {} }");
    try {
        expect(ssrfHttpTransportUsers($dir))->toBe(['app/Rogue.php']);
    } finally {
        unlink($dir.'/app/Rogue.php');
        rmdir($dir.'/app');
        rmdir($dir);
    }
});

it('scans every configured directory', function () {
    $root = dirname(__DIR__, 3);
    $files = ssrfFiles($root);
    foreach (['app/', 'routes/', 'database/', 'bootstrap/', 'config/'] as $prefix) {
        expect(count(array_filter($files, fn ($f) => str_starts_with($f, $prefix))))->toBeGreaterThan(0, "{$prefix} not scanned");
    }
    expect($files)->toContain('app/Support/Security/CurlTransport.php');
});

function ssrfScanTemp(string $relPath, string $code, array $allow = []): array
{
    $dir = sys_get_temp_dir().'/ssrf-arch-'.bin2hex(random_bytes(4));
    $full = "{$dir}/{$relPath}";
    mkdir(dirname($full), 0777, true);
    file_put_contents($full, $code);
    try {
        return ssrfScan($dir, $allow);
    } finally {
        unlink($full);
        $d = dirname($full);
        while ($d !== $dir) {
            rmdir($d);
            $d = dirname($d);
        }
        rmdir($dir);
    }
}

it('fires on each forbidden construct (and honours the allow-list)', function (string $code) {
    expect(ssrfScanTemp('app/Bad.php', "<?php\n".$code))->not->toBe([]);
    expect(ssrfScanTemp('app/Bad.php', "<?php\n".$code, ['app/Bad.php' => 'test']))->toBe([]);
})->with([
    'curl_init' => '$h = curl_init($u);',
    'curl_exec' => 'curl_exec($h);',
    'curl_setopt' => 'curl_setopt($h, 1, 2);',
    'curl_setopt_array' => 'curl_setopt_array($h, []);',
    'curl_multi_init' => '$m = curl_multi_init();',
    'curl_multi_exec' => 'curl_multi_exec($m, $r);',
    'Http facade call' => 'Http::get("x");',
    'Http facade import' => 'use Illuminate\Support\Facades\Http;',
    'Illuminate Http Client' => 'use Illuminate\Http\Client\PendingRequest;',
    'new Guzzle Client' => '$c = new \GuzzleHttp\Client();',
    'Guzzle Client import' => 'use GuzzleHttp\Client;',
    'Symfony HttpClient' => 'use Symfony\Component\HttpClient\HttpClient;',
    'stream_context_create' => '$c = stream_context_create([]);',
    'fsockopen' => '$s = fsockopen("x", 80);',
    'stream_socket_client' => '$s = stream_socket_client("tcp://x:80");',
    'SoapClient' => '$s = new SoapClient($wsdl);',
    'FQ file_get_contents' => '\\file_get_contents($u);',
    'FQ fopen' => "\\fopen(\$u, 'r');",
    'FQ copy' => '\\copy($u, $d);',
    'FQ get_headers' => '\\get_headers($u);',
    'FQ getimagesize' => '\\getimagesize($u);',
    'FQ simplexml_load_file' => '\\simplexml_load_file($u);',
    'namespace-relative file_get_contents' => 'namespace\\file_get_contents($u);',
    'use function alias' => 'use function file_get_contents as g; g($u);',
    'use function FQ alias' => 'use function \\copy as c;',
    'file_get_contents(url literal)' => 'file_get_contents("http://x");',
    'file_get_contents(https literal)' => "file_get_contents('https://x/y');",
    'file_get_contents(variable)' => 'file_get_contents($url);',
    'file_get_contents(concat)' => 'file_get_contents("/tmp/".$name);',
    'file_get_contents(function)' => 'file_get_contents(storage_path($x));',
    'fopen(url)' => "fopen('https://x', 'r');",
    'fopen(variable)' => "fopen(\$u, 'r');",
    'copy(variable)' => 'copy($src, "/tmp/x");',
    'copy(ftp literal)' => 'copy("ftp://x/y", "/tmp/x");',
    'get_headers' => 'get_headers($url);',
    'getimagesize' => 'getimagesize($u);',
    'simplexml_load_file' => 'simplexml_load_file($u);',
    'readfile' => 'readfile($u);',
    'DOMDocument->load' => '$d = new DOMDocument; $d->load($u);',
    'DOMDocument->loadHTMLFile' => '$d = new DOMDocument; $d->loadHTMLFile($u);',
    'XMLReader->open' => '$r = new XMLReader; $r->open($u);',
    'php://filter wrapper' => 'file_get_contents("php://filter/resource=http://x");',
]);

it('allows file functions with plain literal local paths and path helpers', function (string $code) {
    expect(ssrfScanTemp('app/Ok.php', "<?php\n".$code))->toBe([]);
})->with([
    'literal path' => 'file_get_contents("/etc/hostname");',
    'relative literal' => "fopen('data.csv', 'r');",
    '__DIR__ concat' => "file_get_contents(__DIR__.'/x.json');",
    'base_path helper' => "file_get_contents(base_path('composer.json'));",
    'storage_path helper' => "copy(storage_path('a'), storage_path('b'));",
    'FQ with literal local path' => "\\file_get_contents(__DIR__.'/x');",
    'method named copy is not the function' => '$this->copy($x);',
    'function definition' => 'function copy($x) {}',
]);

it('also scans routes, database, bootstrap, config and blade views', function (string $path) {
    expect(ssrfScanTemp($path, "<?php\n\$x = file_get_contents(\$u);"))->not->toBe([]);
})->with(['routes/web.php', 'database/seeders/X.php', 'bootstrap/app.php', 'config/x.php', 'resources/views/x.blade.php', 'resources/views/a/b.php']);

it('ignores mentions inside comments', function () {
    expect(ssrfScanTemp('app/C.php', "<?php\n// Http::get() curl_init( file_get_contents(\$u)\n/* curl_exec( */ \$x = 1;"))->toBe([]);
});

it('the allow-list only names files that exist', function () {
    foreach (array_keys(SSRF_ALLOWLIST) as $path) {
        expect(file_exists(dirname(__DIR__, 3).'/'.$path))->toBeTrue("{$path} is allow-listed but missing");
    }
});
