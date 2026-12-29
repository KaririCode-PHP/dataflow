<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Conformance;

use KaririCode\DataFlow\Contract\BufferingStage;
use KaririCode\DataFlow\Contract\StatefulStage;
use KaririCode\DataFlow\Exception\DataFlowException;
use KaririCode\DataFlow\Exception\DfCode;
use KaririCode\DataFlow\Exception\PipelineException;
use KaririCode\DataFlow\Exception\SinkException;
use KaririCode\DataFlow\Exception\SourceException;
use KaririCode\DataFlow\Exception\StageException;
use KaririCode\DataFlow\Core\Stage\DeduplicateStage;
use KaririCode\DataFlow\Core\Stage\GroupByStage;
use KaririCode\DataFlow\Core\Stage\LimitStage;
use KaririCode\DataFlow\Core\Stage\SortStage;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Structural conformance with ARFA 1.3 (Level 1 Core) and Code Quality Spec V4.0.
 *
 * Every check reads the source tree or reflects the loaded classes, so a
 * regression in structure fails CI like a behavioural regression would.
 */
#[CoversNothing]
final class ArfaConformanceTest extends TestCase
{
    private const string SRC       = __DIR__ . '/../../src';
    private const string NAMESPACE = 'KaririCode\\DataFlow\\';

    /** @var array<string, string>|null path => source */
    private static ?array $files = null;

    /** @return array<string, string> */
    private static function files(): array
    {
        if (self::$files === null) {
            self::$files = [];
            $root     = (string) realpath(self::SRC);
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                if ($file->getExtension() === 'php') {
                    self::$files[$file->getPathname()] = (string) file_get_contents($file->getPathname());
                }
            }
            ksort(self::$files);
        }

