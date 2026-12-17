<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Integration;

use KaririCode\DataFlow\Contract\DataRecord;
use KaririCode\DataFlow\Core\StageResult;
use KaririCode\DataFlow\Enum\ErrorPolicy;
use KaririCode\DataFlow\Exception\PipelineException;
use KaririCode\DataFlow\Exception\PipelineRuntimeException;
use KaririCode\DataFlow\Exception\StageConfigurationException;
use KaririCode\DataFlow\Exception\StageException;
use KaririCode\DataFlow\Exception\StageRuntimeException;
use KaririCode\DataFlow\Exception\StageValidationException;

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
 *    return PolicyRouter::invalid($this->onFailure, $this->stageName, $record, $reason);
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
            : StageRuntimeException::processingFailed(stageName: $stage, recordIndex: $record->index(), cause: $cause);

        return self::route(policy: $policy, stage: $stage, record: $record, error: $error);
    }

    /** Route a record the engine reported as invalid. */
    public static function invalid(ErrorPolicy $policy, string $stage, DataRecord $record, string $reason): StageResult
    {
        return self::route(policy: $policy, stage: $stage, record: $record, error: StageValidationException::recordInvalid(stageName: $stage, recordIndex: $record->index(), reason: $reason));
    }

    private static function route(ErrorPolicy $policy, string $stage, DataRecord $record, StageException $error): StageResult
    {
        return match ($policy) {
            ErrorPolicy::Fail       => throw PipelineRuntimeException::stageFailed($stage, $error),
            ErrorPolicy::Skip       => StageResult::skip($record, $error->getMessage()),
            ErrorPolicy::DeadLetter => StageResult::deadLetter($record, $error->getMessage()),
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

        throw StageConfigurationException::invalidConfiguration(
            $stage,
            "{$method}() returned " . get_debug_type($result) . "; expected an array or a result exposing \${$field}",
        );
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
