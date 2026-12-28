<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Contract;

/**
 * Capability contract for sinks that also receive dead-lettered records.
 *
 * By default a dead-lettered record is kept only in the bounded in-memory
 * dead-letter queue exposed by PipelineResult. When the pipeline sink
 * implements this contract and routesDeadLetters() returns true, the
 * executor additionally writes each dead-lettered record to the sink —
 * the dead-letter-output pattern of Apache Beam and Kafka Connect
 * (errors.deadletterqueue.topic.name). BranchSink::validInvalid() is the
 * built-in implementation.
 *
 * Dead-letter writes are not counted in PipelineResult::$writtenCount.
 *
 * Preconditions: routesDeadLetters() returns the same answer for the whole
 * run; dead letters arrive through write() like any record.
 *
 * Thread-safety: as for Sink: one run at a time, between open() and close().
 *
 * Side effects: writing a dead letter performs the sink's own I/O.
 *
 * ARFA 1.3 P2 (Reactive Flow Composition), P5 (Continuous Observability).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\Sink\ArraySink;
 * use KaririCode\DataFlow\Core\Sink\BranchSink;
 * use KaririCode\DataFlow\Core\Source\ArraySource;
 * use KaririCode\DataFlow\Core\Stage\ValidateStage;
 * use KaririCode\DataFlow\DataFlow;
 *
 * $valid = new ArraySink();
 * $invalid = new ArraySink();
 * $sink = BranchSink::validInvalid($valid, $invalid);   // a DeadLetterRoutingSink
 *
 * DataFlow::pipeline()
 *     ->from(new ArraySource([['id' => 1], ['id' => null]]))
 *     ->pipe(new ValidateStage(static fn(array $order): bool => isset($order['id'])))
 *     ->into($sink)
 *     ->run();
 *
 * assert($sink->routesDeadLetters());
 * assert(count($valid->records()) === 1 && count($invalid->records()) === 1);
 * ```
 *
 * References: Enterprise Integration Patterns, Dead Letter Channel.
 *
 * @see https://www.enterpriseintegrationpatterns.com/patterns/messaging/DeadLetterChannel.html
 * @since 4.2.0
 *
 * @api
 */
interface DeadLetterRoutingSink extends Sink
{
    public function routesDeadLetters(): bool;
}
