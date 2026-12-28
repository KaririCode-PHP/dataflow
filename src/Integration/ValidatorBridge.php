<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Integration;

use KaririCode\DataFlow\Exception\InvalidRecordException;
use KaririCode\Contract\Result\ValidationResult;
use KaririCode\DataFlow\Contract\DataRecord;
use KaririCode\DataFlow\Contract\Stage;
use KaririCode\DataFlow\Core\StageResult;
use KaririCode\DataFlow\Enum\ErrorPolicy;
use KaririCode\DataFlow\Exception\StageConfigurationException;

/**
 * Stage adapter for kariricode/validator rule sets (duck-typed, ADR-008).
 *
 * Calls validate($payload, $rules). A kariricode/contract ValidationResult
 * (validator 3.2 and later) is read through `$isValid` and `$errors`;
 * any other result must expose isValid(). Failure reasons are built from the kariricode/validator API
 * (failedFields() + errorsFor($field) → ValidationError::$message) and
 * fall back to getErrors() for other engines. A non-array payload is
 * invalid: validation is never bypassed silently.
 *
 * $onFailure applies to invalid records and to engine exceptions; Fail
 * halts the run (DF_5110) regardless of the pipeline ErrorPolicy.
 *
 * Preconditions: the engine exposes validate(array $data, array $rules)
 * (DF_5112).
 *
 * Thread-safety: no state of its own; the wrapped engine decides its own
 * thread-safety.
 *
 * Side effects: none of its own; the engine's side effects apply.
 *
 * ARFA 1.3 P2 (Reactive Flow Composition), P4 (Protocol Agnosticism).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\ImmutableRecord;
 * use KaririCode\DataFlow\Enum\StageOutcome;
 * use KaririCode\DataFlow\Integration\ValidatorBridge;
 *
 * $validator = new class {
 *     public function validate(array $data, array $rules): object
 *     {
 *         $errors = str_contains($data['email'], '@') ? [] : ['email' => ['is not an address']];
 *         return (object) ['isValid' => $errors === [], 'errors' => $errors];
 *     }
 * };
 * $stage = new ValidatorBridge($validator, ['email' => ['email']]);
 *
 * $result = $stage->process(new ImmutableRecord(0, ['email' => 'ana']));
 *
 * assert($result->outcome === StageOutcome::DeadLetter);
 * assert(str_contains((string) $result->reason, 'email: is not an address'));
 * ```
 *
 * References: SPEC-001 §15 (ecosystem bridges); ADR-008.
 *
 * @since 4.0.0
 *
 * @api
 */
final class ValidatorBridge implements Stage
{
    /**
     * @param array<string, list<string>> $fieldRules
     */
    public function __construct(
        private readonly object      $validator,
        private readonly array       $fieldRules = [],
        private readonly ErrorPolicy $onFailure  = ErrorPolicy::DeadLetter,
        private readonly string      $stageName  = 'validator',
    ) {
        if (!method_exists($validator, 'validate')) {
            throw StageConfigurationException::validatorMethodMissing($stageName);
        }
    }

    #[\Override]
    public function process(DataRecord $record): StageResult
    {
        $payload = $record->payload();

        if (!is_array($payload)) {
            return PolicyRouter::invalid(policy: $this->onFailure, record: $record, error: InvalidRecordException::payloadNotAnArray(stageName: $this->stageName, recordIndex: $record->index(), payload: $payload));
        }

        try {
            $result = $this->validator->validate($payload, $this->fieldRules);
        } catch (\Throwable $e) {
            return PolicyRouter::failure(policy: $this->onFailure, stage: $this->stageName, record: $record, cause: $e);
        }

        if ($result instanceof ValidationResult) {
            return $result->isValid
                ? StageResult::continue($record)
                : PolicyRouter::invalid(policy: $this->onFailure, record: $record, error: InvalidRecordException::violations(stageName: $this->stageName, recordIndex: $record->index(), violations: self::violationsOf($result)));
        }

        if (!is_object($result) || (!property_exists($result, 'isValid') && !method_exists($result, 'isValid'))) {
            throw StageConfigurationException::validatorResultUnreadable($this->stageName, $result);
        }

        return self::isValid($result)
            ? StageResult::continue($record)
            : PolicyRouter::invalid(policy: $this->onFailure, record: $record, error: InvalidRecordException::violations(stageName: $this->stageName, recordIndex: $record->index(), violations: $this->violations($result)));
    }

    #[\Override]
    public function name(): string
    {
        return $this->stageName;
    }

    // ── Internal ─────────────────────────────────────────────────────────

    /**
     * Every message of a kariricode/contract ValidationResult, grouped by field in the order the rules ran.
     *
     * @return list<string>
     */
    private static function violationsOf(ValidationResult $result): array
    {
        $messages = [];

        foreach ($result->errors as $error) {
            $messages[$error->field][] = $error->message;
        }

        $parts = [];

        foreach ($messages as $field => $texts) {
            $parts[] = $field . ': ' . implode(', ', $texts);
        }

        return $parts === [] ? ['validation failed'] : $parts;
    }

    /** Spec V4.3.3 E-042 property ($isValid) first, then the pre-4.3 method. */
    private static function isValid(object $result): bool
    {
        return (bool) (property_exists($result, 'isValid') ? $result->isValid : $result->isValid());
    }

    /** @return array<array-key, mixed> */
    private static function errorsOf(object $result): array
    {
        $errors = match (true) {
            property_exists($result, 'errors')   => $result->errors,
            method_exists($result, 'getErrors')  => $result->getErrors(),
            default                              => [],
        };

        return is_array($errors) ? $errors : [];
    }

    /** @return list<string> */
    private function violations(object $result): array
    {
        $parts = method_exists($result, 'failedFields') && method_exists($result, 'errorsFor')
            ? $this->describeByField($result)
            : $this->describeErrors(self::errorsOf($result));

        return $parts === [] ? ['validation failed'] : $parts;
    }

    /** @return list<string> */
    private function describeByField(object $result): array
    {
        $parts = [];

        foreach ((array) $result->failedFields() as $field) {
            if (is_string($field)) {
                $parts[] = $field . ': ' . $this->messagesOf((array) $result->errorsFor($field));
            }
        }

        return $parts;
    }

    /**
     * @param  array<array-key, mixed> $errors
     * @return list<string>
     */
    private function describeErrors(array $errors): array
    {
        $parts = [];

        foreach ($errors as $field => $messages) {
            $text    = $this->messagesOf(is_array($messages) ? $messages : [$messages]);
            $parts[] = is_string($field) ? "{$field}: {$text}" : $text;
        }

        return $parts;
    }

    /** @param array<array-key, mixed> $messages */
    private function messagesOf(array $messages): string
    {
        return implode(', ', array_map($this->messageOf(...), $messages));
    }

    private function messageOf(mixed $error): string
    {
        if (is_string($error)) {
            return $error;
        }

        $message = is_object($error) && isset($error->message) ? $error->message : null;

        if (is_string($message)) {
            return $message;
        }

        return $error instanceof \Stringable ? (string) $error : get_debug_type($error);
    }
}
