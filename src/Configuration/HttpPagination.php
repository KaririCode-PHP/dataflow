<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Configuration;

use KaririCode\DataFlow\Exception\SourceConfigurationException;

/**
 * How HttpSource walks pages: page-number or cursor extraction, with a page cap.
 *
 * At most one strategy is set; without one, a single page is read. The
 * source aborts when a page number does not advance or a cursor repeats.
 *
 * Preconditions: maxPages >= 1 when set; not both extractors (DF_5123).
 *
 * Thread-safety: immutable; extractors must be pure functions of the body.
 *
 * Side effects: none.
 *
 * ARFA 1.3 P4 (Protocol Agnosticism).
 *
 * Example:
 *
 *    HttpPagination::byCursor(static fn(array $body): ?string => $body['next'] ?? null, maxPages: 100)
 *
 * @since 5.0.0
 *
 * @api
 */
final readonly class HttpPagination
{
    /** @var (\Closure(array<array-key, mixed>, int): ?int)|null */
    public ?\Closure $nextPage;

    /** @var (\Closure(array<array-key, mixed>): ?string)|null */
    public ?\Closure $nextCursor;

    /**
     * @param (callable(array<array-key, mixed>, int): ?int)|null    $nextPage
     * @param (callable(array<array-key, mixed>): ?string)|null      $nextCursor
     */
    public function __construct(
        ?callable $nextPage = null,
        ?callable $nextCursor = null,
        public string $cursorParam = 'cursor',
        public ?int $maxPages = null,
    ) {
        $this->nextPage   = $nextPage === null ? null : $nextPage(...);
        $this->nextCursor = $nextCursor === null ? null : $nextCursor(...);

        if ($nextPage !== null && $nextCursor !== null) {
            throw SourceConfigurationException::invalidConfiguration('http', 'choose page-number or cursor pagination, not both');
        }

        if ($maxPages !== null && $maxPages < 1) {
            throw SourceConfigurationException::invalidConfiguration('http', "maxPages must be >= 1, got {$maxPages}");
        }
    }

    /** @param callable(array<array-key, mixed>, int): ?int $next */
    public static function byPage(callable $next, ?int $maxPages = null): self
    {
        return new self($next, maxPages: $maxPages);
    }

    /** @param callable(array<array-key, mixed>): ?string $next */
    public static function byCursor(callable $next, string $cursorParam = 'cursor', ?int $maxPages = null): self
    {
        return new self(nextPage: null, nextCursor: $next, cursorParam: $cursorParam, maxPages: $maxPages);
    }

    public function reachedLimit(int $pagesRead): bool
    {
        return $this->maxPages !== null && $pagesRead >= $this->maxPages;
    }
}
