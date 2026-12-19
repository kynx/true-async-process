<?php

declare(strict_types=1);

namespace KynxTest\TrueAsync\Process;

use Async\Channel;
use Kynx\TrueAsync\Process\Process;
use Kynx\TrueAsync\Process\ProcessStartException;
use Kynx\TrueAsync\Process\ProcessStateException;
use Kynx\TrueAsync\Process\ProcessWriteException;
use Kynx\TrueAsync\Process\SerializationException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Throwable;

use function array_pad;
use function Async\await;
use function Async\spawn;
use function Async\timeout;
use function exec;
use function implode;
use function posix_kill;
use function serialize;

use const SIGKILL;
use const SIGTERM;

#[CoversClass(Process::class)]
final class ProcessTest extends TestCase
{
    private Process|null $process = null;

    protected function tearDown(): void
    {
        parent::tearDown();

        if ($this->process !== null) {
            $this->process = null;
        }
    }

    public function testStartNonExistentCommandThrowsException(): void
    {
        $cmd = __DIR__ . '/bin/nonexistent.sh';
        self::expectException(ProcessStartException::class);
        self::expectExceptionMessageIsOrContains('["' . $cmd . '"] failed to start');

        Process::start($cmd);
    }

    public function testStartExcapesArguments(): void
    {
        $expected      = '["' . __DIR__ . '/bin/argv.php","--option","; cat /etc/passwd"]';
        $cmd           = [__DIR__ . '/bin/argv.php', '--option', '; cat /etc/passwd'];
        $stdOut        = new Channel();
        $this->process = Process::start($cmd, $stdOut);

        $actual = $stdOut->recv();
        self::assertSame($expected, $actual);
    }

    public function testProcessSendsStdOutToChannel(): void
    {
        $expected      = 'Output to STDOUT';
        $cmd           = __DIR__ . '/bin/stdoutput.php';
        $stdOut        = new Channel();
        $this->process = Process::start($cmd, stdOut: $stdOut);

        $actual = $stdOut->recv(timeout(1000));
        self::assertSame($expected, $actual);
    }

    public function testProcessSendsStdErrToChannel(): void
    {
        $expected      = 'Output to STDERR';
        $cmd           = __DIR__ . '/bin/stdoutput.php';
        $stdErr        = new Channel();
        $this->process = Process::start($cmd, stdErr: $stdErr);

        $actual = $stdErr->recv(timeout(1000));
        self::assertSame($expected, $actual);
    }

    public function testProcessSendsMultipleMessagesToChannel(): void
    {
        $expected      = array_pad([], 1000, 'Output to STDOUT');
        $cmd           = __DIR__ . '/bin/stdoutput.php';
        $stdOut        = new Channel();
        $this->process = Process::start($cmd, stdOut: $stdOut);

        $actual = [];
        for ($i = 0; $i < 1000; $i++) {
            $actual[] = $stdOut->recv(timeout(1000));
        }

        self::assertSame($expected, $actual);
    }

    public function testSendsMessageToStdIn(): void
    {
        $expected      = "Input to STDIN";
        $cmd           = __DIR__ . '/bin/stdin.php';
        $stdOut        = new Channel();
        $stdIn         = new Channel();
        $this->process = Process::start($cmd, stdOut: $stdOut, stdIn: $stdIn);

        $stdIn->send($expected);
        $actual = $stdOut->recv(timeout(1000));
        self::assertSame($expected, $actual);
    }

    public function testSendsAndReceivesBinaryChunks(): void
    {
        $expected      = [
            "\x01\x02\x03\n",
            "\x05\n\x07\x08",
        ];
        $cmd           = __DIR__ . '/bin/stdin.php';
        $stdOut        = new Channel();
        $stdIn         = new Channel();
        $this->process = Process::start($cmd, stdOut: $stdOut, stdIn: $stdIn, binary: true, chunkSize: 4);

        $stdIn->send(implode('', $expected));
        $actual = [
            $stdOut->recv(timeout(1000)),
            $stdOut->recv(timeout(1000)),
        ];
        self::assertSame($expected, $actual);
    }

    public function testSendAndReceiveMultiple(): void
    {
        $cmd           = __DIR__ . '/bin/stdin.php';
        $stdOut        = new Channel();
        $stdIn         = new Channel();
        $this->process = Process::start($cmd, stdOut: $stdOut, stdIn: $stdIn);

        $stdIn->send("foo");
        $stdOut->recv(timeout(100000));
        $stdIn->send("bar");
        $stdOut->recv(timeout(100000));
        $stdIn->send('STOP');

        $state = $this->process->await(timeout(1000));
        self::assertSame(0, $state->code);
    }

