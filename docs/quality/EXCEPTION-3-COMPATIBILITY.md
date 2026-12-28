# Exception 3 compatibility candidate

The dependency range now accepts published Exception 3.x alongside the
existing 2.x range. No runtime source or benchmark is changed. The
committed lock keeps Contract 2.16.0 and Exception 2.1.10; Composer 2.11.4
regenerated its metadata. A separate actual installation resolved
Contract 2.17.3 and Exception 3.0.0; previous dependency versions were
restored afterward. Symfony development dependencies remain locked.

Both installations passed 531 tests / 9,436 assertions (PHP 8.4.29),
PHPStan maximum, Psalm level 1 and documentation examples (four executable,
35 illustrative). The alternative locked dependency audit passed.

Formal PHP 8.4.28 / Valgrind 3.24.0 instruction counts were identical
across both dependency installations: OPcache 42,686,190 (-2.0787%),
JIT 32,923,451 (-2.2932%). Both lanes passed, GC zero, unchanged baseline
and tolerance of 1%.

DevKit 1.14.2 PHAR SHA-256:
e327eee05cedd853e5a043468ea4ba194b322067cb03e8df3648e28e92eba637.
Local evidence does not establish independent admission. Fresh CI,
security and remaining admission evidence are required.

## Contract coverage follow-up

The test-only follow-up covers aggregation order, type distinction, reset,
validator verdicts and policies, enrichment, field transformations, bounded
deduplication, JSON source modes and sink lifecycle. The new tests preserve
the runtime tree, dependency lock and benchmark inputs. Both actual
Exception ranges pass all 553 tests.

With the pinned PHPUnit 11.5.56 and Xdebug 3.4.5 on PHP 8.4.29,
the complete line run passes 553 tests / 14,240 assertions, covering
2,047/2,272 lines (90.10%) overall and 1,340/1,486 Core lines (90.17%).
The combined branch instrumentation exits with code 11 during the
integration suite. All 553 tests pass with branch instrumentation split
into unit, conformance and five disjoint integration groups. Merging their
native PHPUnit code-coverage objects reports 2,072/2,505 branches (82.71%)
overall and 1,486/1,734 Core branches (85.70%). No tests are excluded.
Core branch coverage remains below the normative floor: G1 is not closed.
