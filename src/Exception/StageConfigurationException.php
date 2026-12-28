<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Exception;

use KaririCode\DataFlow\Enum\ErrorKind;
use KaririCode\Exception\ConfigurationException;

/**
 * A stage, or the bridge of a stage, built with settings or collaborators
 * that break a rule.
 *
 * Each named constructor states one rule in a fixed text; the stage is
 * `$stageName`. A collaborator that returns the wrong thing is named by the
 * type it returned, `$returnedType`, never by the value (E-047).
 *
 * One final class per failure (Specification 4.8.1 §8.4, ADR-022): family
 * Configuration, kind Configuration, code 5112
 * (DfCode::StageMisconfigured). It implements StageException, so one catch
 * takes every failure of the component.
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
 * use KaririCode\DataFlow\Core\Stage\LimitStage;
 * use KaririCode\DataFlow\Exception\StageConfigurationException;
 *
 * try {
 *     new LimitStage(0, 'first');
 * } catch (StageConfigurationException $e) {
 *     $refused = $e;
 * }
 * assert(isset($refused) && $refused->stageName === 'first');
 * ```
 *
 * References: Spec V4.3.3 §8.4; KaririCode Specification 4.8.1 §8.4,
 * E-047, E-073, E-074; ADR-018, ADR-021, ADR-022.
 *
 * @since 8.0.0
 *
 * @api
 */
final class StageConfigurationException extends ConfigurationException implements StageException
{
    /** How the failure classifies beside its family (Spec V4.3 §8.1). */
    public private(set) ErrorKind $kind = ErrorKind::Configuration;

    /** The stage the rule concerns. */
    public private(set) string $stageName = '';

    /** The least value the setting accepts, when the rule is a bound. */
    public private(set) ?int $minimum = null;

    /** The type a collaborator returned, when the rule is about it. */
    public private(set) ?string $returnedType = null;

    /** The decorator that cannot wrap the stage, for undecoratable(). */
    public private(set) ?string $decorator = null;

