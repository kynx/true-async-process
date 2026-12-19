<?php

declare(strict_types=1);

namespace Kynx\TrueAsync\Process;

/**
 * Process exit state
 *
 * @see https://www.php.net/manual/en/function.proc-get-status.php
 */
final readonly class ExitState
{
    private function __construct(
        public int $code,
        public bool $signalled,
        public bool $stopped,
        public int $termSignal,
        public int $stopSignal,
    ) {
    }

    /**
     * // phpcs:disable Squiz.Commenting.FunctionComment.MissingParamName
     *
     * @internal
     *
     * @param array{
     *     command:  string,
     *     pid:      int,
     *     running:  bool,
     *     signaled: bool,
     *     stopped:  bool,
     *     exitcode: int,
     *     termsig:  int,
     *     stopsig:  int,
     * } $status
     * @psalm-internal \Kynx\TrueAsync\Process
     * @psalm-internal \KynxTest\TrueAsync\Process
     * // phpcs:enable
     */
    public static function fromProcStatus(array $status): self
    {
        return new self(
            $status['exitcode'],
            $status['signaled'],
            $status['stopped'],
            $status['termsig'],
            $status['stopsig']
        );
    }
}
