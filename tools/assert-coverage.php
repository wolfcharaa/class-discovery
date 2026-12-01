<?php

declare(strict_types=1);

$arguments = $_SERVER['argv'] ?? [];
if (!is_array($arguments) || count($arguments) !== 3
    || !is_string($arguments[1] ?? null)
    || !is_string($arguments[2] ?? null)) {
    fwrite(STDERR, "Usage: php tools/assert-coverage.php <clover.xml> <minimum-line-percent>\n");
    exit(2);
}

$path = $arguments[1];
$minimum = (float) $arguments[2];
$contents = is_file($path) ? file_get_contents($path) : false;
if (!is_string($contents)) {
    fwrite(STDERR, sprintf("Coverage report `%s` was not found or cannot be read.\n", $path));
    exit(2);
}

preg_match_all('/<metrics\h+([^>]+)\/>/', $contents, $metricMatches);
$lastMetrics = end($metricMatches[1]);
if (!is_string($lastMetrics)) {
    fwrite(STDERR, "Coverage report contains no project metrics.\n");
    exit(2);
}

preg_match_all('/([a-z]+)="([0-9]+)"/', $lastMetrics, $attributeMatches, PREG_SET_ORDER);
$attributes = [];
foreach ($attributeMatches as $match) {
    $attributes[$match[1]] = (int) $match[2];
}

$statements = $attributes['statements'] ?? 0;
$covered = $attributes['coveredstatements'] ?? 0;
if ($statements <= 0 || $covered > $statements) {
    fwrite(STDERR, "Coverage report contains invalid statement metrics.\n");
    exit(2);
}

$percent = ($covered / $statements) * 100;
if ($percent + 0.000_01 < $minimum) {
    fwrite(STDERR, sprintf(
        "Line coverage %.2f%% is below required %.2f%% (%d/%d statements).\n",
        $percent,
        $minimum,
        $covered,
        $statements,
    ));
    exit(1);
}

fwrite(STDOUT, sprintf(
    "Line coverage %.2f%% meets required %.2f%% (%d/%d statements).\n",
    $percent,
    $minimum,
    $covered,
    $statements,
));
