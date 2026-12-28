<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Exception;

use KaririCode\DataFlow\Enum\ErrorKind;
use KaririCode\Exception\ConfigurationException;

/**
 * A write to a sink that is not open.
 *
 * Call open() first; the sink is `$sinkName`.
 *
 * One final class per failure (Specification 4.8.1 §8.4, ADR-022): family
 * Configuration, kind StateGuard, code 5134 (DfCode::SinkNotOpen). It
 * implements SinkException, so one catch takes every failure of the
 * component.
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
 * use KaririCode\DataFlow\Core\Sink\CsvSink;
 * use KaririCode\DataFlow\Exception\SinkNotOpenException;
 *
 * $sink = new CsvSink('orders.csv');
 * try {
 *     $sink->write(new ImmutableRecord(0, ['id' => 1]));
 * } catch (SinkNotOpenException $e) {
 *     $refused = $e;
 * }
 * assert(isset($refused) && $refused->sinkName === 'csv:orders.csv');
 * ```
 *
 * References: Spec V4.3.3 §8.4; KaririCode Specification 4.8.1 §8.4,
 * E-047, E-073, E-074; ADR-018, ADR-021, ADR-022.
 *
 * @since 8.0.0
 *
 * @api
 */
final class SinkNotOpenException extends ConfigurationException implements SinkException
{
    /** How the failure classifies beside its family (Spec V4.3 §8.1). */
    public private(set) ErrorKind $kind = ErrorKind::StateGuard;

    /** The sink that is not open. */
    public private(set) string $sinkName = '';

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: DfCode::SinkNotOpen, message: $message, previous: $previous);
    }

    public static function named(string $sinkName): self
    {
        $failure = new self('Sink ' . self::quote($sinkName) . ' is not open; call open() first (see isOpen()).');
        $failure->sinkName = $sinkName;

        return $failure;
    }
}
