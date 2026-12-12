<?php

// Router for `php -S` used by the network-group SSRF tests. Logs every hit to the file named in SSRF_TEST_LOG.
$log = getenv('SSRF_TEST_LOG');
if ($log) {
    file_put_contents($log, ($_SERVER['REQUEST_URI'] ?? '?')."\n", FILE_APPEND | LOCK_EX);
}
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

switch ($path) {
    case '/echo':
        header('Content-Type: text/html; charset=utf-8');
        echo json_encode([
            'host' => $_SERVER['HTTP_HOST'] ?? null,
            'cookie' => $_SERVER['HTTP_COOKIE'] ?? null,
            'authorization' => $_SERVER['HTTP_AUTHORIZATION'] ?? null,
            'ua' => $_SERVER['HTTP_USER_AGENT'] ?? null,
        ]);
        break;
    case '/big': // 6 MB, chunked (no Content-Length)
        header('Content-Type: text/html');
        for ($i = 0; $i < 24; $i++) {
            echo str_repeat('a', 256 * 1024);
            flush();
        }
        break;
    case '/gzip-bomb': // ~25 KB on the wire, 64 MB decoded
        header('Content-Type: text/html');
        header('Content-Encoding: gzip');
        echo gzencode(str_repeat('a', 64 * 1024 * 1024), 9);
        break;
    case '/redirect':
        header('Location: http://127.0.0.2:1/echo', true, 302);
        header('Set-Cookie: sid=secret; Path=/');
        break;
    case '/png':
        header('Content-Type: image/png');
        echo "\x89PNG";
        break;
    case '/slow':
        sleep(3);
        header('Content-Type: text/html');
        echo 'late';
        break;
    default:
        header('Content-Type: text/html');
        echo '<html>hello</html>';
}
