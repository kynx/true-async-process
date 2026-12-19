<?php

/**
 * Capture the output of a process and log it at different severities
 */

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Async\Channel;
use Kynx\TrueAsync\Process\ChunkReader;
use Kynx\TrueAsync\Process\Process;
use Monolog\Handler\StreamHandler;
use Monolog\Logger;

use function Async\spawn;
use function Async\timeout;

$logger = new Logger('async-test');
$logger->pushHandler(new StreamHandler('php://output'));

$stdOut = new Channel();
$stdErr = new Channel();

// set a small chunk size so we can see how ChunkReader combines chunks
$process = Process::start(['php', __DIR__ . '/bin/logger.php'], stdOut: $stdOut, stdErr: $stdErr, chunkSize: 10);

// STDOUT logs as a NOTICE
spawn(function () use ($logger, $stdOut) {
    $reader = new ChunkReader($stdOut);

    foreach ($reader->read() as $message) {
        $logger->notice($message);
    }
});

// STDERR logs as an ERROR
spawn(function () use ($logger, $stdErr) {
    $reader = new ChunkReader($stdErr);

    foreach ($reader->read() as $error) {
        $logger->error($error);
    }
});

$process->await(timeout(1000));