        return self::$files;
    }

    /** @return list<\ReflectionClass<object>> */
    private static function classes(): array
    {
        $classes = [];
        foreach (array_keys(self::files()) as $path) {
            $relative = substr($path, strlen((string) realpath(self::SRC)) + 1);
            $fqcn     = self::NAMESPACE . str_replace(['/', '.php'], ['\\', ''], $relative);
            $classes[] = new \ReflectionClass($fqcn);
        }

        return $classes;
    }

    // ── Files ────────────────────────────────────────────────────────────

    #[Test]
    public function everyFileDeclaresStrictTypes(): void
    {
        foreach (self::files() as $path => $code) {
            self::assertStringContainsString('declare(strict_types=1);', $code, $path);
        }
    }

    #[Test]
    public function oneSymbolPerFileMatchingPsr4Path(): void
    {
        foreach (self::files() as $path => $code) {
            self::assertSame(1, preg_match_all('/^(?:final |abstract |readonly )*(?:class|interface|enum|trait) \w+/m', $code), $path);
        }

        self::assertCount(count(self::files()), self::classes());
    }

    #[Test]
    public function sectionMarkersAreSeventyTwoCharacters(): void
    {
        foreach (self::files() as $path => $code) {
            foreach (explode("\n", $code) as $number => $line) {
                if (str_contains($line, '// ──')) {
                    self::assertSame(72, mb_strlen(trim($line)), "{$path}:" . ($number + 1));
                }
            }
        }
    }

    #[Test]
    public function docblocksCarrySinceAndArfaReferenceWithoutLegacyTags(): void
    {
        foreach (self::classes() as $class) {
            $doc = (string) $class->getDocComment();

            self::assertStringContainsString('@since', $doc, $class->getName());
            self::assertMatchesRegularExpression('/ARFA 1\.3|Spec V4\.3/', $doc, $class->getName());
            self::assertDoesNotMatchRegularExpression('/@(package|author|license)\b/', $doc, $class->getName());
            self::assertDoesNotMatchRegularExpression('/^\s*\*\s*(Represents an? |Executes the )/m', $doc, $class->getName());
        }
    }

    // ── Types ────────────────────────────────────────────────────────────

    #[Test]
    public function concreteClassesAreFinal(): void
    {
        foreach (self::classes() as $class) {
            if ($class->isInterface() || $class->isEnum() || $class->isAbstract()) {
                continue;
            }
            self::assertTrue($class->isFinal(), $class->getName() . ' must be final');
        }
    }

    #[Test]
    public function namingRules(): void
    {
        foreach (self::classes() as $class) {
            self::assertDoesNotMatchRegularExpression('/Interface$/', $class->getShortName());
            self::assertDoesNotMatchRegularExpression('/(Manager|Helper|Utils?)$/', $class->getShortName());
        }
    }

    #[Test]
    public function enumsArePure(): void
    {
        foreach (self::classes() as $class) {
            if ($class->isEnum() && $class->getName() !== DfCode::class) {
                self::assertFalse((new \ReflectionEnum($class->getName()))->isBacked(), $class->getName());
            }
        }

        // The code table is backed: kariricode/exception's ErrorCode extends \BackedEnum (ADR-021).
        self::assertTrue((new \ReflectionEnum(DfCode::class))->isBacked());
    }

    #[Test]
    public function valueObjectsEventsAndAttributesAreReadonly(): void
    {
        $readonly = ['Core\\ImmutableRecord', 'Core\\StageResult', 'Core\\PipelineResult', 'Core\\PipelineDefinition',
            'Core\\Schema\\PipelineSchema', 'Core\\Schema\\SchemaColumn', 'Core\\Schema\\SchemaViolation', 'Core\\Schema\\SchemaResult', 'PipelineRunnerProxy'];

        foreach (self::classes() as $class) {
            $relative = substr($class->getName(), strlen(self::NAMESPACE));
            if (in_array($relative, $readonly, true) || str_starts_with($relative, 'Event\\') || str_starts_with($relative, 'Attribute\\')) {
                self::assertTrue($class->isReadOnly(), $class->getName() . ' must be a readonly class');
            }
        }
    }

    #[Test]
    public function noSerializationAntipatterns(): void
    {
        foreach (self::classes() as $class) {
            foreach (['toArray', 'fromArray', 'jsonSerialize'] as $method) {
                self::assertFalse($class->hasMethod($method), "{$class->getName()}::{$method}()");
            }
        }
    }

    #[Test]
    public function capabilityContractsCoverStatefulStages(): void
    {
        self::assertTrue(is_subclass_of(BufferingStage::class, StatefulStage::class));

        foreach ([LimitStage::class, DeduplicateStage::class, GroupByStage::class, SortStage::class] as $stage) {
            self::assertTrue(is_subclass_of($stage, StatefulStage::class), $stage);
        }
    }

    // ── Exceptions ───────────────────────────────────────────────────────

    #[Test]
    public function everyFailureIsAFinalClassOnAFamilyBaseInOneArea(): void
    {
        $areas    = [PipelineException::class, StageException::class, SourceException::class, SinkException::class];
        $failures = 0;

        foreach (self::classes() as $class) {
            if (!$class->isSubclassOf(\Throwable::class) || $class->isInterface()) {
                continue;
            }

            // ADR-018 and ADR-021: final classes on the kariricode/exception base of
            // their family, each in exactly one area; the areas are interfaces.
            $parent = $class->getParentClass();
            self::assertNotFalse($parent, $class->getName());
            self::assertTrue($class->isFinal(), $class->getName());
            self::assertSame('KaririCode\\Exception', $parent->getNamespaceName(), $class->getName() . ' extends a kariricode/exception family base');
            self::assertCount(1, array_filter($areas, $class->implementsInterface(...)), $class->getName() . ' belongs to one area');
            self::assertTrue($class->implementsInterface(DataFlowException::class), $class->getName());
            ++$failures;
        }

        self::assertSame(24, $failures, 'four areas, one final class per failure (ADR-022)');

        foreach ($areas as $area) {
            self::assertTrue((new \ReflectionClass($area))->isInterface(), $area);
            self::assertContains(DataFlowException::class, (new \ReflectionClass($area))->getInterfaceNames(), $area);
        }
    }

    #[Test]
    public function codesLiveInDfCodeInsideTheComponentRange(): void
    {
        foreach (self::classes() as $class) {
            if ($class->isSubclassOf(DataFlowException::class) || $class->getName() === DataFlowException::class) {
                self::assertSame([], $class->getReflectionConstants(), $class->getName() . ': codes live in DfCode, not in constants');
            }
        }

        foreach (DfCode::cases() as $case) {
            self::assertTrue(DfCode::block()->contains($case->value), "DfCode::{$case->name} sits in 5100-5199");
            self::assertLessThanOrEqual(5139, $case->value, 'the documented ranges end at 5139');
        }
    }

    #[Test]
    public function everyFactoryProducesItsCodeAsIntegerAndMessagePrefix(): void
    {
        foreach (self::classes() as $class) {
            if (!$class->isSubclassOf(DataFlowException::class)) {
                continue; // factories live on the final classes (ADR-021)
            }
            foreach ($class->getMethods(\ReflectionMethod::IS_PUBLIC | \ReflectionMethod::IS_STATIC) as $factory) {
                if ($factory->getDeclaringClass()->getName() !== $class->getName()) {
                    continue;
                }
                $args = array_map(static fn(\ReflectionParameter $p): mixed => match (ltrim((string) $p->getType(), '?\\')) {
                    'int'       => 7,
                    'Throwable' => new \RuntimeException('cause'),
                    'array'     => ['x'],
                    default     => 'x',
                }, $factory->getParameters());

                $exception = $factory->invokeArgs(null, $args);

                self::assertInstanceOf($class->getName(), $exception);
                self::assertInstanceOf(DfCode::class, $exception->errorCode, $factory->getName());
                self::assertSame($exception->errorCode->value, $exception->getCode(), $factory->getName());
                self::assertStringStartsWith(sprintf('[DF_%04d] ', $exception->getCode()), $exception->getMessage(), $factory->getName());
            }
        }
    }

    #[Test]
    public function noBareExceptionConstructionAtThrowSites(): void
    {
        foreach (self::files() as $path => $code) {
            self::assertDoesNotMatchRegularExpression('/throw\s+new\s/', $code, "{$path}: use a named factory (Spec V4.0 §7)");
        }
    }

    // ── Package ──────────────────────────────────────────────────────────

    #[Test]
    public function composerDeclaresConformanceAndOnlyInterfacePackagesAtRuntime(): void
    {
        $composer = self::json(__DIR__ . '/../../composer.json');
        $declared = $composer['extra']['kariricode'] ?? [];

        // Spec V4.3 §4 / gate G4: arfa.level and asvs.level are required; spec is recommended (E-044).
        self::assertSame(['version' => '1.3', 'level' => 1], $declared['arfa'] ?? null, 'synchronous component: ARFA L1 (Structural)');
        self::assertSame(['version' => '5.0', 'level' => 2], $declared['asvs'] ?? null);
        self::assertSame('4.11.1', $declared['spec'] ?? null);
        self::assertArrayNotHasKey('arfa', $composer['extra'], 'the V4.0 top-level extra.arfa block is superseded');

        // Runtime dependencies: kariricode/contract and the PSR interfaces (ADR-019), all
        // interface-only, and the exception bases of kariricode/exception (ADR-021).
        self::assertEqualsCanonicalizing(
            ['php', 'ext-json', 'kariricode/contract', 'kariricode/exception', 'psr/event-dispatcher', 'psr/log', 'psr/simple-cache'],
            array_keys($composer['require']),
        );
        self::assertSame('>=8.4', $composer['require']['php']);

        foreach (array_keys($composer['require']) as $package) {
            if ($package === 'php' || str_starts_with($package, 'ext-')) {
                continue;
            }

            $manifest = self::json(__DIR__ . "/../../vendor/{$package}/composer.json");
            $expected = $package === 'kariricode/exception' ? ['php', 'kariricode/contract'] : ['php'];
            self::assertSame($expected, array_keys($manifest['require'] ?? []), "{$package} must stay interface-only, or build on the contract alone");
        }
    }

    #[Test]
    public function kaririCodeDevkitInstallsThePinnedToolchain(): void
    {
        $devkit = require __DIR__ . '/../../devkit.php';
        self::assertIsArray($devkit);
        self::assertTrue($devkit['root_configs'] ?? false, 'kcode runs the configs committed at the root (§31, ADR-020)');

        $tools = $devkit['tools'] ?? null;
        self::assertIsArray($tools);
        foreach (['phpunit', 'phpstan', 'psalm', 'php-cs-fixer', 'infection/infection'] as $tool) {
            self::assertArrayHasKey($tool, $tools);
            self::assertIsString($tools[$tool]);
            self::assertMatchesRegularExpression('/\A\d+\.\d+\.\d+\z/', $tools[$tool], "§32: {$tool} is pinned to one version");
        }

        // E-099 is provided by the admitted DevKit, not by an abandoned Composer package.
        self::assertArrayNotHasKey('tomasvotruba/cognitive-complexity', $tools);
        $lock = self::json(__DIR__ . '/../../devkit.lock');
        self::assertNotContains('tomasvotruba/cognitive-complexity', array_column($lock['packages'], 'name'));
        $phpstan = (string) file_get_contents(__DIR__ . '/../../phpstan.neon');
        self::assertStringContainsString('.kcode/cognitive/extension.neon', $phpstan);
        self::assertMatchesRegularExpression('/^\s+function: 15$/m', $phpstan);

        $composer = self::json(__DIR__ . '/../../composer.json');
        self::assertSame(
            ['symfony/object-mapper', 'symfony/property-access', 'symfony/serializer'],
            array_keys($composer['require-dev'] ?? []),
            'the tools come from devkit.php; require-dev keeps what the mapping bridges\' tests use',
        );
        self::assertArrayNotHasKey('repositories', $composer, 'dependencies resolve from Packagist (§32)');
        self::assertFileExists(__DIR__ . '/../../composer.lock', 'the lock is committed (§32)');
    }

    /** @return array<string, mixed> */
    private static function json(string $path): array
    {
        $decoded = json_decode((string) file_get_contents($path), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        return $decoded;
    }
}
