<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core\Source;

use KaririCode\DataFlow\Contract\Source;
use KaririCode\DataFlow\Core\DataCursor;
use KaririCode\DataFlow\Exception\SourceConfigurationException;

/**
 * Source backed by a factory returning a Generator or any iterable.
 *
 * The factory is invoked on every cursor() call, so each run starts from
 * the beginning. Values that are not DataRecord instances are wrapped in
 * ImmutableRecord with sequential indices by DataCursor.
 *
 * Preconditions: the factory returns an iterable on every call (DF_5123); it
 * is called for each cursor, so every run gets a fresh generator.
 *
 * Thread-safety: calls its factory for every cursor; the factory decides its
 * own thread-safety.
 *
 * Side effects: cursor() calls the factory, so whatever the factory does
 * happens then.
 *
 * ARFA 1.3 P2 (Reactive Flow Composition), P4 (Protocol Agnosticism).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\Sink\ArraySink;
 * use KaririCode\DataFlow\Core\Source\GeneratorSource;
 * use KaririCode\DataFlow\DataFlow;
 *
 * $source = new GeneratorSource(static function (): Generator {
 *     foreach (range(1, 3) as $id) {
 *         yield ['id' => $id];   // one row in memory at a time
 *     }
 * });
 * $sink = new ArraySink();
 * DataFlow::pipeline()->from($source)->into($sink)->run();
 *
 * assert(count($sink->records()) === 3 && $source->count() === null);
 * ```
 *
 * References: SPEC-001 §11 (sources); ADR-002.
 *
 * @since 4.0.0
 *
 * @api
 */
final class GeneratorSource implements Source
{
    /** @var \Closure(): iterable<mixed> */
    private readonly \Closure $factory;

    /** @param callable(): iterable<mixed> $factory */
    public function __construct(
        callable $factory,
        private readonly string $sourceName = 'generator',
        private readonly ?int $totalCount = null,
    ) {
        $this->factory = $factory(...);
    }

    #[\Override]
    public function open(): void {}

    #[\Override]
    public function cursor(): DataCursor
    {
        $produced = ($this->factory)();

        if (!is_iterable($produced)) {
            throw SourceConfigurationException::factoryNotIterable($this->sourceName, $produced);
        }

        $generator = $produced instanceof \Generator
            ? $produced
            : (static function () use ($produced): \Generator {
                foreach ($produced as $item) {
                    yield $item;
                }
            })();

        return new DataCursor($generator);
    }

    #[\Override]
    public function count(): ?int
    {
        return $this->totalCount;
    }

    #[\Override]
    public function close(): void {}

    #[\Override]
    public function name(): string
    {
        return $this->sourceName;
    }
}
