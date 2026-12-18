<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Integration\Regression;

use KaririCode\Contract\Result\SanitizationResult;
use KaririCode\Contract\Result\TransformationResult;
use KaririCode\Contract\Result\ValidationError;
use KaririCode\Contract\Result\ValidationResult;
use KaririCode\DataFlow\Core\ImmutableRecord;
use KaririCode\DataFlow\Enum\ErrorPolicy;
use KaririCode\DataFlow\Enum\StageOutcome;
use KaririCode\DataFlow\Integration\SanitizerBridge;
use KaririCode\DataFlow\Integration\TransformerBridge;
use KaririCode\DataFlow\Integration\ValidatorBridge;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The bridges read the result contracts of kariricode/contract 2.13 and the
 * `$sanitized` / `$transformed` properties of sanitizer 2.0–2.1 and
 * transformer 3.0–3.1. 6.0.0 looked only for `$sanitizedData`,
 * `$transformedData` and their getters, the names before those releases,
 * so it threw StageConfigurationException with every current engine.
 */
final class ResultContractsTest extends TestCase
{
    #[Test]
    public function sanitizerBridgeReadsTheContractResult(): void
    {
        $sanitizer = new class {
            /** @param array<string, mixed> $data */
            public function sanitize(array $data, array $rules): SanitizationResult
            {
                return new readonly class (array_map(static fn(mixed $value): mixed => is_string($value) ? trim($value) : $value, $data)) implements SanitizationResult {
                    /** @param array<array-key, mixed> $sanitized */
                    public function __construct(public array $sanitized) {}
                };
            }
        };

        $result = (new SanitizerBridge($sanitizer, ['name' => ['trim']]))->process($this->record(['name' => '  Ana ']));

        $this->assertSame(StageOutcome::Continue, $result->outcome);
        $this->assertSame(['name' => 'Ana'], $result->record->payload());
    }

    #[Test]
    public function sanitizerBridgeReadsTheSanitizedPropertyOfSanitizer21(): void
    {
        $sanitizer = new class {
            /** @param array<string, mixed> $data */
            public function sanitize(array $data, array $rules): object
            {
                return new readonly class ($data) {
                    /** @param array<array-key, mixed> $original */
                    public function __construct(public array $original, public array $sanitized = ['name' => 'Ana'], public array $modifications = []) {}
                };
            }
        };

        $result = (new SanitizerBridge($sanitizer, ['name' => ['trim']]))->process($this->record(['name' => '  Ana ']));

        $this->assertSame(StageOutcome::Continue, $result->outcome);
        $this->assertSame(['name' => 'Ana'], $result->record->payload());
    }

    #[Test]
    public function transformerBridgeReadsTheContractResult(): void
    {
        $transformer = new class {
            /** @param array<string, mixed> $data */
            public function transform(array $data, array $rules): TransformationResult
            {
                return new readonly class (['age' => 42]) implements TransformationResult {
                    /** @param array<array-key, mixed> $transformed */
                    public function __construct(public array $transformed) {}
                };
            }
        };

        $result = (new TransformerBridge($transformer, ['age' => ['integer']]))->process($this->record(['age' => '42']));

        $this->assertSame(StageOutcome::Continue, $result->outcome);
        $this->assertSame(['age' => 42], $result->record->payload());
    }

    #[Test]
    public function transformerBridgeReadsTheTransformedPropertyOfTransformer31(): void
    {
        $transformer = new class {
            /** @param array<string, mixed> $data */
            public function transform(array $data, array $rules): object
            {
                return new readonly class ($data) {
                    /** @param array<array-key, mixed> $original */
                    public function __construct(public array $original, public array $transformed = ['age' => 42], public array $transformations = []) {}
                };
            }
        };

        $result = (new TransformerBridge($transformer, ['age' => ['integer']]))->process($this->record(['age' => '42']));

        $this->assertSame(StageOutcome::Continue, $result->outcome);
        $this->assertSame(['age' => 42], $result->record->payload());
    }

    #[Test]
    public function validatorBridgeReadsTheContractResult(): void
    {
        $valid = (new ValidatorBridge($this->validator([])))->process($this->record(['email' => 'ana@example.com']));
        $invalid = (new ValidatorBridge($this->validator([
            ['email', 'required', 'The email is required.'],
            ['email', 'string.email', 'The email must be a valid email address.'],
            ['name', 'required', 'The name is required.'],
        ]), onFailure: ErrorPolicy::DeadLetter))->process($this->record(['email' => '']));

        $this->assertSame(StageOutcome::Continue, $valid->outcome);
        $this->assertSame(StageOutcome::DeadLetter, $invalid->outcome);
        $this->assertStringContainsString('email: The email is required., The email must be a valid email address.; name: The name is required.', (string) $invalid->reason);
    }

    /** @param list<array{string, string, string}> $errors field, code, message */
    private function validator(array $errors): object
    {
        return new readonly class ($errors) {
            /** @param list<array{string, string, string}> $errors */
            public function __construct(private array $errors) {}

            /** @param array<string, mixed> $data */
            public function validate(array $data, array $rules): ValidationResult
            {
                $errors = array_map(
                    static fn(array $error): ValidationError => new readonly class (...$error) implements ValidationError {
                        public function __construct(public string $field, public string $code, public string $message) {}
                    },
                    $this->errors,
                );

                return new readonly class ($errors) implements ValidationResult {
                    public bool $isValid;

                    /** @param list<ValidationError> $errors */
                    public function __construct(public array $errors)
                    {
                        $this->isValid = $errors === [];
                    }
                };
            }
        };
    }

    private function record(mixed $payload): ImmutableRecord
    {
        return new ImmutableRecord(1, $payload);
    }
}
