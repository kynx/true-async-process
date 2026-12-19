<?php

/**
 * Attach a process as a sidecar to a server. If the sidecar crashes the server will shut down.
 *
 * While this script is running output from the sidecard will appear on the console. Open http://localhost:8080 to
 * verify the server is up.
 */

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Async\Channel;
use Kynx\TrueAsync\Process\ChunkReader;
use Kynx\TrueAsync\Process\Process;
use TrueAsync\HttpRequest;
use TrueAsync\HttpResponse;
use TrueAsync\HttpServer;
use TrueAsync\HttpServerConfig;

use function Async\spawn;

// the sidecar will terminate after 20s
$timeout = (int) ($_ENV['SIDECAR_TIMEOUT'] ?? 20);

$config = new HttpServerConfig()
    ->addListener('0.0.0.0', 8080)
    ->setWorkers(1);
$server = new HttpServer($config);
$server->addHttpHandler(function (HttpRequest $request, HttpResponse $response): void {
    $response->setStatusCode(200)
        ->setBody('Hello World!');
});

$out     = new Channel();
$sidecar = Process::start(['php', __DIR__ . '/bin/sidecar.php', $timeout], stdOut: $out);

// when the sidecar terminates the server will shut down
spawn(function () use ($server, $sidecar): void {
    $sidecar->await();
    $server->stop();
});

// so we have something to watch...
spawn(function () use ($out): void {
    $reader = new ChunkReader($out);
    foreach ($reader->read() as $line) {
        echo "$line\n";
    }
});

$server->start();

echo "Server stopped.\n";
