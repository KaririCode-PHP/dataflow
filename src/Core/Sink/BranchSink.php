<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core\Sink;

use KaririCode\DataFlow\Exception\UnwritableRecordException;
use KaririCode\DataFlow\Exception\SinkWriteFailedException;
use KaririCode\DataFlow\Contract\CheckpointAwareSink;
use KaririCode\DataFlow\Contract\DataRecord;
use KaririCode\DataFlow\Contract\DeadLetterRoutingSink;
use KaririCode\DataFlow\Contract\Sink;
use KaririCode\DataFlow\Exception\SinkConfigurationException;
use KaririCode\DataFlow\Exception\SinkException;

/**
 * Routes each record to the first sink whose predicate matches.
 *
 * ROUTING
 * -------
 * Routes are evaluated in declaration order; the first match wins. A record
 * that matches no route raises SinkException (records are never dropped
 * silently); add a catch-all route (fn() => true) as the last branch to
 * provide a fallback. A predicate that throws aborts with SinkException.
 *
 * DEAD LETTERS
 * ------------
 * validInvalid() declares routesDeadLetters() = true, so the executor also
 * writes dead-lettered records here and they reach the $invalid sink
 * (ADR-010). For pairs(), opt in explicitly with $routeDeadLetters.
 *
 * LIFECYCLE
 * ---------
 * A sink instance used by several routes is opened, flushed, closed and
 * counted once. close() closes every sink even if one fails, then rethrows
 * the first failure.
 *
 * Preconditions: routes are [callable(DataRecord): bool, Sink] pairs
 * (DF_5132).
 *
 * Thread-safety: routes each record to child sinks; one run at a time, and the
 * children keep their own state.
 *
 * Side effects: opens, writes, flushes and closes the routed sinks.
 *
 * ARFA 1.3 P2 (Reactive Flow Composition).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Contract\DataRecord;
 * use KaririCode\DataFlow\Core\Sink\ArraySink;
 * use KaririCode\DataFlow\Core\Sink\BranchSink;
 * use KaririCode\DataFlow\Core\Source\ArraySource;
 * use KaririCode\DataFlow\DataFlow;
 *
 * $domestic = new ArraySink();
 * $abroad = new ArraySink();
 * $sink = BranchSink::pairs([
 *     [static fn(DataRecord $r): bool => $r->payload()['country'] === 'BR', $domestic],
 *     [static fn(DataRecord $r): bool => true, $abroad],
 * ]);
 *
 * $orders = new ArraySource([['country' => 'PT'], ['country' => 'BR']]);
 * DataFlow::pipeline()->from($orders)->into($sink)->run();
 *
 * assert($domestic->payloads() === [['country' => 'BR']]);
 * assert($abroad->payloads() === [['country' => 'PT']]);
 * ```
 *
 * References: Enterprise Integration Patterns, Content-Based Router.
 *
 * @see https://www.enterpriseintegrationpatterns.com/patterns/messaging/ContentBasedRouter.html
 * @since 4.1.0
 *
 * @api
 */
final class BranchSink implements CheckpointAwareSink, DeadLetterRoutingSink
{
    /**
     * @param list<array{predicate: \Closure(DataRecord): mixed, sink: Sink}> $routes
     */
    private function __construct(
        private readonly array $routes,
        private readonly bool $routeDeadLetters,
    ) {
        if ($routes === []) {
            throw SinkConfigurationException::noRoute();
        }
    }

    // ── Factories ────────────────────────────────────────────────────────

    /** Valid records to $valid; dead-lettered records to $invalid. */
    public static function validInvalid(Sink $valid, Sink $invalid): self
    {
        return new self([
            ['predicate' => static fn(DataRecord $r): bool => !$r->isDeadLetter(), 'sink' => $valid],
            ['predicate' => static fn(DataRecord $r): bool => $r->isDeadLetter(), 'sink' => $invalid],
        ], true);
    }

    /**
     * @param list<array{0: callable(DataRecord): bool, 1: Sink}> $pairs
     */
    public static function pairs(array $pairs, bool $routeDeadLetters = false): self
    {
        $routes = [];

        foreach ($pairs as $position => $pair) {
            if (!is_array($pair) || !is_callable($pair[0] ?? null) || !(($pair[1] ?? null) instanceof Sink)) {
                throw SinkConfigurationException::routeMalformed($position);
            }

            $routes[] = ['predicate' => $pair[0](...), 'sink' => $pair[1]];
        }

        return new self($routes, $routeDeadLetters);
    }

