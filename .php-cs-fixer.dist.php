<?php

declare(strict_types=1);

// Gate: composer cs-check (KaririCode Spec V4.3.3 §29.1, PER Coding Style).
// PHP-CS-Fixer 3.95 implements PER-CS 3.0; the one 3.1 difference it flags
// (blank lines between attributed parameters) is allowed by 3.1 (Spec E-046).
$finder = PhpCsFixer\Finder::create()
    ->in([__DIR__ . '/src', __DIR__ . '/tests', __DIR__ . '/bench', __DIR__ . '/tools'])
    ->name('*.php');

return (new PhpCsFixer\Config())
    ->setRiskyAllowed(false)
    ->setRules(['@PER-CS3x0' => true])
    ->setFinder($finder);
