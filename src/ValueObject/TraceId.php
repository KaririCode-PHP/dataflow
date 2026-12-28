<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\ValueObject;

use KaririCode\DataFlow\Exception\PipelineConfigurationException;

/**
 * W3C Trace Context trace-id that correlates every signal of one pipeline run.
 *
 * 32 lowercase hexadecimal characters, never all zeros; an invalid id cannot
 * be constructed. Propagate an upstream id with from() so logs, events and
 * metrics of the run join the caller's trace (ARFA P5).
 *
 * Preconditions: from() requires the W3C format; generate() draws 128 bits
 * from random_bytes() (CSPRNG, PHP core).
 *
 * Thread-safety: immutable.
 *
 * Side effects: none beyond reading the CSPRNG in generate().
 *
 * ARFA 1.3 P5 (Continuous Observability).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\ValueObject\TraceId;
 *
 * // the trace-id of an incoming W3C traceparent header
 * $header = '00-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-01';
 *
 * $trace = TraceId::from(explode('-', $header)[1]);
 *
 * assert($trace->value === '4bf92f3577b34da6a3ce929d0e0e4736');
 * assert(!$trace->equals(TraceId::generate()));
 * ```
 *
 * References: W3C Trace Context, trace-id field.
 *
 * @see https://www.w3.org/TR/trace-context/#trace-id
 * @since 5.0.0
 *
 * @api
 */
final readonly class TraceId
{
    private const string INVALID = '00000000000000000000000000000000';

    private function __construct(
        public string $value,
    ) {}

    public static function generate(): self
    {
        do {
            $hex = bin2hex(random_bytes(16));
        } while ($hex === self::INVALID);

        return new self($hex);
    }

    public static function from(string $value): self
    {
        if (preg_match('/^[0-9a-f]{32}$/', $value) !== 1 || $value === self::INVALID) {
            throw PipelineConfigurationException::malformedTraceId();
        }

        return new self($value);
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }
}
