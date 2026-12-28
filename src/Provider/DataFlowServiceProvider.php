<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Provider;

use KaririCode\Contract\DI\BindableContainer;
use KaririCode\Contract\DI\ServiceProvider;
use KaririCode\DataFlow\Core\Pipeline\PipelineBuilder;

/**
 * Makes a new PipelineBuilder available from the application's container.
 *
 * Compatible with any PSR-11 container that accepts closure-based
 * definitions (Laravel, Symfony, KaririCode\DependencyInjection).
 *
 * Preconditions: the container accepts id => factory bindings; each factory
 * returns a fresh instance.
 *
 * Thread-safety: stateless; bindings() returns fresh factories.
 *
 * Side effects: register() adds the bindings to the container; bindings()
 * returns factories without calling them.
 *
 * ARFA 1.3 P4 (Protocol Agnosticism).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\Pipeline\PipelineBuilder;
 * use KaririCode\DataFlow\Provider\DataFlowServiceProvider;
 *
 * $provider = new DataFlowServiceProvider();
 *
 * // register($container) binds these on a BindableContainer
 * $factory = $provider->bindings()[PipelineBuilder::class];
 *
 * assert($factory() instanceof PipelineBuilder && !$factory()->canBuild());
 * ```
 *
 * References: PSR-11 Container Interface.
 *
 * @see https://www.php-fig.org/psr/psr-11/
 * @since 4.0.0
 *
 * @api
 */
final class DataFlowServiceProvider implements ServiceProvider
{
    /** Binds the DataFlow factories (kariricode/contract 2.11.0 DI). */
    #[\Override]
    public function register(BindableContainer $container): void
    {
        foreach ($this->bindings() as $abstract => $factory) {
            $container->bind($abstract, $factory);
        }
    }

    /** Nothing to do after registration. */
    #[\Override]
    public function boot(): void {}

    /**
     * Return bindings as an associative array of id → factory.
     *
     * @return array<string, callable>
     */
    public function bindings(): array
    {
        return [
            PipelineBuilder::class => static fn(): PipelineBuilder => PipelineBuilder::create(),
        ];
    }
}
