<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Exception;

use KaririCode\DataFlow\Enum\ErrorKind;
use KaririCode\Exception\ValidationException;

/**
 * A record the source or the schema rejected, which the Fail error policy
 * turns into the failure of the run.
 *
 * The record is `$recordIndex`; `$origin` is the source that rejected it or
 * `schema`. A record its source rejected keeps the reason the source gave
 * in `$deadLetterReason`; a record that breaks the schema names the fields
 * in `$fields`.
 *
 * One final class per failure (Specification 4.8.1 §8.4, ADR-022): family
 * Validation, kind Validation, code 5106 (DfCode::RecordRejected). It
 * implements PipelineException, so one catch takes every failure of the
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
 * use KaririCode\DataFlow\Core\Schema\PipelineSchema;
 * use KaririCode\DataFlow\Core\Schema\SchemaType;
 * use KaririCode\DataFlow\Core\Sink\NullSink;
 * use KaririCode\DataFlow\Core\Source\ArraySource;
 * use KaririCode\DataFlow\DataFlow;
 * use KaririCode\DataFlow\Enum\ErrorPolicy;
 * use KaririCode\DataFlow\Exception\RecordRejectedException;
 *
 * $pipeline = DataFlow::pipeline()
 *     ->from(new ArraySource([['name' => 'Ana']]))
 *     ->withSchema(PipelineSchema::define()->column('email', SchemaType::String))
 *     ->into(new NullSink())
 *     ->onError(ErrorPolicy::Fail);
 * try {
 *     $pipeline->run();
 * } catch (RecordRejectedException $e) {
 *     $refused = $e;
 * }
 * assert(isset($refused) && $refused->recordIndex === 0 && $refused->fields === ['email']);
 * ```
 *
 * References: Spec V4.3.3 §8.4; KaririCode Specification 4.8.1 §8.4,
 * E-047, E-073, E-074; ADR-018, ADR-021, ADR-022.
 *
 * @since 8.0.0
 *
 * @api
 */
final class RecordRejectedException extends ValidationException implements PipelineException
{
    /** How the failure classifies beside its family (Spec V4.3 §8.1). */
    public private(set) ErrorKind $kind = ErrorKind::Validation;

    /** The source that rejected the record, or `schema`. */
    public private(set) string $origin = '';

    /** The index of the record in the run. */
    public private(set) int $recordIndex = 0;

    /**
     * The schema fields the record breaks, for bySchema().
     *
     * @var list<string>
     */
    public private(set) array $fields = [];

    /** The reason the source gave when it rejected the record, for bySource(). */
    public private(set) ?string $deadLetterReason = null;

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: DfCode::RecordRejected, message: $message, previous: $previous);
    }

    public static function bySource(string $sourceName, int $recordIndex, ?string $deadLetterReason = null): self
    {
        $failure = new self("Record #{$recordIndex} rejected by source " . self::quote($sourceName) . '.');
        $failure->origin = $sourceName;
        $failure->recordIndex = $recordIndex;
        $failure->deadLetterReason = $deadLetterReason;

        return $failure;
    }

    /**
     * @param list<string> $fields
     */
    public static function bySchema(int $recordIndex, array $fields): self
    {
        $failure = new self("Record #{$recordIndex} breaks the schema on " . implode(', ', array_map(self::quote(...), $fields)) . '.');
        $failure->origin = 'schema';
        $failure->recordIndex = $recordIndex;
        $failure->fields = $fields;

        return $failure;
    }
}
