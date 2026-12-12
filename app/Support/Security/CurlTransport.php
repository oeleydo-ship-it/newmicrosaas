<?php

namespace App\Support\Security;

use Psr\Log\LoggerInterface;

/**
 * Production HttpTransport: one cURL request, connection pinned to a pre-validated IP.
 *
 * This is the only file under app/ allowed to call curl_init (enforced by SsrfArchitectureTest).
 *
 *  - CURLOPT_RESOLVE "host:port:ip" makes cURL connect to $pinnedIp without consulting DNS, while the URL keeps the
 *    original hostname, so the Host header, TLS SNI and certificate verification all use the hostname.
 *  - Redirects are never followed by cURL (FOLLOWLOCATION off, MAXREDIRS 0, REDIR_PROTOCOLS restricted).
 *  - Environment proxies are disabled: a proxy would resolve the hostname itself and defeat the pin.
 *  - Cookies: no cookie engine is enabled (no COOKIEFILE/COOKIEJAR) and no Cookie/Authorization header is ever added;
 *    NETRC is off.
 *  - CURLOPT_ENCODING '' lets cURL decode gzip/deflate/br/zstd, and the write callback sees DECODED bytes, so the size
 *    cap in SafeFetcher bounds decompression bombs, not just wire size.
 */
class CurlTransport implements HttpTransport
{
    public function __construct(private readonly ?LoggerInterface $logger = null) {}

    public function send(TransportRequest $request, callable $onHeaders, callable $onChunk): TransportResult
    {
        $status = 0;
        $headers = [];
        $headersDone = false;
        $aborted = false;
        $callbackError = null;

        $ch = curl_init();
        $httpProtocols = defined('CURLOPT_PROTOCOLS_STR')
            ? [CURLOPT_PROTOCOLS_STR => 'http,https', CURLOPT_REDIR_PROTOCOLS_STR => 'http,https']
            : [CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS, CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS];

        $headerLines = [];
        foreach ($request->headers as $name => $value) {
            $headerLines[] = $name.': '.preg_replace('/[\r\n\x00]/', '', $value);
        }
        $headerLines[] = 'Expect:';

        curl_setopt_array($ch, $httpProtocols + [
            CURLOPT_URL => $request->url,
            CURLOPT_RESOLVE => [$request->host.':'.$request->port.':'.$request->pinnedIp],
            CURLOPT_IPRESOLVE => str_contains($request->pinnedIp, ':') ? CURL_IPRESOLVE_V6 : CURL_IPRESOLVE_V4,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_MAXREDIRS => 0,
            CURLOPT_AUTOREFERER => false,
            CURLOPT_UNRESTRICTED_AUTH => false,
            CURLOPT_PROXY => '',
            CURLOPT_NOPROXY => '*',
            CURLOPT_HTTPPROXYTUNNEL => false,
            CURLOPT_TIMEOUT_MS => $request->timeoutMs,
            CURLOPT_CONNECTTIMEOUT_MS => $request->connectTimeoutMs,
            CURLOPT_NOSIGNAL => true,
            CURLOPT_FRESH_CONNECT => true,
            CURLOPT_FORBID_REUSE => true,
            CURLOPT_DNS_CACHE_TIMEOUT => 0,
            CURLOPT_HTTPHEADER => $headerLines,
            CURLOPT_ENCODING => '',
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_SSLVERSION => CURL_SSLVERSION_TLSv1_2,
            CURLOPT_HTTPGET => true,
            CURLOPT_HEADERFUNCTION => function ($ch, string $line) use (&$status, &$headers, &$headersDone, &$aborted, &$callbackError, $onHeaders): int {
                $len = strlen($line);
                if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
                    $status = (int) $m[1];
                    $headers = [];
                    $headersDone = false;

                    return $len;
                }
                if (trim($line) === '') {
                    // End of a header block. Ignore interim 1xx blocks; the final block is >= 200.
                    if ($status >= 200 && ! $headersDone) {
                        $headersDone = true;
                        try {
                            if ($onHeaders($status, $headers) === false) {
                                $aborted = true;

                                return 0; // abort: caller does not want the body
                            }
                        } catch (\Throwable $e) {
                            $callbackError = $e;
                            $aborted = true;

                            return 0;
                        }
                    }

                    return $len;
                }
                if (($colon = strpos($line, ':')) !== false && $line[0] !== ' ' && $line[0] !== "\t") {
                    $headers[strtolower(trim(substr($line, 0, $colon)))] = trim(substr($line, $colon + 1));
                }

                return $len;
            },
            CURLOPT_WRITEFUNCTION => function ($ch, string $data) use (&$aborted, &$callbackError, $onChunk): int {
                try {
                    if ($onChunk($data) === false) {
                        $aborted = true;

                        return 0;
                    }
                } catch (\Throwable $e) {
                    $callbackError = $e;
                    $aborted = true;

                    return 0;
                }

                return strlen($data);
            },
        ]);

        curl_exec($ch);
        $errno = curl_errno($ch);
        $primaryIp = curl_getinfo($ch, CURLINFO_PRIMARY_IP) ?: null;
        $error = curl_error($ch);
        unset($ch);

        if ($callbackError !== null) {
            throw $callbackError;
        }
        if ($errno !== 0 && ! ($aborted && $errno === CURLE_WRITE_ERROR)) {
            // Messages deliberately omit the URL and the raw curl_error().
            throw match ($errno) {
                CURLE_OPERATION_TIMEOUTED => new FetchFailedException('Request timed out.', 'timeout'),
                CURLE_COULDNT_CONNECT => new FetchFailedException('Connection failed.', 'connect_failed'),
                default => $this->genericFailure($errno, $error, $request->host),
            };
        }
        if ($status < 200 && ! $aborted) {
            throw new FetchFailedException('No valid HTTP response.', 'transport_error');
        }

        return new TransportResult($status, $headers, $primaryIp);
    }

    private function genericFailure(int $errno, string $error, string $host): FetchFailedException
    {
        // The raw curl_error() text can echo URLs/hostnames; keep it in logs only.
        $this->logger?->warning('Outbound transport error', ['curl_errno' => $errno, 'curl_error' => $error, 'host' => $host]);

        return new FetchFailedException("Transport error (curl {$errno}).", 'transport_error');
    }
}
