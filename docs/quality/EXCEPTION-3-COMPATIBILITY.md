# Exception 3 compatibility

Historical record. From 8.2.0 on, the package requires `kariricode/exception` ^3.0 only.

> This record was written while the change was prepared, on the revisions and versions it names.
> It is history: version 8.2.0 carries the change, and [QD-V4110-COMPLIANCE](QD-V4110-COMPLIANCE.md) holds the
> gates and the decisions of that release.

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

## Runtime correctness and coverage follow-up

The subsequent candidate corrects strict-schema incompatible default
handling, ignored file-sink lifecycle closure and the distinction between
JSON array roots and objects with sequential numeric keys. Recovery,
checkpoint corruption, schema coercion, source and validation boundaries
are exercised without excluding tests or changing the benchmark reference.

The local PHP 8.4.29 suite passes 612 tests and 14,496 assertions.
PHPStan maximum, Psalm level 1, complexity (726 methods, zero accepted
breaches), coding style, performance audit, documentation examples and
secret scan pass. The PHP 8.4.28 / Valgrind 3.24.0 benchmark remains
42,686,190 instructions with OPcache (-2.08%) and 32,923,451 with JIT
(-2.29%); both are within the original 1% tolerance.

Xdebug 3.4.5 branch coverage is measured in separate unit-class,
integration-group and conformance runs, plus individual source tests
where combined instrumentation terminates abnormally. The native
PHPUnit coverage objects merged in both forward and reverse order report
2,118/2,278 lines (92.98%) and 2,134/2,490 branches (85.70%) overall;
Core reports 1,411/1,492 lines (94.57%) and 1,549/1,721 branches (90.01%).
All tests participate; no source or test exclusions were added. The
branch totals are those reported by this exact instrumentation run,
not the previous source revision's totals.

Local coverage meets the Specification 4.10.3 section 19.5 floors.
The full remote quality campaign and independent security admission
remain required before release.
