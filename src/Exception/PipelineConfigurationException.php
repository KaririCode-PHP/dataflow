<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Exception;

use KaririCode\Contract\Exception\Configuration;

/**
 * Pipeline failure of the Configuration family: misconfiguration, or API misuse caught by a state guard; never worth retrying (HTTP edge: 500).
 *
 * Created only by PipelineException's factories. Catch PipelineException for every
 * pipeline failure, or Contract\Exception\Configuration to handle the family at
 * an edge regardless of the component that threw it.
 *
 * Preconditions: created only through PipelineException's named factories.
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
 *    catch (Configuration $failure) { $edge->respond($failure); }
 *
 * References: kariricode/contract 2.11.0, namespace Exception (Spec V4.3.3 §8.4); ADR-018.
 *
 * @since 5.1.0
 */
final class PipelineConfigurationException extends PipelineException implements Configuration {}
