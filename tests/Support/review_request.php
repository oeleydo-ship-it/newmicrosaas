<?php

use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;

// Child process for the review concurrency tests:
//   php review_request.php <userId> <METHOD> <uri> <json body or -> <ip>
// Prints "<http status>:<body>". The app kernel handles a real request (middleware, limiters, controller).
require __DIR__.'/../../vendor/autoload.php';

putenv('APP_ENV=testing');
$_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'testing';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$app['auth']->guard('web')->setUser(User::findOrFail((int) $argv[1]));

$content = $argv[4] === '-' ? null : $argv[4];
$request = Request::create($argv[3], $argv[2], [], [], [], [
    'HTTP_ACCEPT' => 'application/json',
    'CONTENT_TYPE' => 'application/json',
    'REMOTE_ADDR' => $argv[5],
], $content);
$response = $app->make(\Illuminate\Contracts\Http\Kernel::class)->handle($request);

echo $response->getStatusCode().':'.$response->getContent();
