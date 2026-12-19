<?php

declare(strict_types=1);

namespace KynxTest\TrueAsync\Process;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

use function array_filter;
use function array_pop;
use function escapeshellarg;
use function exec;
use function putenv;
use function str_contains;

use const PHP_BINARY;

#[CoversNothing]
final class ExamplesTest extends TestCase
{
    private const string EXAMPLES_DIR = __DIR__ . '/../examples';

    public function testBasicExample(): void
    {
        $expected = [
            "...but then again, who does?",
            "",
        ];
        $actual   = $this->runExample('basic.php');

        self::assertSame($expected, $actual);
    }

    public function testStructuredLoggingExample(): void
    {
        $output = $this->runExample('structured_logging.php');

        $notices = array_filter($output, static fn (string $line): bool => str_contains($line, 'async-test.NOTICE'));
        $errors  = array_filter($output, static fn (string $line): bool => str_contains($line, 'async-test.ERROR'));

        self::assertCount(5, $notices);
        self::assertCount(1, $errors);
    }

    public function testSidecarExample(): void
    {
        putenv('SIDECAR_TIMEOUT=1');

        $output = $this->runExample('sidecar.php');

        self::assertSame('Server stopped.', array_pop($output));
        self::assertSame('Sidecar crashing in 1 seconds', array_pop($output));
    }

    private function runExample(string $example): array
    {
        exec(PHP_BINARY . ' ' . escapeshellarg(self::EXAMPLES_DIR . '/' . $example), $output, $result);

        self::assertSame(0, $result);
        return $output;
    }
}