    /**
     * The fields the rule names: the aggregation outputs that collide.
     *
     * @var list<string>
     */
    public private(set) array $fields = [];

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: DfCode::StageMisconfigured, message: $message, previous: $previous);
    }

    public static function undecoratable(string $decorator, string $stageName): self
    {
        $failure = new self('Stage ' . self::quote($decorator) . ' cannot decorate ' . self::quote($stageName) . ': buffering and expanding stages lose their capability behind a decorator and would drop records.');
        $failure->stageName = $stageName;
        $failure->decorator = $decorator;

        return $failure;
    }

    public static function limitBelowOne(string $stageName): self
    {
        $failure = new self('Stage ' . self::quote($stageName) . ' misconfigured: the limit must be at least 1.');
        $failure->stageName = $stageName;
        $failure->minimum = 1;

        return $failure;
    }

    public static function capacityBelowOne(string $stageName): self
    {
        $failure = new self('Stage ' . self::quote($stageName) . ' misconfigured: the capacity must be at least 1.');
        $failure->stageName = $stageName;
        $failure->minimum = 1;

        return $failure;
    }

    public static function noDeduplicationField(string $stageName): self
    {
        $failure = new self('Stage ' . self::quote($stageName) . ' misconfigured: at least one field is required.');
        $failure->stageName = $stageName;

        return $failure;
    }

    public static function expandOnly(string $stageName): self
    {
        $failure = new self('Stage ' . self::quote($stageName) . ' misconfigured: FlatMapStage emits N records per input and must be driven through expand() (BatchPipeline does this); process() would drop records.');
        $failure->stageName = $stageName;

        return $failure;
    }

    public static function noGroupKey(string $stageName): self
    {
        $failure = new self('Stage ' . self::quote($stageName) . ' misconfigured: at least one non-empty group key field is required.');
        $failure->stageName = $stageName;

        return $failure;
    }

    public static function aggregationNotAnAggregation(string $stageName): self
    {
        $failure = new self('Stage ' . self::quote($stageName) . ' misconfigured: aggregations must implement Aggregation.');
        $failure->stageName = $stageName;

        return $failure;
    }

    /**
     * @param list<string> $fields
     */
    public static function aggregationOutputsCollide(string $stageName, array $fields): self
    {
        $failure = new self('Stage ' . self::quote($stageName) . ' misconfigured: the aggregation output fields ' . implode(', ', array_map(self::quote(...), $fields)) . ' collide.');
        $failure->stageName = $stageName;
        $failure->fields = $fields;

        return $failure;
    }

    public static function validatorResultUnsupported(string $stageName, mixed $result): self
    {
        $failure = new self('Stage ' . self::quote($stageName) . ' misconfigured: the validator must return bool, string or array.');
        $failure->stageName = $stageName;
        $failure->returnedType = get_debug_type($result);

        return $failure;
    }

    public static function circuitBreakerResultUnsupported(string $stageName, mixed $result): self
    {
        $failure = new self('Stage ' . self::quote($stageName) . ' misconfigured: the circuit breaker must return the result of the guarded callable.');
        $failure->stageName = $stageName;
        $failure->returnedType = get_debug_type($result);

        return $failure;
    }

    public static function mapperMethodMissing(string $stageName): self
    {
        $failure = new self('Stage ' . self::quote($stageName) . ' misconfigured: the mapper must expose map(object $source, string $targetClass).');
        $failure->stageName = $stageName;

        return $failure;
    }

    public static function mapperTargetClassMissing(string $stageName): self
    {
        $failure = new self('Stage ' . self::quote($stageName) . ' misconfigured: an existing target class is required; to turn objects into arrays use ObjectNormalizerBridge::extract().');
        $failure->stageName = $stageName;

        return $failure;
    }

    public static function mapperResultUnsupported(string $stageName, mixed $result): self
    {
        $failure = new self('Stage ' . self::quote($stageName) . ' misconfigured: map() must return the target class or a result exposing $target.');
        $failure->stageName = $stageName;
        $failure->returnedType = get_debug_type($result);

        return $failure;
    }

    public static function normalizerMethodMissing(string $stageName, string $method): self
    {
        $failure = new self('Stage ' . self::quote($stageName) . ' misconfigured: the normalizer must expose ' . $method . '(array $data, array $rules).');
        $failure->stageName = $stageName;

        return $failure;
    }

    public static function denormalizerMissing(string $stageName): self
    {
        $failure = new self('Stage ' . self::quote($stageName) . ' misconfigured: the normalizer must expose denormalize(array $data, string $class), and the class must exist.');
        $failure->stageName = $stageName;

        return $failure;
    }

    public static function objectNormalizerMissing(string $stageName): self
    {
        $failure = new self('Stage ' . self::quote($stageName) . ' misconfigured: the normalizer must expose normalize(object $object).');
        $failure->stageName = $stageName;

        return $failure;
    }

    public static function normalizerResultUnsupported(string $stageName, mixed $result): self
    {
        $failure = new self('Stage ' . self::quote($stageName) . ' misconfigured: the normalizer must return an array from extract() and an object of the class from hydrate().');
        $failure->stageName = $stageName;
        $failure->returnedType = get_debug_type($result);

        return $failure;
    }

    public static function bridgeResultUnsupported(string $stageName, string $method, string $field, mixed $result): self
    {
        $failure = new self('Stage ' . self::quote($stageName) . ' misconfigured: ' . $method . '() must return an array or a result exposing $' . $field . '.');
        $failure->stageName = $stageName;
        $failure->returnedType = get_debug_type($result);

        return $failure;
    }

    public static function processorMethodMissing(string $stageName): self
    {
        $failure = new self('Stage ' . self::quote($stageName) . ' misconfigured: the processor must expose process(mixed $input): mixed.');
        $failure->stageName = $stageName;

        return $failure;
    }

    public static function sanitizerMethodMissing(string $stageName): self
    {
        $failure = new self('Stage ' . self::quote($stageName) . ' misconfigured: the sanitizer must expose sanitize(array $data, array $rules).');
        $failure->stageName = $stageName;

        return $failure;
    }

    public static function transformerMethodMissing(string $stageName): self
    {
        $failure = new self('Stage ' . self::quote($stageName) . ' misconfigured: the transformer must expose transform(array $data, array $rules).');
        $failure->stageName = $stageName;

        return $failure;
    }

    public static function validatorMethodMissing(string $stageName): self
    {
        $failure = new self('Stage ' . self::quote($stageName) . ' misconfigured: the validator must expose validate(array $data, array $rules).');
        $failure->stageName = $stageName;

        return $failure;
    }

    public static function validatorResultUnreadable(string $stageName, mixed $result): self
    {
        $failure = new self('Stage ' . self::quote($stageName) . ' misconfigured: validate() must return a result exposing $isValid or isValid().');
        $failure->stageName = $stageName;
        $failure->returnedType = get_debug_type($result);

        return $failure;
    }
}
