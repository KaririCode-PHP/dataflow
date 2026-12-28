<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Exception;

use KaririCode\DataFlow\Enum\ErrorKind;
use KaririCode\Exception\ConfigurationException;

/**
 * A pipeline built without a sink.
 *
 * The pipeline is `$pipeline`.
 *
 * One final class per failure (Specification 4.8.1 §8.4, ADR-022): family
 * Configuration, kind Configuration, code 5101
 * (DfCode::PipelineMissingSink). It implements PipelineException, so one
 * catch takes every failure of the component.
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
 * use KaririCode\DataFlow\Core\Pipeline\PipelineBuilder;
 * use KaririCode\DataFlow\Core\Source\ArraySource;
 * use KaririCode\DataFlow\Exception\MissingSinkException;
 *
 * $builder = PipelineBuilder::create()->named('export')->from(new ArraySource([]));
 * try {
 *     $builder->build();
 * } catch (MissingSinkException $e) {
 *     $refused = $e;
 * }
 * assert(isset($refused) && $refused->pipeline === 'export');
 * ```
 *
 * `PipelineBuilder::create()->named('export')->from($source)->build()`
 * throws forPipeline('export').
 *
 * References: Spec V4.3.3 §8.4; KaririCode Specification 4.8.1 §8.4,
 * E-047, E-073, E-074; ADR-018, ADR-021, ADR-022.
 *
 * @since 8.0.0
 *
 * @api
 */
final class MissingSinkException extends ConfigurationException implements PipelineException
{
    /** How the failure classifies beside its family (Spec V4.3 §8.1). */
    public private(set) ErrorKind $kind = ErrorKind::Configuration;

    /** The pipeline that has no sink. */
    public private(set) string $pipeline = '';

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: DfCode::PipelineMissingSink, message: $message, previous: $previous);
    }

    public static function forPipeline(string $pipeline): self
    {
        $failure = new self('Pipeline ' . self::quote($pipeline) . ' has no sink configured.');
        $failure->pipeline = $pipeline;

        return $failure;
    }
}
