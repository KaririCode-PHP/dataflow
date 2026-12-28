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
