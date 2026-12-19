<?php

declare(strict_types=1);

namespace KynxTest\TrueAsync\Process;

use Kynx\TrueAsync\Process\ExitState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

use function proc_get_status;
use function proc_open;

#[CoversClass(ExitState::class)]
final class ExitStateTest extends TestCase
{
    public function testFromProcStatusReturnsExitStatus(): void
    {
        $expected = ExitState::fromProcStatus([
            'command'  => 'foo',
            'pid'      => 0,
            'running'  => false,
            'exitcode' => -1,
            'signaled' => false,
            'stopped'  => false,
            'termsig'  => 0,
            'stopsig'  => 0,
        ]);
        $process  = proc_open([__DIR__ . '/bin/exit.php'], [], $pipes);
        self::assertIsResource($process);
        $status = proc_get_status($process);
        $actual = ExitState::fromProcStatus($status);

        self::assertEquals($expected, $actual);
    }
}
