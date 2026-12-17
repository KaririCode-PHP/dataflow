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
 * is called on each open(), so every run gets a fresh generator.
 *
 * Thread-safety: calls its factory for every cursor; the factory decides its
 * own thread-safety.
 *
 * Side effects: open() calls the factory, so whatever the factory does
 * happens then.
 *
 * ARFA 1.3 P2 (Reactive Flow Composition), P4 (Protocol Agnosticism).
 *
 * Example:
 *
 *    new GeneratorSource(function (): \Generator { foreach ($pdo->query($sql) as $row) yield $row; })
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
            throw SourceConfigurationException::invalidConfiguration(
                $this->sourceName,
                'factory must return an iterable, got ' . get_debug_type($produced),
            );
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
