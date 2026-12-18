<?php

declare(strict_types=1);

// KaririCode Devkit (kcode) installs the toolchain into .kcode/ and runs it
// with the configs committed at the root (ADR-020). Versions are exact, so
// every run uses the toolchain the gates were last verified with (§32).
// The symfony/* packages are not tools: the mapping bridges' tests need
// them, so they stay in require-dev and resolve in the same tree.
return [
    'quality_profile' => 'kariricode',
    'root_configs' => true,
    'tools' => [
        'phpunit' => '11.5.56',
        'phpstan' => '2.3.7',
        'psalm' => '6.19.1',
        'php-cs-fixer' => '3.95.27',
        'infection/infection' => '0.35.5',
        'tomasvotruba/cognitive-complexity' => '1.2.0',
    ],
    // §13.4 (E-078): SPEC-001 §18 states throughput, so the path of a record
    // is counted in instructions against the committed baseline, within 1%.
    'performance' => [
        'benchmarks' => [
            'dataflow-pipeline' => ['script' => 'tools/quality/lane-pipeline.php'],
        ],
        'modes' => ['opcache', 'jit'],
        'tolerance' => 0.01,
        'instruction_baseline' => 'tools/quality/devkit-instructions.json',
    ],
];
