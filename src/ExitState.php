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
     * @internal
     *
	 * phpcs:disable Squiz.Commenting.FunctionComment.MissingParamName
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
	 * phpcs:enable
     * @psalm-internal \Kynx\TrueAsync\Process
     * @psalm-internal \KynxTest\TrueAsync\Process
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
