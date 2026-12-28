<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Exception;

use KaririCode\DataFlow\Enum\ErrorKind;
use KaririCode\Exception\ConfigurationException;

/**
 * A sink, its XML layout or its routes, built with settings that break a
 * rule.
 *
 * Each named constructor states one rule in a fixed text; the sink, or the
 * settings the rule concerns (`xml`, `branch`), is `$subject`.
 *
 * One final class per failure (Specification 4.8.1 §8.4, ADR-022): family
 * Configuration, kind Configuration, code 5132 (DfCode::SinkMisconfigured).
 * It implements SinkException, so one catch takes every failure of the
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
 * use KaririCode\DataFlow\Configuration\XmlLayout;
 * use KaririCode\DataFlow\Enum\ErrorKind;
 * use KaririCode\DataFlow\Exception\SinkConfigurationException;
 *
 * try {
 *     new XmlLayout(rootElement: '');
 * } catch (SinkConfigurationException $e) {
 *     $refused = $e;
 * }
 * assert(isset($refused) && $refused->kind === ErrorKind::Configuration);
 * ```
 *
 * References: Spec V4.3.3 §8.4; KaririCode Specification 4.8.1 §8.4,
 * E-047, E-073, E-074; ADR-018, ADR-021, ADR-022.
 *
 * @since 8.0.0
 *
 * @api
 */
final class SinkConfigurationException extends ConfigurationException implements SinkException
{
    /** How the failure classifies beside its family (Spec V4.3 §8.1). */
    public private(set) ErrorKind $kind = ErrorKind::Configuration;

    /** The sink, or the settings, the rule concerns. */
    public private(set) string $subject = '';

    /** The position of the route, for routeMalformed(). */
    public private(set) ?int $position = null;

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: DfCode::SinkMisconfigured, message: $message, previous: $previous);
    }

    public static function xmlLayoutNamesEmpty(): self
    {
        $failure = new self('The XML layout is invalid: root and record element names must not be empty.');
        $failure->subject = 'xml';

        return $failure;
    }

    public static function noRoute(): self
    {
        $failure = new self('The branch sink is misconfigured: at least one route is required.');
        $failure->subject = 'branch';

        return $failure;
    }

    public static function routeMalformed(int $position): self
    {
        $failure = new self("The branch sink is misconfigured: pair #{$position} must be [callable, Sink].");
        $failure->subject = 'branch';
        $failure->position = $position;

        return $failure;
    }

    public static function xmlWriterMissing(string $sinkName): self
    {
        $failure = new self('Sink ' . self::quote($sinkName) . ' misconfigured: ext-xmlwriter is required.');
        $failure->subject = $sinkName;

        return $failure;
    }

    public static function appendUnsupported(string $sinkName): self
    {
        $failure = new self('Sink ' . self::quote($sinkName) . ' misconfigured: SaveMode::Append is not supported; use Overwrite or write a new file and merge externally.');
        $failure->subject = $sinkName;

        return $failure;
    }

    public static function invalidRootElement(string $sinkName, ?\Throwable $previous = null): self
    {
        $failure = new self('Sink ' . self::quote($sinkName) . ' misconfigured: the root element name is not a valid XML name.', $previous);
        $failure->subject = $sinkName;

        return $failure;
    }
}
