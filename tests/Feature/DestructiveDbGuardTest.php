<?php

use App\Support\DestructiveDbGuard;
use Illuminate\Database\Console\WipeCommand;
use Illuminate\Database\Console\Migrations\FreshCommand;
use Illuminate\Database\Console\Migrations\RefreshCommand;
use Illuminate\Database\Console\Migrations\ResetCommand;
use Illuminate\Support\Facades\DB;

function prohibited(string $cmd): bool
{
    return (new ReflectionClass($cmd))->getStaticPropertyValue('prohibitedFromRunning');
}

afterEach(fn () => DB::prohibitDestructiveCommands(false));

test('allowed only for test databases, the testing env or an explicit override', function () {
    expect(DestructiveDbGuard::allowed('local', 'aidirectory', false))->toBeFalse()
        ->and(DestructiveDbGuard::allowed('production', 'aidirectory', false))->toBeFalse()
        ->and(DestructiveDbGuard::allowed('local', 'aidirectory_test', false))->toBeTrue()
        ->and(DestructiveDbGuard::allowed('testing', 'whatever', false))->toBeTrue()
        ->and(DestructiveDbGuard::allowed('local', 'aidirectory', true))->toBeTrue();
});

test('apply() prohibits the four destructive commands against a non-test database', function () {
    config(['app.env' => 'local', 'database.connections.'.config('database.default').'.database' => 'aidirectory']);
    DestructiveDbGuard::apply();

    foreach ([FreshCommand::class, RefreshCommand::class, ResetCommand::class, WipeCommand::class] as $cmd) {
        expect(prohibited($cmd))->toBeTrue($cmd);
    }
});

test('apply() leaves them allowed for a _test database (php artisan test keeps working)', function () {
    config(['app.env' => 'local', 'database.connections.'.config('database.default').'.database' => 'aidirectory_test']);
    DestructiveDbGuard::apply();

    expect(prohibited(FreshCommand::class))->toBeFalse()->and(prohibited(WipeCommand::class))->toBeFalse();
});
