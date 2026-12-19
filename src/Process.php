<?php

declare(strict_types=1);

namespace Kynx\TrueAsync\Process;

use Async\Channel;
use Async\ChannelCloseReason;
use Async\ChannelException;
use Async\Completable;
use Async\Coroutine;
use Async\Future;
use Async\FutureState;
use Async\Scope;

use function array_filter;
use function assert;
use function Async\await;
use function Async\delay;
use function Async\spawn;
use function error_get_last;
use function fclose;
use function fgets;
use function fread;
use function fwrite;
use function in_array;
use function is_resource;
use function proc_get_status;
use function proc_open;
use function proc_terminate;
use function strlen;
use function substr;
use function trim;

use const SIGKILL;
use const SIGTERM;

final readonly class Process implements ProcessInterface
{
    private const int DEFAULT_CHUNK_SIZE = 8192;

    private const int STDIN  = 0;
    private const int STDOUT = 1;
    private const int STDERR = 2;

    private const array IGNORED_CHANNEL_CLOSE_REASONS = [
        ChannelCloseReason::DISPOSED,
        ChannelCloseReason::EXPLICIT,
        ChannelCloseReason::SCOPE_DISPOSED,
    ];

    /** @var resource */
    private mixed $process;
    private Coroutine $healthcheck;
    /** @var Future<ExitState> */
    private Future $completed;

    /**
     * Private constructor
     *
     * @param array<Channel> $channels
     */
    private function __construct(
        private Scope $scope,
        mixed $process,
        private array $channels,
        private array $command
    ) {
        assert(is_resource($process));
        $this->process = $process;

        $state             = new FutureState();
        $this->healthcheck = spawn(function () use ($state): void {
            try {
                while ($status = proc_get_status($this->process)) {
                    if ($status['running'] !== false) {
                        delay(100);
                        continue;
                    }

                    if (! $this->scope->isCancelled()) {
                        $this->scope->cancel();
                        $this->scope->awaitAfterCancellation();
                    }

                    $this->closeChannels();

                    $state->complete(ExitState::fromProcStatus($status));
                    return;
                }
            } finally {
                if (! $this->scope->isCancelled()) {
                    $this->scope->cancel();
                }
            }
        });
        $this->completed   = new Future($state);
    }

    /**
     * Returns a Process object representing a started process with channels attached to its pipes
     *
     * @param Channel<string>|null $stdOut
     * @param Channel<string>|null $stdErr
     * @param Channel<string>|null $stdIn
     */
    public static function start(
        array|string $command,
        Channel|null $stdOut = null,
        Channel|null $stdErr = null,
        Channel|null $stdIn = null,
        bool $binary = false,
        int|null $chunkSize = null,
    ): self {
        $command = (array) $command;

        $descriptors = [
            self::STDOUT => ['pipe', 'w'],
            self::STDERR => ['pipe', 'w'],
        ];
        if ($stdIn !== null) {
            $descriptors[self::STDIN] = ['pipe', 'r'];
        }

        $process = @proc_open($command, $descriptors, $pipes);
        if ($process === false) {
            $error = error_get_last() ?? [];
            throw ProcessStartException::failedToStart($command, $error['type'] ?? 0, $error['message'] ?? '');
        }

        $scope = new Scope();

        if ($stdIn !== null) {
            self::attachInput($command, $scope, $process, $pipes[self::STDIN], $stdIn, $chunkSize);
        }

        // we attach output handlers whether there's a channel or not to prevent unwanted stuff in the console
        self::attachOutput($scope, $process, $pipes[self::STDOUT], $stdOut, $chunkSize, $binary);
        self::attachOutput($scope, $process, $pipes[self::STDERR], $stdErr, $chunkSize, false);

        $channels = array_filter([$stdOut, $stdErr, $stdIn]);
        return new self($scope, $process, $channels, $command);
    }

    public function await(Completable|null $cancellation = null): ExitState
    {
        return await($this->completed, $cancellation);
    }

    public function signal(int $signal = SIGTERM): void
    {
        proc_terminate($this->process, $signal);
    }

    public function getPid(): int
    {
        $status = proc_get_status($this->process);
        if (! $status['running']) {
            throw ProcessStateException::notRunning($this->command);
        }

        return $status['pid'];
    }

    public function __destruct()
    {
        $this->completed->ignore();
        $this->signal(SIGKILL);
    }

    public function __serialize(): never
    {
        throw SerializationException::cannotSerialize();
    }

    private function closeChannels(): void
    {
        foreach ($this->channels as $channel) {
            if (! $channel->isClosed()) {
                $channel->close();
            }
        }
    }

    /**
     * @param Channel<string> $channel
     */
    private static function attachInput(
        array $command,
        Scope $scope,
        mixed $process,
        mixed $pipe,
        Channel $channel,
        int|null $chunkSize
    ): void {
        assert(is_resource($process));
        assert(is_resource($pipe));

        $scope->spawn(function () use ($command, $process, $pipe, $channel, $chunkSize): void {
            try {
                while ($in = $channel->recv()) {
                    self::write($command, $pipe, $in, $chunkSize);
                }
            } catch (ChannelException $exception) {
                self::checkChannelException($exception);
            /* } catch (Throwable $throwable) {
                throw $throwable; // useful when debugging */
            } finally {
                if (is_resource($pipe)) {
                    fclose($pipe);
                }
                proc_terminate($process);
            }
        });
    }

    private static function attachOutput(
        Scope $scope,
        mixed $process,
        mixed $pipe,
        Channel|null $channel,
        int|null $chunkSize,
        bool $binary
    ): void {
        assert(is_resource($process));
        assert(is_resource($pipe));

        $scope->spawn(function () use ($process, $pipe, $channel, $chunkSize, $binary): void {
            try {
                while (($out = self::read($pipe, $chunkSize, $binary)) !== false) {
                    if ($channel !== null) {
                        $channel->send($out);
                    }
                }
            } catch (ChannelException $exception) {
                self::checkChannelException($exception);
            /* } catch (Throwable $throwable) {
                throw $throwable; // useful when debugging */
            } finally {
                if (is_resource($pipe)) {
                    fclose($pipe);
                }
                proc_terminate($process);
            }
        });
    }

    private static function read(mixed $pipe, int|null $chunkSize, bool $binary = false): false|string
    {
        if (! is_resource($pipe)) {
            return false;
        }

        if ($binary) {
            return fread($pipe, $chunkSize ?? self::DEFAULT_CHUNK_SIZE);
        }

        $chunk = fgets($pipe, $chunkSize);
        return $chunk === false ? false : trim($chunk);
    }

    private static function write(array $command, mixed $pipe, string $data, int|null $chunkSize): void
    {
        if (! is_resource($pipe)) {
            return;
        }

        $chunkSize ??= self::DEFAULT_CHUNK_SIZE;
        while (strlen($data) > 0) {
            $length  = strlen(substr($data, 0, $chunkSize));
            $written = (int) fwrite($pipe, $data, $length);
            if ($written < $length) {
                throw ProcessWriteException::invalidBytes($command, $length, $written);
            }

            $data = substr($data, $length);
        }
    }

    private static function checkChannelException(ChannelException $exception): void
    {
        if (in_array($exception->reason, self::IGNORED_CHANNEL_CLOSE_REASONS, true)) {
            return;
        }

        throw $exception;
    }
}
