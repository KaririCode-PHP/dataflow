<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core;

use KaririCode\DataFlow\Exception\InvalidRecordException;

/**
 * The text of a failure with what its message leaves out: the reason a
 * record carries into the dead-letter queue or a skip, and the text the
 * LoggingBridge writes when its owner opts in to messages.
 *
 * Since 8.0.0 a message of DataFlow names the failure and never repeats a
 * dependency's text or what a validator reported (Specification 4.8.1
 * §8.4, E-047). A dead-letter reason is triage data beside the payload, so
 * it keeps both: the message, then the violations of an invalid record,
 * or else the message of the failure behind it.
 *
 * Preconditions: none.
 *
 * Thread-safety: stateless; safe from any context.
 *
 * Side effects: none.
 *
 * ARFA 1.3 P5 (Continuous Observability): the code leads the text, so
 * `[DF_5113]` names the rule a dead letter broke.
 *
 * Example:
 *
 *    FailureDetail::of($failure)  // '[DF_5111] Stage "map" failed on record #3. Cause: bad row'
 *
 * References: KaririCode Specification 4.8.1 §8.4, E-047; ADR-022.
 *
 * @since 8.0.0
 *
 * @internal
 */
final class FailureDetail
{
    private function __construct() {}

    public static function of(\Throwable $failure): string
    {
        $text = $failure->getMessage();

        if ($failure instanceof InvalidRecordException && $failure->violations !== []) {
            return $text . ' Violations: ' . implode('; ', $failure->violations);
        }

        $cause = $failure->getPrevious();

        return $cause === null ? $text : $text . ' Cause: ' . $cause->getMessage();
    }
}
