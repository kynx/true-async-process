<?php

declare(strict_types=1);

namespace KynxTest\TrueAsync\Process;

use Async\Channel;
use Kynx\TrueAsync\Process\OutputIterator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function Async\await;
use function Async\spawn;
use function implode;
use function iterator_to_array;

#[CoversClass(OutputIterator::class)]
final class OutputIteratorTest extends TestCase
{
    /**
     * @param list<string> $chunks
     * @param list<string> $expected
     */
    #[DataProvider('outputProvider')]
    public function testIterateSingleString(array $chunks, array $expected): void
    {
        $channel = new Channel();
        $reader  = spawn(function () use ($channel) {
            return iterator_to_array(OutputIterator::from($channel));
        });

        foreach ($chunks as $chunk) {
            $channel->send($chunk);
        }
        $channel->close();

        $actual = await($reader);
        self::assertSame($expected, $actual);
    }

    public static function outputProvider(): array
    {
        return [
            'single'                    => [["foo\n"], ["foo"]],
            'separator in chunk'        => [["foo\nbar\n"], ["foo", "bar"]],
            'separator in second chunk' => [["foo", "bar\nbaz\n"], ["foobar", "baz"]],
            'no separator'              => [["foo"], []],
        ];
    }

    public function testIterateNillSeparator(): void
    {
        $expected = ["\x01\x02", "\x03"];
        $channel  = new Channel();
        $reader   = spawn(function () use ($channel) {
            return iterator_to_array(OutputIterator::from($channel, "\x00"));
        });

        $channel->send(implode("\x00", $expected) . "\x00");
        $channel->close();

        $actual = await($reader);
        self::assertSame($expected, $actual);
    }

    public function testIteratorOutputsIncompleteChunk(): void
    {
        $expected = 'foo';
        $channel  = new Channel();
        $reader   = spawn(function () use ($channel) {
            return iterator_to_array(OutputIterator::from($channel, outputIncomplete: true));
        });

        $channel->send($expected);
        $channel->close();

        $actual = await($reader);
        self::assertSame([$expected], $actual);
    }
}
