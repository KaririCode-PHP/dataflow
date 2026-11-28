<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Fixture;

use Psr\EventDispatcher\EventDispatcherInterface;

/** PSR-14 dispatcher that keeps every event it receives. */
final class RecordingDispatcher implements EventDispatcherInterface
{
    /** @var list<object> */
    public array $events = [];

    #[\Override]
    public function dispatch(object $event): object
    {
        $this->events[] = $event;

        return $event;
    }

    /** @return list<class-string> */
    public function classes(): array
    {
        return array_map(static fn(object $event): string => $event::class, $this->events);
    }
}
