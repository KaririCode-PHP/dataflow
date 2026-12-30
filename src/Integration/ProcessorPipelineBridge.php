<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Integration;

use KaririCode\DataFlow\Exception\InvalidRecordException;
use KaririCode\DataFlow\Exception\StageProcessingFailedException;
use KaririCode\DataFlow\Contract\DataRecord;
use KaririCode\DataFlow\Contract\Stage;
use KaririCode\DataFlow\Core\StageResult;
use KaririCode\DataFlow\Exception\StageConfigurationException;
use KaririCode\DataFlow\Exception\StageException;

/**
 * Runs a processor or a kariricode/processor-pipeline Pipeline as a stage.
 *
 * Calls process($payload) once per record, the shape shared by
 * kariricode/contract's Processor and by processor-pipeline V4's Pipeline
 * (`process(mixed $input): mixed`). The returned value becomes the payload.
 * A returned object with getErrors() and getProcessedData() is unwrapped: its
 * errors make the record invalid (DF_5113, Validation) and its processed data
 * becomes the payload. Where it also has a public hasErrors() that needs no
 * argument, and that says false, it has no errors. An exception, such as the
 * Pipeline's PipelineExecutionException, becomes StageException (DF_5111) and
 * follows the ErrorPolicy.
 *
 * Preconditions: the processor exposes process(mixed $input): mixed
 * (DF_5112). The second constructor argument is ignored since 5.0.1.
 *
 * Thread-safety: no state of its own; as safe as the wrapped processor.
 *
 * Side effects: none of its own; the processor's side effects apply.
 *
 * ARFA 1.3 P4 (Protocol Agnosticism).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\ImmutableRecord;
 * use KaririCode\DataFlow\Integration\ProcessorPipelineBridge;
 *
 * $processor = new class {
 *     public function process(mixed $input): mixed
 *     {
 *         return strtolower(trim($input));
 *     }
 * };
 * $stage = new ProcessorPipelineBridge($processor);
 *
 * $result = $stage->process(new ImmutableRecord(0, '  ANA@Example.com '));
 *
 * assert($result->record->payload() === 'ana@example.com');
 * ```
 *
 * References: processor-pipeline V4 SPEC (Pipeline::process); kariricode/contract
 * Processor\Processor.
 *
 * @since 4.0.0
 *
 * @api
 */
final class ProcessorPipelineBridge implements Stage
{
    public function __construct(
        private readonly object $processor,
        private readonly string $stageName = 'processor-pipeline',
    ) {
        if (!method_exists($processor, 'process')) {
            throw StageConfigurationException::processorMethodMissing($stageName);
        }
    }

    #[\Override]
    public function process(DataRecord $record): StageResult
    {
        try {
            $result = $this->processor->process($record->payload());
        } catch (\Throwable $e) {
            throw StageProcessingFailedException::onRecord(stageName: $this->stageName, recordIndex: $record->index(), cause: $e);
        }

        $errors = self::errorsOf($result);

        if ($errors !== []) {
            throw InvalidRecordException::violations(stageName: $this->stageName, recordIndex: $record->index(), violations: self::violations($errors));
        }

        return StageResult::continue($record->withPayload(self::outputOf($result)));
    }

    /** @return array<array-key, mixed> */
    private static function errorsOf(mixed $result): array
    {
        if (!is_object($result) || !method_exists($result, 'getErrors')) {
            return [];
        }

        return self::saysItHasNone($result) ? [] : (array) $result->getErrors();
    }

    /** A hasErrors() that is not public, or that needs an argument, says nothing about the whole result. */
    private static function saysItHasNone(object $result): bool
    {
        if (!method_exists($result, 'hasErrors')) {
            return false;
        }

        $method = new \ReflectionMethod($result, 'hasErrors');

        return $method->isPublic() && $method->getNumberOfRequiredParameters() === 0 && false === $result->hasErrors();
    }

    private static function outputOf(mixed $result): mixed
    {
        return is_object($result) && method_exists($result, 'getProcessedData') ? $result->getProcessedData() : $result;
    }

    /**
     * @param  array<array-key, mixed> $errors
     * @return list<string>
     */
    private static function violations(array $errors): array
    {
        $parts = [];

        foreach ($errors as $field => $messages) {
            $text    = self::text($messages);
            $parts[] = is_string($field) ? "{$field}: {$text}" : $text;
        }

        return $parts;
    }

    private static function text(mixed $messages): string
    {
        if (is_array($messages)) {
            return implode(', ', array_map(strval(...), array_filter($messages, is_scalar(...))));
        }

        return is_scalar($messages) ? (string) $messages : get_debug_type($messages);
    }

    #[\Override]
    public function name(): string
    {
        return $this->stageName;
    }
}
