<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Exception;

use KaririCode\DataFlow\Enum\ErrorKind;
use KaririCode\Exception\ConfigurationException;

/**
 * A pipeline, its policies, its schema or its result built with settings
 * that break a rule.
 *
 * Each named constructor states one rule in a fixed text. The pipeline or
 * the part the rule concerns is `$subject`: a pipeline name, or
 * `execution`, `recovery`, `schema`, `result` or `trace`.
 *
 * One final class per failure (Specification 4.8.1 §8.4, ADR-022): family
 * Configuration, kind Configuration, code 5104
 * (DfCode::PipelineMisconfigured). It implements PipelineException, so one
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
 * use KaririCode\DataFlow\Configuration\ExecutionPolicy;
 * use KaririCode\DataFlow\Exception\PipelineConfigurationException;
 *
 * try {
 *     new ExecutionPolicy(flushIntervalMs: 0);
 * } catch (PipelineConfigurationException $e) {
 *     $refused = $e;
 * }
 * assert(isset($refused) && $refused->subject === 'execution');
 * ```
 *
 * References: Spec V4.3.3 §8.4; KaririCode Specification 4.8.1 §8.4,
 * E-047, E-073, E-074; ADR-018, ADR-021, ADR-022.
 *
 * @since 8.0.0
 *
 * @api
 */
final class PipelineConfigurationException extends ConfigurationException implements PipelineException
{
    /** How the failure classifies beside its family (Spec V4.3 §8.1). */
    public private(set) ErrorKind $kind = ErrorKind::Configuration;

    /** The pipeline, or the part of it, the rule concerns. */
    public private(set) string $subject = '';

    /** The least value the setting accepts, when the rule is a bound. */
    public private(set) ?int $minimum = null;

    /** The schema column whose default breaks its type, for invalidColumnDefault(). */
    public private(set) ?string $column = null;

    /** The type the default of that column must have, for invalidColumnDefault(). */
    public private(set) ?string $type = null;

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: DfCode::PipelineMisconfigured, message: $message, previous: $previous);
    }

    public static function flushIntervalBelowOne(string $subject): self
    {
        $failure = new self('Pipeline ' . self::quote($subject) . ' misconfigured: the flush interval must be at least 1 ms.');
        $failure->subject = $subject;
        $failure->minimum = 1;

        return $failure;
    }

    public static function deadLetterCapacityNegative(string $subject): self
    {
        $failure = new self('Pipeline ' . self::quote($subject) . ' misconfigured: the dead-letter capacity must be at least 0.');
        $failure->subject = $subject;
        $failure->minimum = 0;

        return $failure;
    }

    public static function observersNotAList(string $subject): self
    {
        $failure = new self('Pipeline ' . self::quote($subject) . ' misconfigured: observers must be a list of PipelineObserver instances.');
        $failure->subject = $subject;

        return $failure;
    }

    public static function stagesNotAList(string $subject): self
    {
        $failure = new self('Pipeline ' . self::quote($subject) . ' misconfigured: stages must be a list of Stage instances.');
        $failure->subject = $subject;

        return $failure;
    }

    public static function checkpointWithBufferingStage(string $subject): self
    {
        $failure = new self('Pipeline ' . self::quote($subject) . ' misconfigured: checkpointing cannot be combined with a BufferingStage (GroupBy/Sort): a resumed run would aggregate a partial dataset.');
        $failure->subject = $subject;

        return $failure;
    }

    public static function checkpointWithXmlSink(string $subject): self
    {
        $failure = new self('Pipeline ' . self::quote($subject) . ' misconfigured: checkpointing cannot be combined with an XmlSink: a resumed run cannot append to an XML document. Write CSV or JSON Lines, or remove the checkpoint.');
        $failure->subject = $subject;

        return $failure;
    }

    public static function invalidColumnDefault(string $column, string $type): self
    {
        $failure = new self('The default of schema column ' . self::quote($column) . ' is not a valid ' . $type . '.');
        $failure->subject = 'schema';
        $failure->column = $column;
        $failure->type = $type;

        return $failure;
    }

    public static function negativeRecordCounts(): self
    {
        $failure = new self('Record counts must be at least 0.');
        $failure->subject = 'result';
        $failure->minimum = 0;

        return $failure;
    }

    public static function malformedTraceId(): self
    {
        $failure = new self('A trace id is 32 lowercase hexadecimal characters and not all zeros (W3C Trace Context).');
        $failure->subject = 'trace';

        return $failure;
    }
}
