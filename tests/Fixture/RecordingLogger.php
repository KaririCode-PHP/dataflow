<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Fixture;

use Psr\Log\AbstractLogger;

/** PSR-3 logger that keeps every entry as [level, message, context]. */
final class RecordingLogger extends AbstractLogger
{
    /** @var list<array{string, string, array<array-key, mixed>}> */
    public array $records = [];

    /** @param array<array-key, mixed> $context */
    #[\Override]
    public function log($level, string|\Stringable $message, array $context = []): void
    {
        $this->records[] = [(string) $level, (string) $message, $context];
    }
}
