<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Exception;

use KaririCode\Contract\Exception\NotFound;

/**
 * Source failure of the NotFound family: a resource the caller required is absent (HTTP edge: 404).
 *
 * Created only by SourceException's factories. Catch SourceException for every
 * source failure, or Contract\Exception\NotFound to handle the family at
 * an edge regardless of the component that threw it.
 *
 * Preconditions: created only through SourceException's named factories.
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
 *    catch (NotFound $failure) { $edge->respond($failure); }
 *
 * References: kariricode/contract 2.11.0, namespace Exception (Spec V4.3.3 §8.4); ADR-018.
 *
 * @since 5.1.0
 */
final class SourceNotFoundException extends SourceException implements NotFound {}
