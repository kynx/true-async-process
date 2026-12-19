<?php

declare(strict_types=1);

namespace KynxTest\TrueAsync\Process;

use Async\ChannelCloseReason;
use Async\ChannelException;
use Generator;
use Kynx\TrueAsync\Process\Util;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function in_array;

#[CoversClass(Util::class)]
final class UtilTest extends TestCase
{
    #[DataProvider('isChannelClosedProvider')]
    public function testIsChannelClosedException(ChannelException $channelException, bool $expected): void
    {
        $actual = Util::isChannelClosedException($channelException);
        self::assertSame($expected, $actual);
    }

    public static function isChannelClosedProvider(): Generator
    {
        $closed = ['disposed', 'explicit', 'scope disposed'];
        foreach (ChannelCloseReason::cases() as $reason) {
            $exception         = new ChannelException();
            $exception->reason = $reason;

            yield $reason->value => [$exception, in_array($reason->value, $closed, true)];
        }
    }

    public function testCheckChannelClosedExceptionDoesNotThrow(): void
    {
        $exception         = new ChannelException();
        $exception->reason = ChannelCloseReason::DISPOSED;

        try {
            Util::checkChannelClosedException($exception);
            self::assertTrue(true);
        } catch (ChannelException) {
            self::fail("Exception thrown");
        }
    }

    public function testCheckChannelClosedRethrowsException(): void
    {
        $exception         = new ChannelException();
        $exception->reason = ChannelCloseReason::DEADLOCK;

        self::expectExceptionObject($exception);
        Util::checkChannelClosedException($exception);
    }
}
