<?php

use App\Support\Security\FetchFailedException;
use App\Support\Security\SystemDnsResolver;

it('resolves through the child process (localhost via /etc/hosts)', function () {
    $ips = (new SystemDnsResolver)->resolve('localhost', 3.0);
    expect($ips)->not->toBe([])->and(array_intersect($ips, ['127.0.0.1', '::1']))->not->toBe([]);
});

it('kills a hung lookup and throws timeout within the budget', function () {
    $resolver = new SystemDnsResolver([PHP_BINARY, '-n', '-r', 'sleep(30);']);
    $start = microtime(true);
    try {
        $resolver->resolve('example.com', 0.5);
        $this->fail('expected timeout');
    } catch (FetchFailedException $e) {
        expect($e->reason)->toBe('timeout');
    }
    expect(microtime(true) - $start)->toBeLessThan(2.0);
});

it('rejects hosts that could be parsed as options or contain odd characters without spawning anything', function (string $host) {
    $resolver = new SystemDnsResolver([PHP_BINARY, '-n', '-r', 'file_put_contents("/tmp/should-not-run", "x");']);
    expect($resolver->resolve($host))->toBe([]);
    expect(file_exists('/tmp/should-not-run'))->toBeFalse();
})->with(['-oProxyCommand=x', '', 'a b', "a\nb", 'a;b', 'a$(x).com']);

it('fails closed with dns_failed when the child cannot be executed', function () {
    $resolver = new SystemDnsResolver(['/nonexistent/php-binary', '-n']);
    try {
        $resolver->resolve('example.com', 1.0);
        $this->fail('expected exception');
    } catch (FetchFailedException $e) {
        expect($e->reason)->toBe('dns_failed');
    }
});
