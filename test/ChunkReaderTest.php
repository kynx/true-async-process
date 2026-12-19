<?php

declare(strict_types=1);

namespace KynxTest\TrueAsync\Process;

use Async\Channel;
use Kynx\TrueAsync\Process\ChunkReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function Async\await;
use function Async\spawn;
use function implode;
use function iterator_to_array;

#[CoversClass(ChunkReader::class)]
final class ChunkReaderTest extends TestCase
{
    /**
     * @param list<string> $chunks
     * @param list<string> $expected
     */
    #[DataProvider('chunkProvider')]
    public function testReadSingleString(array $chunks, array $expected): void
    {
        $channel = new Channel();
        $reader  = spawn(function () use ($channel) {
            $reader = new ChunkReader($channel);
            return iterator_to_array($reader->read());
        });

        foreach ($chunks as $chunk) {
            $channel->send($chunk);
        }
        $channel->close();

        $actual = await($reader);
        self::assertSame($expected, $actual);
    }

    public static function chunkProvider(): array
    {
        return [
            'single'                    => [["foo\n"], ["foo"]],
            'separator in chunk'        => [["foo\nbar\n"], ["foo", "bar"]],
            'separator in second chunk' => [["foo", "bar\nbaz\n"], ["foobar", "baz"]],
            'no separator'              => [["foo"], []],
        ];
    }

    public function testWithNillSeparator(): void
    {
        $expected = ["\x01\x02", "\x03"];
        $channel  = new Channel();
        $reader   = spawn(function () use ($channel) {
            $reader = new ChunkReader($channel, "\x00");
            return iterator_to_array($reader->read());
        });

        $channel->send(implode("\x00", $expected) . "\x00");
        $channel->close();

        $actual = await($reader);
        self::assertSame($expected, $actual);
    }
}
