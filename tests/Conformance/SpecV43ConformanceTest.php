<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Conformance;

use KaririCode\Contract\Exception\Configuration;
use KaririCode\Contract\Exception\ContainerFailure;
use KaririCode\Contract\Exception\NotFound;
use KaririCode\Contract\Exception\Protocol;
use KaririCode\Contract\Exception\Runtime;
use KaririCode\Contract\Exception\Validation;
use KaririCode\DataFlow\Exception\PipelineException;
use KaririCode\DataFlow\Exception\SinkException;
use KaririCode\DataFlow\Exception\SourceException;
use KaririCode\DataFlow\Exception\StageException;
use KaririCode\DataFlow\Contract\Pipeline;
use KaririCode\DataFlow\Core\DataCursor;
use KaririCode\DataFlow\Core\Pipeline\BatchPipeline;
use KaririCode\DataFlow\Core\Pipeline\PipelineBuilder;
use KaririCode\DataFlow\Core\Sink\CsvSink;
use KaririCode\DataFlow\Core\Sink\JsonSink;
use KaririCode\DataFlow\Core\Sink\XmlSink;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * KaririCode Spec V4.3.3 §29.2 rules added since V4.0, checked with reflection
 * and the tokenizer rather than text search where the rule is structural.
 */
final class SpecV43ConformanceTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../..';

    // ── Documentation (§17, criteria C1–C5) ──────────────────────────────

    #[Test]
    public function everyTypeDocblockMeetsCriteriaC1ToC4(): void
    {
        foreach (self::types() as $type) {
            $doc = (string) (new \ReflectionClass($type))->getDocComment();

            // C1 role, C2 preconditions and thread-safety, C3 side effects, C4 example (Spec V4.3.3 §17).
            foreach (['Preconditions:', 'Thread-safety:', 'Side effects:', 'Example:', '@since'] as $marker) {
                self::assertStringContainsString($marker, $doc, "{$type}: docblock lacks {$marker}");
            }
        }
    }

    // ── Antipatterns (§18, E-042) and hooks (§11, E-040) ─────────────────

    #[Test]
    public function noZeroArgumentGettersOrSettersAreDeclared(): void
    {
        foreach (self::types() as $type) {
            foreach ((new \ReflectionClass($type))->getMethods() as $method) {
                if ($method->getDeclaringClass()->getName() !== $type) {
                    continue; // inherited from PHP core (e.g. Exception::getMessage)
                }

                $name = $method->getName();
                self::assertFalse(
                    preg_match('/^get[A-Z]/', $name) === 1 && $method->getNumberOfParameters() === 0,
                    "{$type}::{$name}() is a zero-argument accessor (Spec V4.3 §18)",
                );
                self::assertDoesNotMatchRegularExpression('/^set[A-Z]/', $name, "{$type}::{$name}() is a mutator (Spec V4.3 §18)");
            }
        }
    }

    #[Test]
    public function noPropertyHooksOnReadonlyState(): void
    {
        foreach (self::types() as $type) {
            $class = new \ReflectionClass($type);

            foreach ($class->getProperties() as $property) {
                if ($class->isReadOnly() || $property->isReadOnly()) {
                    self::assertFalse($property->hasHooks(), "{$type}::\${$property->getName()} is readonly and hooked (E-040)");
                }
            }
        }
    }

    // ── Conformance level (§4) ───────────────────────────────────────────

    #[Test]
    public function levelOneComponentMakesNoLevelTwoClaims(): void
    {
        foreach (self::sources() as $path => $code) {
            self::assertStringNotContainsString('P3 (', $code, "{$path}: P3 (Adaptive Context) requires ARFA Level 2");
            self::assertDoesNotMatchRegularExpression('/Level 1 \(Core\)|ARFA Level 3/', $code, "{$path}: L1 is named Structural (Spec V4.3 §4)");
        }
    }

    // ── Error model (§8.1) ───────────────────────────────────────────────

    #[Test]
    public function everyStateGuardHasACanXCompanion(): void
    {
        $companions = [
            'PipelineException::alreadyRunning' => [[Pipeline::class, 'isRunning'], [BatchPipeline::class, 'isRunning']],
            'PipelineException::missingSource'  => [[PipelineBuilder::class, 'canBuild']],
            'PipelineException::missingSink'    => [[PipelineBuilder::class, 'canBuild']],
            'SourceException::cursorExhausted'  => [[DataCursor::class, 'valid']],
            'SinkException::notOpen'            => [[CsvSink::class, 'isOpen'], [JsonSink::class, 'isOpen'], [XmlSink::class, 'isOpen']],
        ];

        foreach (glob(self::ROOT . '/src/Exception/*Exception.php') ?: [] as $file) {
            preg_match_all(
                '/public static function (\w+)\([^)]*\): self\s*\{\s*return \w+::make\(\s*self::\w+,\s*ErrorKind::StateGuard/',
                (string) file_get_contents($file),
                $guards,
            );

            foreach ($guards[1] as $factory) {
                self::assertArrayHasKey(basename($file, '.php') . '::' . $factory, $companions, "state guard {$factory}() needs a canX() query");
            }
        }

        foreach ($companions as $guard => $methods) {
            foreach ($methods as [$class, $method]) {
                self::assertTrue(method_exists($class, $method), "{$guard}: {$class}::{$method}() is missing");
            }
        }
    }

    #[Test]
    public function everyFactoryReturnsExactlyTheContractFamilyOfItsKind(): void
    {
        $families = [Validation::class, NotFound::class, Configuration::class, Protocol::class, ContainerFailure::class, Runtime::class];
        $expected = [
            'Configuration' => Configuration::class,
            'NotFound'      => NotFound::class,
            'Validation'    => Validation::class,
            'Protocol'      => Protocol::class,
            'Runtime'       => Runtime::class,
            'StateGuard'    => Configuration::class, // API misuse, never retried (ADR-019)
        ];
        $checked = 0;

        foreach ([PipelineException::class, StageException::class, SourceException::class, SinkException::class] as $area) {
            $prefix = substr((new \ReflectionClass($area))->getShortName(), 0, -strlen('Exception'));

            // ADR-021: the factories live on the final classes of the area.
            foreach (glob(__DIR__ . "/../../src/Exception/{$prefix}*Exception.php") ?: [] as $file) {
                $class = new \ReflectionClass('KaririCode\\DataFlow\\Exception\\' . basename($file, '.php'));
                if ($class->isInterface()) {
                    continue;
                }

                foreach ($class->getMethods(\ReflectionMethod::IS_STATIC) as $factory) {
                    if (!$factory->isPublic() || $factory->getDeclaringClass()->getName() !== $class->getName()) {
                        continue;
                    }

                    $failure     = $factory->invokeArgs(null, array_map(self::sample(...), $factory->getParameters()));
                    $implemented = array_values(array_filter($families, static fn(string $family): bool => $failure instanceof $family));

                    self::assertInstanceOf($area, $failure);
                    self::assertSame([$expected[$failure->kind->name]], $implemented, "{$class->getShortName()}::{$factory->getName()}()");
                    ++$checked;
                }
            }
        }

        self::assertSame(26, $checked, 'every factory is checked');
    }

    private static function sample(\ReflectionParameter $parameter): mixed
    {
        $type = (string) $parameter->getType();

        return match (true) {
            str_contains($type, 'Throwable') => new \RuntimeException('cause'),
            str_contains($type, 'int')       => 1,
            default                          => 'x',
        };
    }

    // ── Structure budgets (§13, §29.2) ───────────────────────────────────

    #[Test]
    public function controlStructuresNestAtMostThreeDeep(): void
    {
        $violations = [];

        foreach (self::sources() as $path => $code) {
            foreach (self::nestingViolations($code) as $line => $depth) {
                $violations[] = "{$path}:{$line} nests {$depth} control structures (budget 3)";
            }
        }

        self::assertSame([], $violations);
    }

    #[Test]
    public function inheritanceIsShallowAndThereIsNoStaticState(): void
    {
        foreach (self::types() as $type) {
            $class = new \ReflectionClass($type);
            $depth = 0;

            for ($parent = $class->getParentClass(); $parent !== false; $parent = $parent->getParentClass()) {
                $depth += str_starts_with($parent->getName(), 'KaririCode\\DataFlow\\') ? 1 : 0;
            }

            self::assertLessThanOrEqual(2, $depth, "{$type}: inheritance depth exceeds 2 (Spec V4.3 §29.2)");

            foreach ($class->getProperties(\ReflectionProperty::IS_STATIC) as $property) {
                self::assertNotSame($type, $property->getDeclaringClass()->getName(), "{$type}::\${$property->getName()}: static state (§29.2)");
            }
        }
    }

    #[Test]
    public function everyCoversClassTargetExists(): void
    {
        $files   = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::ROOT . '/tests', \FilesystemIterator::SKIP_DOTS));
        $checked = 0;

        foreach ($files as $file) {
            if (!str_ends_with((string) $file, '.php')) {
                continue;
            }

            $code = (string) file_get_contents((string) $file);
            preg_match_all('/#\[CoversClass\(\\\\?([\w\\\\]+)::class\)\]/', $code, $targets);
            preg_match_all('/^use ([\w\\\\]+?)(?: as (\w+))?;$/m', $code, $imports, \PREG_SET_ORDER);
            $aliases = [];

            foreach ($imports as $import) {
                $alias = ($import[2] ?? '') !== '' ? $import[2] : substr((string) strrchr('\\' . $import[1], '\\'), 1);
                $aliases[$alias] = $import[1];
            }

            foreach ($targets[1] as $target) {
                $resolved = str_contains($target, '\\') ? $target : ($aliases[$target] ?? $target);
                self::assertTrue(
                    class_exists($resolved) || interface_exists($resolved) || enum_exists($resolved),
                    "{$file}: CoversClass({$target}) points nowhere",
                );
                ++$checked;
            }
        }

        self::assertGreaterThan(0, $checked);
    }

    // ── Security gate (§29.1 composer security) ──────────────────────────

    #[Group('security')]
    #[Test]
    public function repositoryContainsNoSecrets(): void
    {
        $patterns = [
            'private key'     => '/-----BEGIN [A-Z ]*PRIVATE KEY-----/',
            'AWS access key'  => '/\bAKIA[0-9A-Z]{16}\b/',
            'GitHub token'    => '/\bgh[pousr]_[A-Za-z0-9]{36}\b/',
            'Slack token'     => '/\bxox[baprs]-[A-Za-z0-9-]{10,}\b/',
            'Stripe live key' => '/\bsk_live_[0-9A-Za-z]{24,}\b/',
            'Google API key'  => '/\bAIza[0-9A-Za-z_\-]{35}\b/',
        ];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::ROOT, \FilesystemIterator::SKIP_DOTS));
        $seen  = 0;

        foreach ($files as $file) {
            $path = str_replace('\\', '/', (string) $file);

            if (!is_file($path) || preg_match('#/(vendor|build|\.phpunit\.cache|\.git)/#', $path) === 1) {
                continue;
            }

            ++$seen;
            $content = (string) file_get_contents($path);

            foreach ($patterns as $label => $regex) {
                self::assertDoesNotMatchRegularExpression($regex, $content, "{$path}: looks like a {$label}");
            }
        }

        self::assertGreaterThan(100, $seen, 'the scan must cover the repository');
    }

    #[Group('security')]
    #[Test]
    public function dependencyConstraintsAreBoundedAndStable(): void
    {
        $composer = json_decode((string) file_get_contents(self::ROOT . '/composer.json'), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($composer);

        foreach ([...$composer['require'], ...$composer['require-dev']] as $package => $constraint) {
            self::assertStringNotContainsString('dev-', $constraint, "{$package}: development branch");

            if ($package !== 'php' && !str_starts_with($package, 'ext-')) {
                self::assertNotSame('*', trim($constraint), "{$package}: unbounded constraint");
            }
        }

        self::assertSame('stable', $composer['minimum-stability'] ?? 'stable');
    }

    // ── Helpers ──────────────────────────────────────────────────────────

    /** @return array<string, string> relative path => source */
    private static function sources(): array
    {
        $sources = [];
        $files   = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::ROOT . '/src', \FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            $path = str_replace('\\', '/', (string) $file);

            if (str_ends_with($path, '.php')) {
                $sources[substr($path, strpos($path, '/src/') + 5)] = (string) file_get_contents($path);
            }
        }

        ksort($sources);

        return $sources;
    }

    /** @return list<class-string> */
    private static function types(): array
    {
        $types = [];

        foreach (array_keys(self::sources()) as $relative) {
            $type = 'KaririCode\\DataFlow\\' . str_replace('/', '\\', substr($relative, 0, -4));
            self::assertTrue(class_exists($type) || interface_exists($type) || enum_exists($type), "{$type} is not autoloadable");
            $types[] = $type;
        }

        return $types;
    }

    /**
     * Control-structure nesting per brace, from the tokenizer: braces opened by
     * if/else/loops/switch/try/catch/finally/match count; class, method and
     * closure bodies do not.
     *
     * @return array<int, int> line => depth, for depths above 3
     */
    private static function nestingViolations(string $code): array
    {
        $control    = [\T_IF, \T_ELSEIF, \T_ELSE, \T_FOR, \T_FOREACH, \T_WHILE, \T_DO, \T_SWITCH, \T_TRY, \T_CATCH, \T_FINALLY, \T_MATCH];
        $stack      = [];
        $pending    = null;
        $parens     = 0;
        $violations = [];

        foreach (\PhpToken::tokenize($code) as $token) {
            if ($token->is($control)) {
                $pending = $parens;
            } elseif ($token->text === '(') {
                ++$parens;
            } elseif ($token->text === ')') {
                --$parens;
            } elseif ($token->text === ';' && $pending === $parens) {
                $pending = null; // braceless body or the tail of do-while
            } elseif ($token->text === '{') {
                $isControl = $token->is(\T_CURLY_OPEN) ? false : $pending === $parens;
                $pending   = null;
                $stack[]   = $isControl;
                $depth     = count(array_filter($stack));

                if ($isControl && $depth > 3) {
                    $violations[$token->line] = $depth;
                }
            } elseif ($token->text === '}' || $token->is(\T_DOLLAR_OPEN_CURLY_BRACES)) {
                $token->text === '}' ? array_pop($stack) : $stack[] = false;
            }
        }

        return $violations;
    }
}
