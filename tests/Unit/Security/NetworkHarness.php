<?php

namespace Tests\Unit\Security;

/** Starts PHP's built-in web server on a random loopback port for the network-group tests. */
final class NetworkHarness
{
    /** @var resource|null */
    private static $proc = null;

    public static int $port = 0;

    public static string $log = '';

    public static function start(): void
    {
        if (self::$proc !== null) {
            return;
        }
        $probe = stream_socket_server('tcp://127.0.0.1:0', $errno, $err);
        $name = stream_socket_get_name($probe, false);
        self::$port = (int) substr($name, strrpos($name, ':') + 1);
        fclose($probe);

        self::$log = tempnam(sys_get_temp_dir(), 'ssrf-hits');
        $cmd = [PHP_BINARY, '-S', '127.0.0.1:'.self::$port, dirname(__DIR__, 2).'/Support/Ssrf/router.php'];
        self::$proc = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, null, ['SSRF_TEST_LOG' => self::$log, 'PHP_CLI_SERVER_WORKERS' => '4'] + getenv());

        for ($i = 0; $i < 50; $i++) {
            $c = @stream_socket_client('tcp://127.0.0.1:'.self::$port, $e, $s, 0.2);
            if ($c) {
                fclose($c);
                file_put_contents(self::$log, ''); // forget the readiness probe

                return;
            }
            usleep(100_000);
        }
        throw new \RuntimeException('test web server did not start');
    }

    public static function stop(): void
    {
        if (self::$proc !== null) {
            $status = proc_get_status(self::$proc);
            if ($status['running']) {
                proc_terminate(self::$proc);
            }
            proc_close(self::$proc);
            self::$proc = null;
        }
        if (self::$log !== '') {
            @unlink(self::$log);
        }
    }

    /** @return list<string> request URIs the server has seen */
    public static function hits(): array
    {
        return array_values(array_filter(explode("\n", (string) file_get_contents(self::$log))));
    }
}
