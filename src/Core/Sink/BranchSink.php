<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core\Sink;

use KaririCode\DataFlow\Contract\DataRecord;
use KaririCode\DataFlow\Contract\DeadLetterRoutingSink;
use KaririCode\DataFlow\Contract\Sink;
use KaririCode\DataFlow\Exception\SinkConfigurationException;
use KaririCode\DataFlow\Exception\SinkException;
use KaririCode\DataFlow\Exception\SinkRuntimeException;
use KaririCode\DataFlow\Exception\SinkValidationException;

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
 *    BranchSink::validInvalid(new CsvSink('ok.csv'), new JsonSink('dead-letters.jsonl'))
 *    BranchSink::pairs([
 *        [fn(DataRecord $r): bool => $r->payload()['country'] === 'BR', $brSink],
 *        [fn(DataRecord $r): bool => true, $otherSink],
 *    ])
 *
 * References: Enterprise Integration Patterns, Content-Based Router.
 *
 * @see https://www.enterpriseintegrationpatterns.com/patterns/messaging/ContentBasedRouter.html
 * @since 4.1.0
 *
 * @api
 */
final class BranchSink implements DeadLetterRoutingSink
{
    /**
     * @param list<array{predicate: \Closure(DataRecord): mixed, sink: Sink}> $routes
     */
    private function __construct(
        private readonly array $routes,
        private readonly bool $routeDeadLetters,
    ) {
        if ($routes === []) {
            throw SinkConfigurationException::invalidConfiguration('branch', 'at least one route is required');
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
                throw SinkConfigurationException::invalidConfiguration('branch', "pair #{$position} must be [callable, Sink]");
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

    #[\Override]
    public function write(DataRecord $record): void
    {
        foreach ($this->routes as ['predicate' => $predicate, 'sink' => $sink]) {
            try {
                $matches = (bool) $predicate($record);
            } catch (\Throwable $e) {
                throw SinkRuntimeException::writeFailed($this->name(), $e);
            }

            if ($matches) {
                $sink->write($record);
                return;
            }
        }

        throw SinkValidationException::recordRejected(sinkName: $this->name(), recordIndex: $record->index(), reason: 'no branch predicate matched and no fallback route is configured');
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
