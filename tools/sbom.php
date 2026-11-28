<?php

declare(strict_types=1);

/**
 * Writes a CycloneDX 1.5 SBOM (JSON) of the dependencies locked in composer.lock.
 *
 * Runtime dependencies (`packages`) get scope "required"; development tools
 * (`packages-dev`) get scope "excluded", because they never ship with the
 * library. The component version is the newest release in CHANGELOG.md.
 *
 * Usage: php tools/sbom.php [output-file]   (default: build/sbom.cdx.json)
 *
 * References: KaririCode Spec V4.3.3 §32; CycloneDX 1.5 JSON specification.
 *
 * @see https://cyclonedx.org/docs/1.5/json/
 */

$root     = dirname(__DIR__);
$output   = $argv[1] ?? $root . '/build/sbom.cdx.json';
$lock     = json_decode((string) file_get_contents($root . '/composer.lock'), true, flags: JSON_THROW_ON_ERROR);
$composer = json_decode((string) file_get_contents($root . '/composer.json'), true, flags: JSON_THROW_ON_ERROR);

preg_match('/^## \[(\d+\.\d+\.\d+)\]/m', (string) file_get_contents($root . '/CHANGELOG.md'), $release);
$version = $release[1] ?? '0.0.0';

$component = static function (array $package, string $scope): array {
    $entry = [
        'type'    => 'library',
        'bom-ref' => "pkg:composer/{$package['name']}@{$package['version']}",
        'name'    => $package['name'],
        'version' => $package['version'],
        'scope'   => $scope,
        'purl'    => "pkg:composer/{$package['name']}@{$package['version']}",
    ];

    $licenses = array_map(static fn(string $id): array => ['license' => ['id' => $id]], $package['license'] ?? []);
    if ($licenses !== []) {
        $entry['licenses'] = $licenses;
    }

    $shasum = $package['dist']['shasum'] ?? '';
    if ($shasum !== '') {
        $entry['hashes'] = [['alg' => 'SHA-1', 'content' => $shasum]];
    }

    return $entry;
};

$uuid = bin2hex(random_bytes(16));
$uuid = substr($uuid, 0, 8) . '-' . substr($uuid, 8, 4) . '-4' . substr($uuid, 13, 3) . '-'
    . dechex(8 + random_int(0, 3)) . substr($uuid, 17, 3) . '-' . substr($uuid, 20, 12);

$bom = [
    'bomFormat'    => 'CycloneDX',
    'specVersion'  => '1.5',
    'serialNumber' => "urn:uuid:{$uuid}",
    'version'      => 1,
    'metadata'     => [
        'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
        'tools'     => [['vendor' => 'KaririCode', 'name' => 'tools/sbom.php']],
        'component' => [
            'type'     => 'library',
            'bom-ref'  => "pkg:composer/{$composer['name']}@{$version}",
            'name'     => $composer['name'],
            'version'  => $version,
            'purl'     => "pkg:composer/{$composer['name']}@{$version}",
            'licenses' => [['license' => ['id' => $composer['license']]]],
        ],
    ],
    'components' => [
        ...array_map(static fn(array $p): array => $component($p, 'required'), $lock['packages'] ?? []),
        ...array_map(static fn(array $p): array => $component($p, 'excluded'), $lock['packages-dev'] ?? []),
    ],
];

if (!is_dir(dirname($output))) {
    mkdir(dirname($output), 0o775, true);
}

file_put_contents($output, json_encode($bom, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n");
fwrite(STDOUT, sprintf(
    "SBOM %s: %d runtime, %d development components\n",
    $output,
    count($lock['packages'] ?? []),
    count($lock['packages-dev'] ?? []),
));
