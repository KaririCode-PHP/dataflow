<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Exception;

use KaririCode\DataFlow\Enum\ErrorKind;
use KaririCode\Exception\ConfigurationException;

/**
 * A source, or its CSV, HTTP or throttle settings, built with values that
 * break a rule.
 *
 * Each named constructor states one rule in a fixed text; the source, or
 * the settings the rule concerns (`csv`, `http`, `throttle`), is
 * `$subject`, and a rejected value stays out of the message (E-047).
 *
 * One final class per failure (Specification 4.8.1 §8.4, ADR-022): family
 * Configuration, kind Configuration, code 5123
 * (DfCode::SourceMisconfigured). It implements SourceException, so one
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
 * use KaririCode\DataFlow\Configuration\HttpOptions;
 * use KaririCode\DataFlow\Enum\ErrorKind;
 * use KaririCode\DataFlow\Exception\SourceConfigurationException;
 *
 * try {
 *     new HttpOptions(timeoutSeconds: 0);
 * } catch (SourceConfigurationException $e) {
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
final class SourceConfigurationException extends ConfigurationException implements SourceException
{
    /** How the failure classifies beside its family (Spec V4.3 §8.1). */
    public private(set) ErrorKind $kind = ErrorKind::Configuration;

    /** The source, or the settings, the rule concerns. */
    public private(set) string $subject = '';

    /** The least value the setting accepts, when the rule is a bound. */
    public private(set) ?int $minimum = null;

    /** The type a source factory produced, for factoryNotIterable(). */
    public private(set) ?string $producedType = null;

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: DfCode::SourceMisconfigured, message: $message, previous: $previous);
    }

    public static function csvDialectInvalid(): self
    {
        $failure = new self('The CSV dialect is invalid: separator and enclosure must be distinct single bytes; escape must be empty or one byte.');
        $failure->subject = 'csv';

        return $failure;
    }

    public static function timeoutBelowOne(): self
    {
        $failure = new self('The HTTP options are invalid: timeoutSeconds must be at least 1.');
        $failure->subject = 'http';
        $failure->minimum = 1;

        return $failure;
    }

    public static function headerHasLineBreak(): self
    {
        $failure = new self('The HTTP options are invalid: header names and values must not contain CR or LF.');
        $failure->subject = 'http';

        return $failure;
    }

    public static function paginationAmbiguous(): self
    {
        $failure = new self('The HTTP pagination is invalid: choose page-number or cursor pagination, not both.');
        $failure->subject = 'http';

        return $failure;
    }

    public static function maxPagesBelowOne(): self
    {
        $failure = new self('The HTTP pagination is invalid: maxPages must be at least 1.');
        $failure->subject = 'http';
        $failure->minimum = 1;

        return $failure;
    }

    public static function throttleOutOfRange(): self
    {
        $failure = new self('The throttle policy is invalid: cost must be at least 1 and maxWaitSeconds at least 0.');
        $failure->subject = 'throttle';

        return $failure;
    }

    public static function ttlBelowOne(string $sourceName): self
    {
        $failure = new self('Source ' . self::quote($sourceName) . ' misconfigured: the ttl must be at least 1 second.');
        $failure->subject = $sourceName;
        $failure->minimum = 1;

        return $failure;
    }

    public static function cacheKeyNotDerivable(string $sourceName): self
    {
        $failure = new self('Source ' . self::quote($sourceName) . ' misconfigured: cannot derive a cache key from a source holding closures or resources; pass $cacheKey explicitly.');
        $failure->subject = $sourceName;

        return $failure;
    }

    public static function skipRowsNegative(string $sourceName): self
    {
        $failure = new self('Source ' . self::quote($sourceName) . ' misconfigured: skipRows must be at least 0.');
        $failure->subject = $sourceName;
        $failure->minimum = 0;

        return $failure;
    }

    public static function factoryNotIterable(string $sourceName, mixed $produced): self
    {
        $failure = new self('Source ' . self::quote($sourceName) . ' misconfigured: the factory must return an iterable.');
        $failure->subject = $sourceName;
        $failure->producedType = get_debug_type($produced);

        return $failure;
    }

    public static function schemeUnsupported(string $sourceName): self
    {
        $failure = new self('Source ' . self::quote($sourceName) . ' misconfigured: only http:// and https:// URLs are supported.');
        $failure->subject = $sourceName;

        return $failure;
    }

    public static function hostNotAllowed(string $sourceName): self
    {
        $failure = new self('Source ' . self::quote($sourceName) . ' misconfigured: the host is not in HttpOptions::$allowedHosts.');
        $failure->subject = $sourceName;

        return $failure;
    }

    public static function xmlExtensionsMissing(string $sourceName): self
    {
        $failure = new self('Source ' . self::quote($sourceName) . ' misconfigured: ext-xmlreader and ext-dom are required.');
        $failure->subject = $sourceName;

        return $failure;
    }
}
