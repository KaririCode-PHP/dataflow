<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Fixture;

/** A server on a free port of 127.0.0.1: `php -S` with a router script, or one fixed answer. */
final class HttpServer
{
    /** @param resource $process */
    private function __construct(
        public readonly int $port,
        private readonly mixed $process,
    ) {}

    public static function start(string $router): self
    {
        return self::run(static fn(int $port): array => ['-S', "127.0.0.1:{$port}", $router]);
    }

    /** Answers every request with these bytes, which header() would refuse to send. */
    public static function answering(string $response): self
    {
        return self::run(static fn(int $port): array => [__DIR__ . '/fixed_answer_server.php', (string) $port, base64_encode($response)]);
    }

    /** @param \Closure(int): list<string> $arguments of PHP, for a port */
    private static function run(\Closure $arguments): self
    {
        // Another process can take the free port first, so a server that did not start is tried again.
        for ($attempt = 0; $attempt < 5; ++$attempt) {
            $probe = stream_socket_server('tcp://127.0.0.1:0');
            $port  = (int) substr((string) strrchr((string) stream_socket_get_name($probe, false), ':'), 1);
            fclose($probe);

            // ['null'], not a file: Infection replaces the file:// wrapper, and its streams have no descriptor.
            $process = proc_open([PHP_BINARY, ...$arguments($port)], [['null'], ['null'], ['null']], $pipes);
            $server  = new self($port, $process);

            if ($server->accepts()) {
                return $server;
            }

            $server->stop();
        }

        throw new \RuntimeException('the server did not start');
    }

    public function stop(): void
    {
        proc_terminate($this->process);
        proc_close($this->process);
    }

    private function accepts(): bool
    {
        for ($i = 0; $i < 200 && proc_get_status($this->process)['running']; ++$i) {
            $connection = @fsockopen('127.0.0.1', $this->port);

            if ($connection !== false) {
                fclose($connection);

                return proc_get_status($this->process)['running'];
            }

            usleep(25_000);
        }

        return false;
    }
}
