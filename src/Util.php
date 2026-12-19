<?php

declare(strict_types=1);

namespace Kynx\TrueAsync\Process;

use Async\ChannelCloseReason;
use Async\ChannelException;

use function in_array;

final readonly class Util
{
    private const array CHANNEL_CLOSE_REASONS = [
        ChannelCloseReason::DISPOSED,
        ChannelCloseReason::EXPLICIT,
        ChannelCloseReason::SCOPE_DISPOSED,
    ];

    public static function isChannelClosedException(ChannelException $exception): bool
    {
        return in_array($exception->reason, self::CHANNEL_CLOSE_REASONS, true);
    }

    /**
     * Rethrows exception if it is not caused by a closed channel
     *
     * @throws ChannelException
     */
    public static function checkChannelClosedException(ChannelException $exception): void
    {
        if (self::isChannelClosedException($exception)) {
            return;
        }

        throw $exception;
    }
}
