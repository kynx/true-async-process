<?php

declare(strict_types=1);

namespace Kynx\TrueAsync\Process;

use Async\Channel;
use Async\ChannelException;
use Async\Completable;
use Async\OperationCanceledException;
use Generator;
use IteratorAggregate;

use function array_shift;
use function explode;

/**
 * Yields output received from a channel in chunks based on a separator
 *
 * @implements IteratorAggregate<int, string>
 */
final readonly class OutputIterator implements IteratorAggregate
{
    /**
     * @param Channel<string> $channel
     * @param non-empty-string $separator
     */
    private function __construct(private Channel $channel, private string $separator, private bool $outputIncomplete)
    {
    }

    /**
     * Named constructor
     *
     * @param Channel<string> $channel
     * @param non-empty-string $separator
     * @param bool $outputIncomplete If true, final chunk not terminsted by `$separator` will be output
     */
    public static function from(Channel $channel, string $separator = "\n", bool $outputIncomplete = false): self
    {
        return new self($channel, $separator, $outputIncomplete);
    }

    /**
     * @return Generator<int, string>
     * @throws ChannelException If the channel has no producers or there is a deadlock.
     * @throws OperationCanceledException If the cancellation token fires.
     */
    public function getIterator(Completable|null $cancellationToken = null): Generator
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

        if ($this->outputIncomplete && $buffer !== '') {
            yield $buffer;
        }
    }
}
