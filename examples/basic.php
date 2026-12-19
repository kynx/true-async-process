<?php

/**
 * Quick Start example from the README
 */

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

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
