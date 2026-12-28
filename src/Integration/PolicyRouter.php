<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Integration;

use KaririCode\DataFlow\Exception\StageProcessingFailedException;
use KaririCode\DataFlow\Exception\StageFailedException;
use KaririCode\DataFlow\Contract\DataRecord;
use KaririCode\DataFlow\Core\FailureDetail;
use KaririCode\DataFlow\Core\StageResult;
use KaririCode\DataFlow\Enum\ErrorPolicy;
use KaririCode\DataFlow\Exception\InvalidRecordException;
use KaririCode\DataFlow\Exception\PipelineException;
use KaririCode\DataFlow\Exception\StageConfigurationException;
use KaririCode\DataFlow\Exception\StageException;

/**
 * Maps a bridge-level ErrorPolicy onto a StageResult or a halt.
 *
 * Shared by the rule-engine bridges (validator, sanitizer, transformer,
 * normalizer, mapper) so the three policies mean the same everywhere:
 * Fail halts the run with PipelineException (DF_5110) regardless of the
 * pipeline policy; Skip and DeadLetter produce the matching outcome.
 *
 * Preconditions: none; static helpers without state.
 *
 * Thread-safety: stateless static functions; safe from any context.
 *
 * Side effects: none.
 *
 * ARFA 1.3 P2 (Reactive Flow Composition).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\ImmutableRecord;
 * use KaririCode\DataFlow\Enum\ErrorPolicy;
 * use KaririCode\DataFlow\Enum\StageOutcome;
 * use KaririCode\DataFlow\Integration\PolicyRouter;
 *
 * $record = new ImmutableRecord(0, ['total' => 'abc']);
 * $cause = new RuntimeException('not a number');
 *
 * // what a bridge of yours calls when its engine throws
 * $result = PolicyRouter::failure(ErrorPolicy::DeadLetter, 'parse-total', $record, $cause);
 *
 * assert($result->outcome === StageOutcome::DeadLetter);
 * assert(str_starts_with((string) $result->reason, '[DF_5111]'));
 * assert(PolicyRouter::payloadOf((object) ['data' => [1]], 'x', 'run') === [1]);
 * ```
 *
 * References: SPEC-001 §15 (ecosystem bridges); ADR-010.
 *
 * @since 4.2.0
 *
 * @api
 */
final class PolicyRouter
{
    private function __construct() {}

    /** Route a record whose engine call threw. */
    public static function failure(ErrorPolicy $policy, string $stage, DataRecord $record, \Throwable $cause): StageResult
    {
        $error = $cause instanceof StageException
            ? $cause
            : StageProcessingFailedException::onRecord(stageName: $stage, recordIndex: $record->index(), cause: $cause);

        return self::route(policy: $policy, stage: $stage, record: $record, error: $error);
    }

    /** Route a record the engine reported as invalid, with the rule it broke. */
    public static function invalid(ErrorPolicy $policy, DataRecord $record, InvalidRecordException $error): StageResult
    {
        return self::route(policy: $policy, stage: $error->stageName, record: $record, error: $error);
    }

    private static function route(ErrorPolicy $policy, string $stage, DataRecord $record, StageException $error): StageResult
    {
        return match ($policy) {
            ErrorPolicy::Fail       => throw StageFailedException::halted($stage, $error),
            ErrorPolicy::Skip       => StageResult::skip($record, FailureDetail::of($error)),
            ErrorPolicy::DeadLetter => StageResult::deadLetter($record, FailureDetail::of($error)),
        };
    }

    /**
     * Payload produced by a rule engine, in every shape the ecosystem ships.
     *
     * Accepted, in order: an array; the 4.x result property ($field, e.g.
     * sanitizedData); its pre-4.x getter (getSanitizedData()); getData().
     *
     * @return array<array-key, mixed>
     * @throws StageException DF_5112 when the result shape is not recognised
     */
    public static function payloadOf(mixed $result, string $stage, string $method, string $field = 'data'): array
    {
        if (is_array($result)) {
            return $result;
        }

        if (is_object($result)) {
            foreach (self::readers($field) as $read) {
                $data = $read($result);

                if (is_array($data)) {
                    return $data;
                }
            }
        }

        throw StageConfigurationException::bridgeResultUnsupported(stageName: $stage, method: $method, field: $field, result: $result);
    }

    /** @return list<\Closure(object): mixed> */
    private static function readers(string $field): array
    {
        $getter = 'get' . ucfirst($field);

        return [
            static fn(object $r): mixed => property_exists($r, $field) ? $r->{$field} : null,
            static fn(object $r): mixed => method_exists($r, $getter) ? $r->{$getter}() : null,
            static fn(object $r): mixed => method_exists($r, 'getData') ? $r->getData() : null,
        ];
    }
}