    public function testSendsStdOutAndStdErrToSameChannel(): void
    {
        $cmd           = __DIR__ . '/bin/stdoutput.php';
        $channel       = new Channel();
        $this->process = Process::start($cmd, stdOut: $channel, stdErr: $channel);

        $actual = [
            $channel->recv(timeout(1000)),
            $channel->recv(timeout(1000)),
            $channel->recv(timeout(1000)),
            $channel->recv(timeout(1000)),
            $channel->recv(timeout(1000)),
        ];
        self::assertContains("Output to STDOUT", $actual);
        self::assertContains("Output to STDERR", $actual);
    }

    public function testSendAndReceiveFromDifferentCoroutines(): void
    {
        $expected      = "foo";
        $cmd           = __DIR__ . '/bin/stdin.php';
        $stdIn         = new Channel();
        $stdOut        = new Channel();
        $this->process = Process::start($cmd, stdOut: $stdOut, stdIn: $stdIn);

        spawn(function () use ($stdIn, $expected): void {
            $stdIn->send($expected);
        });
        $received = spawn(function () use ($stdOut): mixed {
            return $stdOut->recv();
        });

        $actual = await($received, timeout(1000));
        self::assertSame($expected, $actual);
    }

    public function testSendsIncompleteChunkStopsProcess(): void
    {
        self::markTestSkipped("fwrite() buffers the result, making the exception nearly impossible to trigger");

        $cmd           = __DIR__ . '/bin/stdin_fail.php';
        $stdIn         = new Channel();
        $this->process = Process::start($cmd, stdIn: $stdIn);

        try {
            $stdIn->send("foo");
            $stdIn->send("bar");
            $this->process->await(timeout(10000));
        } catch (ProcessWriteException $exception) {
            self::assertSame('foo', $exception->getMessage());
        } catch (Throwable $throwable) {
            self::fail("Unexpected exception " . $throwable::class);
        }
    }

    public function testSendingToClosedChannelStopsProcess(): void
    {
        $cmd           = __DIR__ . '/bin/stdin.php';
        $stdOut        = new Channel();
        $stdIn         = new Channel();
        $this->process = Process::start($cmd, stdOut: $stdOut, stdIn: $stdIn);

        $stdIn->send("foo");
        $stdOut->recv(timeout(1000));
        $stdOut->close();
        $stdIn->send("bar");

        $state = $this->process->await(timeout(1000));
        self::assertSame(-1, $state->code);
    }

    public function testSignalClosesChannels(): void
    {
        $cmd           = __DIR__ . '/bin/stdoutput.php';
        $stdOut        = new Channel();
        $stdErr        = new Channel();
        $stdIn         = new Channel();
        $this->process = Process::start($cmd, stdOut: $stdOut, stdErr: $stdErr, stdIn: $stdIn);

        $this->process->signal();
        $this->process->await();

        self::assertTrue($stdOut->isClosed());
        self::assertTrue($stdErr->isClosed());
        self::assertTrue($stdIn->isClosed());
    }

    public function testGetPidReturnsProcessIdForCommand(): void
    {
        $ps = (string) exec('which ps');
        if ($ps === '') {
            self::markTestSkipped('`ps` command not found');
        }

        $cmd           = __DIR__ . '/bin/stdoutput.php';
        $this->process = Process::start($cmd);

        $pid = $this->process->getPid();
        exec("$ps -p $pid 2>&1", $actual);
        self::assertStringContainsString($cmd, implode("\n", $actual));
    }

    public function testGetPidThrowsExceptionWhenProcessTerminated(): void
    {
        $cmd           = __DIR__ . '/bin/stdoutput.php';
        $this->process = Process::start($cmd);

        $this->process->signal();
        $this->process->await(timeout(1000));

        self::expectException(ProcessStateException::class);
        self::expectExceptionMessageIsOrContains("not running");
        $this->process->getPid();
    }

    public function testSignalTerminatesProcess(): void
    {
        $cmd           = __DIR__ . '/bin/stdoutput.php';
        $this->process = Process::start($cmd);

        $this->process->signal();
        $exitState = $this->process->await();

        self::assertSame(SIGTERM, $exitState->termSignal);
    }

    public function testAwaitKilledProcess(): void
    {
        $cmd           = __DIR__ . '/bin/stdoutput.php';
        $this->process = Process::start($cmd);
        $pid           = $this->process->getPid();

        posix_kill($pid, SIGKILL);
        $state = $this->process->await(timeout(1000));

        self::assertSame(SIGKILL, $state->termSignal);
    }

    public function testSerializeThrowsException(): void
    {
        $cmd           = __DIR__ . '/bin/stdoutput.php';
        $this->process = Process::start($cmd);

        self::expectException(SerializationException::class);
        serialize($this->process);
    }
}
