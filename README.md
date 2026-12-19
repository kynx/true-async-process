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

## Usage

### `Process::start()`

Static method to immediately spawns the background process and return the resulting `Process` object. Arguments:

* `array|string $command`: The command to run. If not an array it will be converted to one before passing to 
  [proc_open] which will take care of escaping arguments. To pass options, add separate elements to the array - ie `
  ['/usr/bin/foo', '--help']`. 
* `Channel<string>|null $stdOut`, `Channel<string>|null $stdErr`, `Channel<string> $stdIn`: The channels you will 
  use to communicate with the process.
* `bool $binary`: read from STDOUT in binary mode. See [Binary mode] below for details.
* `int|null $chunkSize`: maximum length to read and write from the pipes.

### `Process::await()`

Blocks until the process completes and returns an `ExitState` object, containing the exit code and details of the 
signals received. 

### `Process::signal()`

Sends a POSIX signal to the process. To gracefully terminate it, use `$process->signal(SIGTERM)`.

### `Process::getPid()`

Returns the process ID of a running process. Throws an exception if called after the process has terminated.

### Binary mode

By default the STDOUT is read with `fgets()` which reads up to a newline or the `$chunkSize` is reached. If enable 
binary mode you will get `$chunkSize` chunks. You almost certainly do not want to have multiple coroutines reading 
the same binary channel - you will have no way of splicing the stream back together!

Say you have some CPU-intensive processing to do on the binary data that you want to split across threads and you 
know each blob of data is separated by a `\x00` character. One strategy would be to have a coroutine buffering the 
STDOUT stream and passing it to a `ThreadChannel`:

```php
$out = new Channel();
$chunks = new ThreadChannel();

$process = Process::start('/usr/bin/image-generator', stdOut: $out, binary: true);
spawn(function () use ($out, $chunks) {
    $buffer = '';
    while ($chunk = $out->recv()) {
        $parts = explode("\x00", $chunk);
        $buffer .= array_shift($parts);
        foreach ($parts as $part) {
            $chunks->send($buffer);
            $buffer = $part;
        }
    }
}); 

for ($i = 0; $i < $numWorkers; $i++) {
    thread_spawn(function () use ($chunks) {
        while ($chunk = $chunks->recv()) {
            // do your CPU-intensive stuff...
        }
    });
}
```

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