    /**
     * Return a copy with one more route appended.
     *
     * @param callable(DataRecord): bool $predicate
     */
    public function addBranch(callable $predicate, Sink $sink): self
    {
        return new self([...$this->routes, ['predicate' => $predicate(...), 'sink' => $sink]], $this->routeDeadLetters);
    }

    // ── Sink ─────────────────────────────────────────────────────────────

    #[\Override]
    public function routesDeadLetters(): bool
    {
        return $this->routeDeadLetters;
    }

    #[\Override]
    public function open(): void
    {
        foreach ($this->uniqueSinks() as $sink) {
            $sink->open();
        }
    }

    /** One position per sink, and a mark for one that ignores its records; null when all of them do. */
    #[\Override]
    public function position(): ?array
    {
        $positions = array_map(static fn(Sink $s): ?array => $s instanceof CheckpointAwareSink ? $s->position() : [], $this->uniqueSinks());

        return array_all($positions, static fn(?array $p): bool => $p === null)
            ? null
            : ['sinks' => array_map(static fn(?array $p): array => $p ?? OutputFile::IGNORED, $positions)];
    }

    /** The records to skip are the same for every sink, so one that cannot continue decides for all. */
    #[\Override]
    public function canResume(array $position): bool
    {
        $sinks = $this->uniqueSinks();

        return ($position === [] || count(self::positionsOf($position)) === count($sinks))
            && array_all($sinks, static fn(Sink $s, int $i): bool => !$s instanceof CheckpointAwareSink || $s->canResume(self::positionsOf($position)[$i] ?? []));
    }

    #[\Override]
    public function resume(array $position): void
    {
        foreach ($this->uniqueSinks() as $i => $sink) {
            $sink instanceof CheckpointAwareSink ? $sink->resume(self::positionsOf($position)[$i] ?? []) : $sink->open();
        }
    }

    #[\Override]
    public function restart(array $position): void
    {
        foreach ($this->uniqueSinks() as $i => $sink) {
            $sink instanceof CheckpointAwareSink ? $sink->restart(self::positionsOf($position)[$i] ?? []) : $sink->open();
        }
    }

    #[\Override]
    public function write(DataRecord $record): void
    {
        foreach ($this->routes as ['predicate' => $predicate, 'sink' => $sink]) {
            try {
                $matches = (bool) $predicate($record);
            } catch (\Throwable $e) {
                throw SinkWriteFailedException::forSink($this->name(), $e);
            }

            if ($matches) {
                $sink->write($record);
                return;
            }
        }

        throw UnwritableRecordException::noRouteMatched(sinkName: $this->name(), recordIndex: $record->index());
    }

    #[\Override]
    public function flush(): void
    {
        foreach ($this->uniqueSinks() as $sink) {
            $sink->flush();
        }
    }

    #[\Override]
    public function close(): void
    {
        $failure = null;

        foreach ($this->uniqueSinks() as $sink) {
            try {
                $sink->close();
            } catch (\Throwable $e) {
                $failure ??= $e;
            }
        }

        if ($failure !== null) {
            throw $failure;
        }
    }

    #[\Override]
    public function writtenCount(): int
    {
        return array_sum(array_map(static fn(Sink $s): int => $s->writtenCount(), $this->uniqueSinks()));
    }

    #[\Override]
    public function name(): string
    {
        return 'branch';
    }

    // ── Internal ─────────────────────────────────────────────────────────

    /**
     * @param array<array-key, mixed> $position
     *
     * @return list<array<array-key, mixed>>
     */
    private static function positionsOf(array $position): array
    {
        $sinks = $position['sinks'] ?? null;

        return is_array($sinks) ? array_map(static fn(mixed $p): array => is_array($p) ? $p : [], array_values($sinks)) : [];
    }

    /** @return list<Sink> */
    private function uniqueSinks(): array
    {
        $unique = [];

        foreach ($this->routes as ['sink' => $sink]) {
            $unique[spl_object_id($sink)] = $sink;
        }

        return array_values($unique);
    }
}
