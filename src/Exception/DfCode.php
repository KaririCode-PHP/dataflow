<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Exception;

use KaririCode\Exception\CodeBlock;
use KaririCode\Exception\ErrorCode;

/**
 * The error codes of kariricode/dataflow: block 5100-5199 of the ecosystem
 * registry under the prefix DF, so a log line or a dead-letter reason that
 * starts with `[DF_5122]` names this package and one failure.
 *
 * Error code ranges:
 *   5100-5109  Pipeline configuration and lifecycle
 *   5110       Stage failure that halts the pipeline (Fail policy)
 *   5111-5119  Stage execution and configuration
 *   5120-5129  Source errors
 *   5130-5139  Sink errors
 *   5140-5199  reserved
 *
 * Preconditions: a code is stable API (registry rule 4): a case is never
 * renumbered and a retired value is never reused. One code may serve
 * factories of two families when they report the same operation, such as
 * a write that failed (Runtime) or was refused (Validation).
 *
 * Thread-safety: enum cases are immutable.
 *
 * Side effects: none.
 *
 * ARFA 1.3 P5 (Continuous Observability): stable, machine-readable codes.
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\Source\JsonSource;
 * use KaririCode\DataFlow\Exception\DfCode;
 * use KaririCode\DataFlow\Exception\SourceException;
 *
 * try {
 *     new JsonSource('/no/such/orders.jsonl')->open();
 * } catch (SourceException $e) {
 *     $failure = $e;
 * }
 * assert(isset($failure) && $failure->errorCode === DfCode::SourceFileNotFound);
 * assert(str_starts_with($failure->getMessage(), '[DF_5122]'));
 * ```
 *
 * References: Spec V4.3.3 §8.4; kariricode/exception ErrorCode and
 * CODE-BLOCKS.md; ADR-021.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @since 6.0.0
 *
 * @api
 */
enum DfCode: int implements ErrorCode
{
    case PipelineMissingSource = 5100;
    case PipelineMissingSink = 5101;
    case InvalidBatchSize = 5102;
    case PipelineAlreadyRunning = 5103;
    case PipelineMisconfigured = 5104;
    case CheckpointFailed = 5105;
    case RecordRejected = 5106;
    case StageFailed = 5110;
    case StageProcessingFailed = 5111;
    case StageMisconfigured = 5112;
    case RecordInvalid = 5113;
    case SourceOpenFailed = 5120;
    case SourceReadError = 5121;
    case SourceFileNotFound = 5122;
    case SourceMisconfigured = 5123;
    case CursorExhausted = 5124;
    case SourceProtocolError = 5125;
    case SinkWriteFailed = 5130;
    case SinkFlushFailed = 5131;
    case SinkMisconfigured = 5132;
    case UnsupportedValue = 5133;
    case SinkNotOpen = 5134;
    case SinkRecordRejected = 5135;
    case SinkIoFailed = 5136;

    #[\Override]
    public static function prefix(): string
    {
        return 'DF';
    }

    #[\Override]
    public static function block(): CodeBlock
    {
        return new CodeBlock(5100, 5199);
    }
}
