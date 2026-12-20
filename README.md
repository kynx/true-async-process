# kynx/true-async-process

Launch background programs and pipe their `STDIN`, `STDOUT` and `STDERR` to async channels.

## Installation

This library requires PHP to be built with async support. See the [TrueAsync] project to learn what that's about and
download (or compile) a working version.

Once you've done that:

```shell
composer install kynx/true-async-process
```

## Quick Start

Decide what pipes you need and pass them to `Process::start()`:

```php
use Async\Channel;
use Async\ChannelException;
use Kynx\TrueAsync\Process\Process;

use function Async\spawn;

$out = new Channel();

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
});

// get on with your life...

$exitStatus = $process->await(); // blocks until process finishes
assert($exitStatus->code === 0);
```

OK, not terribly useful, but it sure beats `proc_open` ;). This pattern's good for stuff like running a process in the 
background and capturing its output for [structured logging].

> **Note**: If `$process` gets garbage-collected - for instance, you started it in a function that's returned - it will 
> receive an unceremonious `kill -KILL`. If you care about it, hang on to a reference until you can `$process->await()`.

## Usage

### `Process::start()`

Static method to immediately spawn the background process and return the resulting `Process` object.

Arguments:

* `$command`: An `array|string` command to run. If not an array it will be cast to one before passing to 
  [proc_open] which will take care of escaping arguments. To pass options, add separate elements to the array - ie `
  ['/usr/bin/foo', '--help']`. 
* `$stdOut`, `$stdErr`, `$stdIn`: The `Channel<string>`s you will use to communicate with the process. Only wire up
  channels you will actually read or write, and be aware of [Backpressure].
* `$binary`: If `true`, read from STDOUT in binary mode. Defaults to `false`. Controls whether the pipe is read by 
  [fgets] or [fread].
* `$chunkSize`: maximum length to read and write from the pipes. Defaults to 8192 bytes. See [OutputIterator].

If you don't pass a `$stdOut` or `$stdErr`, those outputs will be suppressed. 

### `Process::await()`

Blocks until the process completes and returns an `ExitState` object, containing the exit code and details of the 
signals received. Pass a `timeout()` cancellation if you don't want to wait forever.

### `Process::signal()`

Sends a POSIX signal to the process. To gracefully terminate it, use `$process->signal(SIGTERM)`.

### `Process::getPid()`

Returns the process ID of a running process. Throws an exception if called after the process has terminated.

### `OutputIterator`

When reading from STDOUT and STDERR the messages arrive in chunks up to `$chunkSize` bytes in length. You'll 
probably want to combine long chunks together. `OutputIterator` consumes a `Channel` and a separator charactor 
(defaulting to new-line) and iterates the combined chunks:

```php
spawn(function () use ($channel) {
    foreach (new OutputIterator($channel) as $output) {
        // do something with the string
    }
}
```

See [structured_logging.php] in the examples directory for working code.

## Use cases

### Sidecar

Say you have built a microservice that parses GET requests, does some IO then forwards that on to a cantankerous old 
daemon over a good-old unix/TCP sockets. You could run that daemon as a separate service, but the fact is you don't 
trust it that much. If the daemon dies it'd be better to kill everything and let autoscale spin up a whole new instance.

So run it as a sidecar:

```php
use TrueAsync\HttpServer;
use Kynx\TrueAsync\Process\Process;

$server = new HttpServer(/* your server config */);
$server->addHttpHandler(/* your handler */);

$sidecar = Process::start("/usr/sbin/clamd");
spawn(function () use ($server, $sidecar) {
    $sidecar->await();
    $server->stop();
});

$server->start();
```

See [sidecar.php] in the `examples` directory for working code.

### Structured Logging

If your process is long-running and outputs a lot of messages and the odd error, it can be useful to send those to a 
logger at different levels:

```php
use Async\Channel;
use Kynx\TrueAsync\Process\OutputIterator;
use Kynx\TrueAsync\Process\Process;

use function Async\spawn;

$logger = getLogger(); // returns a PSR-3 logger

$stdOut = new Channel();
$stdErr = new Channel();

$process = Process::start('/usr/bin/long-running', stdOut: $stdOut, stdErr: $stdErr);

// STDOUT logs as a NOTICE
spawn(function () use ($logger, $stdOut) {
    foreach (new OutputIterator($stdOut) as $message) {
        $logger->notice($message);
    }
});

// STDERR logs as an ERROR
spawn(function () use ($logger, $stdErr) {
    foreach (new OutputIterator($stdErr) as $error) {
        $logger->error($error);
    }
});

$process->await();
```

See [structured_logging.php] in the examples directory for working code.

[TrueAsync]: https://true-async.github.io/en/
[structured logging]: #structured-logging
[proc_open]: https://www.php.net/manual/en/function.proc-open.php
[Backpressure]: https://true-async.github.io/en/tutors/07-channels.html#backpressure
[fgets]: https://www.php.net/manual/en/function.fgetc.php
[fread]: https://www.php.net/manual/en/function.fread.php
[OutputIterator]: #outputiterator
[sidecar.php]: ./examples/sidecar.php
[structured_logging.php]: ./examples/structured_logging.php