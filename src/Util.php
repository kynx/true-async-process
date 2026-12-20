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

    /**
     * Returns true if channel has been deliberately closed (not a timeout or deadlock)
     */
    public static function isChannelClosedException(ChannelException $exception): bool
    {
        return in_array($exception->reason, self::CHANNEL_CLOSE_REASONS, true);
    }

    /**
     * Rethrows exception if it is not caused by a deliberately closed channel (not a timeout or deadlock)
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
