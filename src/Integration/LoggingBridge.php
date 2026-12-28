<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Integration;

use KaririCode\DataFlow\Core\FailureDetail;
use KaririCode\DataFlow\Contract\BufferingStage;
use KaririCode\DataFlow\Contract\DataRecord;
use KaririCode\DataFlow\Contract\ExpandingStage;
use KaririCode\DataFlow\Contract\RunAware;
use KaririCode\DataFlow\Contract\Stage;
use KaririCode\DataFlow\Contract\StatefulStage;
use KaririCode\DataFlow\Core\RunContext;
use KaririCode\DataFlow\Core\StageResult;
use KaririCode\DataFlow\Enum\StageOutcome;
use KaririCode\DataFlow\Exception\DataFlowException;
use KaririCode\DataFlow\Exception\StageConfigurationException;
use Psr\Log\LoggerInterface;

/**
 * PSR-3 structured logging around a stage, correlated by the run's trace id.
 *
 * Logs every non-Continue outcome (warning for DeadLetter, info for Skip and
 * Stop), Continue only with $logContinue (debug), and every exception
 * (error) before re-throwing it unchanged. Context: trace_id, pipeline,
 * stage, index, outcome, elapsed_us.
 *
 * PII redaction (Spec V4.3 §3 P5, E-047): exception messages and
 * dead-letter reasons may carry data from user code, so by default only
 * the error class, code ([DF_51xx]) and kind are logged; pass
 * $exposeExceptionMessages = true to log the text as well, with the
 * violations or the cause a DataFlow message leaves out (FailureDetail).
 *
 * Preconditions: a PSR-3 LoggerInterface; buffering and expanding stages cannot be
 * decorated (DF_5112).
 *
 * Thread-safety: keeps the current RunContext; one run at a time.
 *
 * Side effects: writes log entries through the logger.
 *
 * ARFA 1.3 P5 (Continuous Observability).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\ImmutableRecord;
 * use KaririCode\DataFlow\Core\Stage\ValidateStage;
 * use KaririCode\DataFlow\Integration\LoggingBridge;
 * use Psr\Log\AbstractLogger;
 *
 * $logger = new class extends AbstractLogger {
 *     public array $lines = [];
 *     public function log($level, string|Stringable $message, array $context = []): void
 *     {
 *         $this->lines[] = "{$level} {$message}";
 *     }
 * };
 * $validate = new ValidateStage(static fn(array $o): bool => isset($o['id']));
 * $stage = new LoggingBridge($logger, $validate);
 *
 * $stage->process(new ImmutableRecord(0, ['id' => null]));
 *
 * assert($logger->lines === ['warning stage.dead_letter']);
 * ```
 *
 * References: PSR-3 Logger Interface; OWASP Top 10:2025 A09 (logging failures).
 *
 * @see https://www.php-fig.org/psr/psr-3/
 * @since 4.0.0
 *
 * @api
 */
final class LoggingBridge implements StatefulStage, RunAware
{
    private ?RunContext $run = null;

    public function __construct(
        private readonly LoggerInterface $logger,
        private readonly Stage $inner,
        private readonly bool $logContinue = false,
        private readonly bool $exposeExceptionMessages = false,
    ) {
        if ($inner instanceof BufferingStage || $inner instanceof ExpandingStage) {
            throw StageConfigurationException::undecoratable('logging', $inner->name());
        }
    }

    #[\Override]
    public function process(DataRecord $record): StageResult
    {
        $start = hrtime(true);

        try {
            $result = $this->inner->process($record);
        } catch (\Throwable $e) {
            $this->logger->error('stage.exception', [...$this->context($record, $start), ...$this->describe($e)]);

            throw $e;
        }

        $context = [...$this->context($record, $start), 'outcome' => $result->outcome->name];

        match ($result->outcome) {
            StageOutcome::DeadLetter => $this->logger->warning('stage.dead_letter', [...$context, ...$this->reason($result)]),
            StageOutcome::Skip       => $this->logger->info('stage.skipped', [...$context, ...$this->reason($result)]),
            StageOutcome::Stop       => $this->logger->info('stage.stopped', [...$context, ...$this->reason($result)]),
            StageOutcome::Continue   => $this->logContinue ? $this->logger->debug('stage.ok', $context) : null,
        };

        return $result;
    }

    #[\Override]
    public function beginRun(RunContext $run): void
    {
        $this->run = $run;

        if ($this->inner instanceof RunAware) {
            $this->inner->beginRun($run);
        }
    }

    #[\Override]
    public function reset(): void
    {
        if ($this->inner instanceof StatefulStage) {
            $this->inner->reset();
        }
    }

    #[\Override]
    public function name(): string
    {
        return $this->inner->name();
    }

    // ── Internal ─────────────────────────────────────────────────────────

    /** @return array<string, int|string|null> */
    private function context(DataRecord $record, int $start): array
    {
        return [
            'trace_id'   => $this->run?->traceId->value,
            'pipeline'   => $this->run?->pipelineName(),
            'stage'      => $this->inner->name(),
            'index'      => $record->index(),
            'elapsed_us' => intdiv(hrtime(true) - $start, 1_000),
        ];
    }

    /** @return array<string, int|string> */
    private function describe(\Throwable $e): array
    {
        $fields = ['error_class' => $e::class, 'error_code' => $e->getCode()];

        if ($e instanceof DataFlowException) {
            $fields['error_kind'] = $e->kind->name;
        }

        if ($this->exposeExceptionMessages) {
            $fields['error_message'] = FailureDetail::of($e);
        }

        return $fields;
    }

    /** @return array<string, string> */
    private function reason(StageResult $result): array
    {
        $reason = $result->reason ?? 'unspecified';

        if ($this->exposeExceptionMessages) {
            return ['reason' => $reason];
        }

        return preg_match('/^\[(DF_\d{4})\]/', $reason, $match) === 1
            ? ['reason_code' => $match[1]]
            : ['reason_code' => 'unspecified'];
    }
}
