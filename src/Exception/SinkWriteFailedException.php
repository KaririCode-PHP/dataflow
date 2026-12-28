<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Exception;

use KaririCode\DataFlow\Enum\ErrorKind;
use KaririCode\Exception\RuntimeException;

/**
 * A sink that failed to write a batch.
 *
 * The failure is the previous exception; the sink is `$sinkName`.
 *
 * One final class per failure (Specification 4.8.1 §8.4, ADR-022): family
 * Runtime, kind Runtime, code 5130 (DfCode::SinkWriteFailed). It implements
 * SinkException, so one catch takes every failure of the component.
 *
 * Preconditions: built only by its named constructors; a message never
 * repeats a value of a record (E-047).
 *
 * Thread-safety: immutable once thrown.
 *
 * Side effects: none.
 *
 * ARFA 1.3 P4 (Protocol Agnosticism): the family, not the transport,
 * classifies the failure.
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\ImmutableRecord;
 * use KaririCode\DataFlow\Core\Sink\ArraySink;
 * use KaririCode\DataFlow\Core\Sink\BranchSink;
 * use KaririCode\DataFlow\Exception\SinkWriteFailedException;
 *
 * $sink = BranchSink::pairs([
 *     [static fn(): bool => throw new RuntimeException('rule service down'), new ArraySink()],
 * ]);
 * try {
 *     $sink->write(new ImmutableRecord(0, ['id' => 1]));
 * } catch (SinkWriteFailedException $e) {
 *     $refused = $e;
 * }
 * assert(isset($refused) && $refused->sinkName === 'branch');
 * ```
 *
 * References: Spec V4.3.3 §8.4; KaririCode Specification 4.8.1 §8.4,
 * E-047, E-073, E-074; ADR-018, ADR-021, ADR-022.
 *
 * @since 8.0.0
 *
 * @api
 */
final class SinkWriteFailedException extends RuntimeException implements SinkException
{
    /** How the failure classifies beside its family (Spec V4.3 §8.1). */
    public private(set) ErrorKind $kind = ErrorKind::Runtime;

    /** The sink that failed. */
    public private(set) string $sinkName = '';

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: DfCode::SinkWriteFailed, message: $message, previous: $previous);
    }

    public static function forSink(string $sinkName, \Throwable $cause): self
    {
        $failure = new self('Sink ' . self::quote($sinkName) . ' write failed.', $cause);
        $failure->sinkName = $sinkName;

        return $failure;
    }
}
