<?php

declare(strict_types=1);

use SebastianBergmann\CodeCoverage\Data\ProcessedCodeCoverageData;

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/coverage-edges.php';

// JSONL gives executable lines; serialized path coverage retains edge hits
// across tests even when JSONL's out_hit snapshot is stale.
$directory = $argv[1] ?? '';
$serializedPath = $argv[2] ?? '';
$changedFiles = array_slice($argv, 3);
$metadata = file_get_contents($directory . '/meta.json');
$records = file($directory . '/coverage.jsonl', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

if ($metadata === false || $records === false) {
    fwrite(STDERR, "Missing PHPUnit JSONL coverage report.\n");
    exit(1);
}

$meta = json_decode($metadata, true, flags: JSON_THROW_ON_ERROR);
if (! is_array($meta) || ($meta['branchCoverage'] ?? null) !== true) {
    fwrite(STDERR, "Coverage report does not contain branch coverage.\n");
    exit(1);
}

$sourceRoot = realpath((string) ($meta['sourceRoot'] ?? ''));
if ($sourceRoot === false || $sourceRoot !== realpath(__DIR__ . '/../src')) {
    fwrite(STDERR, "Coverage source root does not match this checkout.\n");
    exit(1);
}

$serialized = is_file($serializedPath) ? include $serializedPath : null;
$pathCoverage = is_array($serialized) ? ($serialized['codeCoverage'] ?? null) : null;
if (! $pathCoverage instanceof ProcessedCodeCoverageData) {
    fwrite(STDERR, "Missing PHPUnit serialized path coverage.\n");
    exit(1);
}

$functionsByFile = $pathCoverage->functionCoverage();
$linesByFile = $pathCoverage->lineCoverage();

$coverage = [];
foreach ($records as $record) {
    $entry = json_decode($record, true, flags: JSON_THROW_ON_ERROR);
    if (! is_array($entry) || ! is_string($entry['file'] ?? null)) {
        fwrite(STDERR, "Invalid PHPUnit JSONL coverage record.\n");
        exit(1);
    }

    $coverage[$entry['file']] = $entry;
}

$failed = false;
foreach ($changedFiles as $path) {
    $actual = realpath($path);
    if ($actual === false || ! str_starts_with($actual, $sourceRoot . DIRECTORY_SEPARATOR)) {
        fwrite(STDERR, "Changed source path is invalid: {$path}\n");
        $failed = true;
        continue;
    }

    $relative = substr($actual, strlen($sourceRoot) + 1);
    $entry = $coverage[$relative] ?? null;
    if ($entry === null) {
        if (
            array_key_exists($relative, $linesByFile)
            && $linesByFile[$relative] === []
            && ($functionsByFile[$relative] ?? []) === []
        ) {
            echo "{$path}: no executable lines or branches\n";
            continue;
        }

        fwrite(STDERR, "No executable coverage record for changed file: {$path}\n");
        $failed = true;
        continue;
    }

    $linesCovered = ($entry['executable'] ?? -1) === ($entry['executed'] ?? -2)
        && ($entry['uncovered'] ?? []) === [];
    $branchesCovered = true;
    $fileFunctions = $functionsByFile[$relative] ?? [];
    foreach ($entry['symbols'] ?? [] as $symbol) {
        $branches = $symbol['branches'] ?? null;
        if ($branches !== null) {
            $serializedName = str_replace('::', '->', (string) ($symbol['name'] ?? ''));
            if (
                ($branches['executed'] ?? -1) !== ($branches['total'] ?? -2)
                || ! isset($fileFunctions[$serializedName])
            ) {
                $branchesCovered = false;
            }
        }
    }

    $missingEdges = [];
    foreach ($fileFunctions as $function) {
        $branchData = [];
        foreach ($function->branches as $branchId => $branch) {
            $branchData[$branchId] = [
                'line' => $branch->line_start,
                'out' => array_values($branch->out),
                'hit' => $branch->hit !== [],
            ];
        }

        $pathData = [];
        foreach ($function->paths as $coveredPath) {
            $pathData[] = ['path' => $coveredPath->path, 'hit' => $coveredPath->hit !== []];
        }

        if ($branchData !== [] && $pathData === []) {
            $missingEdges[] = 'path coverage was not collected';
        } else {
            array_push($missingEdges, ...uncoveredBranchEdges($branchData, $pathData));
        }
    }

    $branchesCovered = $branchesCovered && $missingEdges === [];

    if (! $linesCovered || ! $branchesCovered) {
        fwrite(STDERR, sprintf(
            "%s: lines %d/%d, uncovered lines %s; missing branch edges %s\n",
            $path,
            $entry['executed'] ?? 0,
            $entry['executable'] ?? 0,
            implode(',', $entry['uncovered'] ?? []),
            implode(', ', $missingEdges) ?: ($branchesCovered ? 'none' : 'incomplete branch count'),
        ));
        $failed = true;
        continue;
    }

    echo "{$path}: 100% lines and branches\n";
}

exit($failed ? 1 : 0);
