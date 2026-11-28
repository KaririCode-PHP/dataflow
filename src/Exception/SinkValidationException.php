<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Exception;

use KaririCode\Contract\Exception\Validation;

/**
 * Sink failure of the Validation family: a record or value was rejected (HTTP edge: 422).
 *
 * Created only by SinkException's factories. Catch SinkException for every
 * sink failure, or Contract\Exception\Validation to handle the family at
 * an edge regardless of the component that threw it.
 *
 * Preconditions: created only through SinkException's named factories.
 *
 * Thread-safety: immutable after construction.
 *
 * Side effects: none.
 *
 * ARFA 1.3 P4 (Protocol Agnosticism): the family, not the transport,
 * classifies the failure.
 *
 * Example:
 *
 *    catch (Validation $failure) { $edge->respond($failure); }
 *
 * References: kariricode/contract 2.11.0, namespace Exception (Spec V4.3.3 §8.4); ADR-018.
 *
 * @since 5.1.0
 */
final class SinkValidationException extends SinkException implements Validation {}
