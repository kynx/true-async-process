<?php

declare(strict_types=1);

namespace Kynx\TrueAsync\Process;

use Async\Channel;
use Async\ChannelException;
use Async\Completable;
use Generator;

use function array_shift;
use function explode;

final readonly class ChunkReader
{
    /**
     * @param Channel<string> $channel
     * @param non-empty-string $separator
     */
    public function __construct(private Channel $channel, private string $separator = "\n")
    {
    }

    /**
     * @return Generator<int, string>
     */
    public function read(Completable|null $cancellationToken = null): Generator
    {
        $buffer = '';
        try {
            while ($chunk = $this->channel->recv($cancellationToken)) {
                $parts   = explode($this->separator, $chunk);
                $buffer .= array_shift($parts);
                foreach ($parts as $part) {
                    yield $buffer;
                    $buffer = $part;
                }
            }
        } catch (ChannelException $exception) {
            Util::checkChannelClosedException($exception);
        }
    }
}
