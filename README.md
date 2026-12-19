# kynx/true-async-process

Launch background programs and pipe their `STDIN`, `STDOUT` and `STDERR` to async channels.

## Installation

This library requires PHP to be built with async support. See the [TrueAsync] project to learn what that's about and
download (or compile) a working version.

Once you've done that:

```shell
composer install kynx/true-async
```

## Quick Start

Decide what pipes you need and pass them to `Process::start()`:

```php
use Async\Channel;
use Async\ChannelException;
use Kynx\TrueAsync\Process;

$out  = new Channel();

$process = Process::start(['echo', "...but then again, who does?"], stdOut: $out);

// deal with output in a coroutine so the rest of the program can continue
spawn(function () use ($out) {
    try {
        while ($message = $out->recv()) {
            echo "$message\n";    
        }
    } catch (ChannelException) {
        return; // exit cleanly if channel has closed
    }
}

// get on with your life...

$exitStatus = $process->await(); // blocks until process finishes
assert($exitStatus->code === 0);
```

OK, not terribly useful, but it sure beats `proc_open` ;). This pattern's good for stuff like running a process in the 
background and capturing its output for structured logging.

> **Note**: If `$process` gets garbage-collected - for instance, you started it in a function that's returned - it will 
> receive an unceremonious `kill -KILL`. If you care about it, hang on to a reference until you can `$process->await()`.

## Use cases

### Sidecar

Say you have built a microservice that parses GET requests, does some IO then forwards that on to a cantankerous old 
daemon over a good-old unix/TCP sockets. You could run that daemon as a separate service, but the fact is you don't 
trust it that much. If the daemon dies it'd be better to kill everything and let autoscale spin up a whole new instance.

So run it as a sidecar:

```php
use Async\Channel;
use Async\ChannelException;
use TrueAsync\HttpServer;
use Kynx\TrueAsync\Process;

$server = new HttpServer(/* your server config */);
$server->addHttpHandler(/* your handler */);

$sidecar = new Process("/usr/sbin/clamd");
spawn(function () use ($server, $sidecar) {
    $sidecar->await();
    $server->stop();
});

$server->start();
```

## Threads

...coming soon

[TrueAsync]: https://true-async.github.io/en/

