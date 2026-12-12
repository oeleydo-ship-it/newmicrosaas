<?php

use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;

// Child process for the real-concurrency vote test: php vote_request.php <userId> <slug> <POST|DELETE> <ip>
// Prints "<http status>:<body>". The app kernel handles a real request (middleware, rate limiters, controller).
require __DIR__.'/../../vendor/autoload.php';

putenv('APP_ENV=testing');
$_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'testing';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$app['auth']->guard('web')->setUser(User::findOrFail((int) $argv[1]));

$request = Request::create('/products/'.$argv[2].'/vote', $argv[3], [], [], [], [
    'HTTP_ACCEPT' => 'application/json',
    'REMOTE_ADDR' => $argv[4],
]);
$response = $app->make(\Illuminate\Contracts\Http\Kernel::class)->handle($request);

echo $response->getStatusCode().':'.$response->getContent();
