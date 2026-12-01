<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$examples = [
    'examples/basic/run.php' => 'Discovered ClassDiscoveryExample\ConsoleAction as console.action (1 match, 1 callback)',
    'examples/compiled/run.php' => 'build_discovery=1 runtime_ready=1 services=1',
    'examples/custom-source/run.php' => 'custom_source_candidates=1 matches=1 resources=1 described_resources=1',
    'examples/multiple-targets/run.php' => 'callbacks=2 matches=3 accepted=1',
];

foreach ($examples as $path => $expected) {
    $process = proc_open(
        [PHP_BINARY, $root . '/' . $path],
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        $root,
    );
    if (!is_resource($process)) {
        throw new RuntimeException('Cannot start example: ' . $path);
    }
    if (!isset($pipes[1], $pipes[2]) || !is_resource($pipes[1]) || !is_resource($pipes[2])) {
        proc_terminate($process);

        throw new RuntimeException('Cannot read example output: ' . $path);
    }
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($process);
    if (!is_string($stdout) || !is_string($stderr)) {
        throw new RuntimeException('Cannot read example output: ' . $path);
    }
    if ($exitCode !== 0 || trim($stdout) !== $expected) {
        throw new RuntimeException(sprintf(
            "Example failed: %s\nExpected: %s\nActual: %s\n%s",
            $path,
            $expected,
            trim($stdout),
            trim($stderr),
        ));
    }
}

fwrite(STDOUT, sprintf("Examples are executable (%d checked).\n", count($examples)));
