<?php

declare(strict_types=1);

/**
 * @param array<int, array{line: int, out: list<int>, hit: bool}> $branches
 * @param list<array{path: list<int>, hit: bool}> $paths
 * @return list<string>
 */
function uncoveredBranchEdges(array $branches, array $paths): array
{
    $covered = [];

    foreach ($paths as $path) {
        if (! $path['hit']) {
            continue;
        }

        foreach ($path['path'] as $index => $branchId) {
            if (! isset($branches[$branchId])) {
                return ["Invalid branch {$branchId} in covered path"];
            }

            $next = $path['path'][$index + 1] ?? null;
            if ($next !== null) {
                $covered[$branchId][$next] = true;
                continue;
            }

            // Xdebug omits its EXIT sentinel from the path's final node.
            $terminal = array_values(array_filter(
                $branches[$branchId]['out'],
                static fn(int $target): bool => ! isset($branches[$target]),
            ));
            if (count($terminal) > 1) {
                return ["Ambiguous terminal edges at line {$branches[$branchId]['line']}"];
            }
            if ($terminal !== []) {
                $covered[$branchId][$terminal[0]] = true;
            }
        }
    }

    $missing = [];
    foreach ($branches as $branchId => $branch) {
        if (! $branch['hit']) {
            $missing[] = "line {$branch['line']} (branch not executed)";
        }
        foreach ($branch['out'] as $target) {
            if (! isset($covered[$branchId][$target])) {
                $missing[] = "line {$branch['line']} (edge to {$target})";
            }
        }
    }

    return $missing;
}
