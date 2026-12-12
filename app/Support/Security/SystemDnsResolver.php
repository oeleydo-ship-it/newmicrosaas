<?php

namespace App\Support\Security;

/**
 * Production resolver: A + AAAA through the system resolver, with a HARD wall-clock bound.
 *
 * dns_get_record()/gethostbynamel() have no timeout parameter and PHP cannot interrupt them (pcntl_alarm does not exist
 * under FPM and does not reliably interrupt libc resolver calls; setting RES_OPTIONS via putenv is not honoured after
 * process start). So the lookup runs in a short-lived child PHP CLI process (`php -n`, host passed as a single argv
 * element, no shell) and the parent polls its stdout against a deadline; on expiry the child is killed and
 * FetchFailedException('timeout') is thrown. Elapsed time in the parent is therefore <= $timeout plus a few ms,
 * whatever the nameserver does, and the child's resolver retries and the gethostbynamel fallback are all inside the cap.
 * The child uses the same system resolver config (/etc/hosts, resolv.conf) as in-process calls would.
 * If no PHP CLI binary can be found the lookup fails closed (dns_failed); it never falls back to an unbounded lookup.
 */
class SystemDnsResolver implements DnsResolver
{
    private const CHILD_CODE = <<<'PHP'
$h = $argv[1] ?? '';
$ips = [];
$r = @dns_get_record($h, DNS_A | DNS_AAAA);
if (is_array($r)) {
    foreach ($r as $x) {
        if (isset($x['ip'])) { $ips[] = $x['ip']; } elseif (isset($x['ipv6'])) { $ips[] = $x['ipv6']; }
    }
}
if (!$ips) {
    $v4 = @gethostbynamel($h);
    if (is_array($v4)) { $ips = $v4; }
}
echo json_encode(array_values(array_unique($ips)));
PHP;

    /** @param list<string>|null $command argv prefix for the child (tests override it); the host is appended */
    public function __construct(private readonly ?array $command = null) {}

    public function resolve(string $host, float $timeout = 2.0): array
    {
        if ($host === '' || $host[0] === '-' || ! preg_match('/^[A-Za-z0-9.\-]+$/D', $host)) {
            return [];
        }
        $argv = $this->command ?? $this->defaultCommand();
        if ($argv === null) {
            throw new FetchFailedException('DNS resolution unavailable.', 'dns_failed');
        }
        $argv[] = $host;

        $proc = @proc_open($argv, [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
        if (! is_resource($proc)) {
            throw new FetchFailedException('DNS resolution unavailable.', 'dns_failed');
        }
        stream_set_blocking($pipes[1], false);
        $deadline = microtime(true) + max(0.05, $timeout);
        $out = '';
        $finished = false;
        while (microtime(true) < $deadline) {
            $left = $deadline - microtime(true);
            $read = [$pipes[1]];
            $write = $except = null;
            if (@stream_select($read, $write, $except, 0, (int) min(100_000, max(1000, $left * 1_000_000))) > 0) {
                $chunk = fread($pipes[1], 65536);
                if ($chunk === '' || $chunk === false) {
                    if (feof($pipes[1])) {
                        $finished = true;
                        break;
                    }
                } else {
                    $out .= $chunk;
                    if (strlen($out) > 65536) {
                        break;
                    }
                }
            }
        }
        fclose($pipes[1]);
        if (! $finished) {
            proc_terminate($proc, 9);
            proc_close($proc);

            throw new FetchFailedException('DNS lookup timed out.', 'timeout');
        }
        proc_close($proc);

        $ips = json_decode($out, true);

        return is_array($ips) ? array_values(array_filter($ips, 'is_string')) : [];
    }

    /** @return list<string>|null */
    private function defaultCommand(): ?array
    {
        $candidates = [PHP_BINDIR.'/php', PHP_BINARY];
        foreach ($candidates as $bin) {
            // PHP_BINARY is php-fpm under FPM; only accept a CLI-looking binary.
            if ($bin !== '' && is_executable($bin) && ! str_contains(basename($bin), 'fpm') && ! str_contains(basename($bin), 'cgi')) {
                return [$bin, '-n', '-r', self::CHILD_CODE];
            }
        }

        return null;
    }
}
