<?php

declare(strict_types=1);

namespace Kynx\TrueAsync\Process;

use Async\Completable;

use const SIGTERM;

interface ProcessInterface
{
    /**
     * Waits for the process to exit, returning status
     */
    public function await(Completable|null $cancellation = null): ExitState;

    /**
     * Sends signal to process, if running
     */
    public function signal(int $signal = SIGTERM): void;

    /**
     * Returns ID of running process
     *
     * @throws ProcessStateException Thrown if process has already terminated.
     */
    public function getPid(): int;
}
