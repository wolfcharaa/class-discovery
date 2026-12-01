<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$temporary = sys_get_temp_dir() . '/class-discovery-archive-' . bin2hex(random_bytes(6));
if (!mkdir($temporary, 0o775, true)) {
    throw new RuntimeException('Cannot create archive workspace.');
}

try {
    $archive = $temporary . '/class-discovery-current.tar';
    run([...composerCommand(), 'archive', '--format=tar', '--file=class-discovery-current', '--dir=' . $temporary], $root);
    if (!is_file($archive)) {
        throw new RuntimeException('Composer did not create the expected TAR archive.');
    }

    $extract = $temporary . '/package';
    if (!mkdir($extract)) {
        throw new RuntimeException('Cannot create archive extraction directory.');
    }
    (new PharData($archive))->extractTo($extract);

    $paths = [];
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($extract, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST,
    );
    foreach ($iterator as $file) {
        if (!$file instanceof SplFileInfo) {
            throw new RuntimeException('Archive iterator returned an unsupported entry.');
        }
        if ($file->isLink()) {
            throw new RuntimeException('Archive contains a symlink: ' . $file->getPathname());
        }
        $relative = substr($file->getPathname(), strlen($extract) + 1);
        if ($file->isFile()) {
            $paths[] = str_replace('\\', '/', $relative);
        }
    }
    sort($paths);

    $allowedRoots = ['docs', 'examples', 'resources', 'src'];
    $allowedFiles = ['CHANGELOG.md', 'LICENSE', 'README.md', 'README.ru.md', 'composer.json'];
    foreach ($paths as $path) {
        $first = explode('/', $path, 2)[0];
        if (!in_array($path, $allowedFiles, true) && !in_array($first, $allowedRoots, true)) {
            throw new RuntimeException('Unexpected archive member: ' . $path);
        }
        if (preg_match('~(^|/)(tests|tools|vendor|var|build|\.git|\.context|\.agents|\.github)(/|$)~', $path) === 1) {
            throw new RuntimeException('Repository-only path leaked into archive: ' . $path);
        }
    }

    foreach ([
        'README.md',
        'README.ru.md',
        'composer.json',
        'LICENSE',
        'docs/en/README.md',
        'docs/ru/README.md',
        'docs/reference/public-api.md',
        'examples/basic/run.php',
        'examples/compiled/run.php',
        'examples/custom-source/run.php',
        'examples/multiple-targets/run.php',
        'resources/skills/class-discovery-integration/SKILL.md',
        'src/DiscoveryEngine.php',
        'src/CompiledListener.php',
    ] as $required) {
        if (!in_array($required, $paths, true)) {
            throw new RuntimeException('Required archive member is missing: ' . $required);
        }
    }

    $consumer = $temporary . '/consumer';
    if (!mkdir($consumer)) {
        throw new RuntimeException('Cannot create archive consumer directory.');
    }
    file_put_contents($consumer . '/composer.json', json_encode([
        'name' => 'class-discovery/archive-consumer',
        'require' => ['romanfedorskij/class-discovery' => '*'],
        'repositories' => [[
            'type' => 'path',
            'url' => $extract,
            'options' => ['symlink' => false],
        ]],
        'minimum-stability' => 'dev',
        'prefer-stable' => true,
        'config' => ['allow-plugins' => false],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL);
    run([
        ...composerCommand(),
        'update',
        '--no-dev',
        '--no-interaction',
        '--no-progress',
        '--no-scripts',
        '--prefer-dist',
    ], $consumer, ['COMPOSER_CACHE_DIR' => $temporary . '/cache']);

    $installed = $consumer . '/vendor/romanfedorskij/class-discovery';
    if (is_link($installed) || is_dir($consumer . '/vendor/testo') || is_dir($consumer . '/vendor/phpstan')) {
        throw new RuntimeException('Archive consumer contains a symlink or package development dependency.');
    }

    $expectedExamples = [
        'examples/basic/run.php' => 'Discovered ClassDiscoveryExample\ConsoleAction as console.action (1 match, 1 callback)',
        'examples/compiled/run.php' => 'build_discovery=1 runtime_ready=1 services=1',
        'examples/custom-source/run.php' => 'custom_source_candidates=1 matches=1 resources=1 described_resources=1',
        'examples/multiple-targets/run.php' => 'callbacks=2 matches=3 accepted=1',
    ];
    foreach ($expectedExamples as $path => $expected) {
        $actual = trim(output([PHP_BINARY, $installed . '/' . $path], $consumer));
        if ($actual !== $expected) {
            throw new RuntimeException('Archive-installed example failed: ' . $path . ' => ' . $actual);
        }
    }

    fwrite(STDOUT, json_encode([
        'schema' => 1,
        'archive' => basename($archive),
        'sha256' => hash_file('sha256', $archive),
        'members' => count($paths),
        'consumer' => 'passed',
        'examples' => count($expectedExamples),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL);
} finally {
    removeTree($temporary);
}

/** @return list<string> */
function composerCommand(): array
{
    $binary = getenv('COMPOSER_BINARY');
    if (is_string($binary) && $binary !== '') {
        return is_file($binary) ? [PHP_BINARY, $binary] : [$binary];
    }

    return ['composer'];
}

/**
 * @param list<string> $command
 * @param array<string, string> $environment
 */
function run(array $command, string $workingDirectory, array $environment = []): void
{
    output($command, $workingDirectory, $environment);
}

/**
 * @param list<string> $command
 * @param array<string, string> $environment
 */
function output(array $command, string $workingDirectory, array $environment = []): string
{
    $process = proc_open(
        $command,
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        $workingDirectory,
        $environment + getenv(),
    );
    if (!is_resource($process)) {
        throw new RuntimeException('Cannot start command: ' . implode(' ', $command));
    }
    if (!isset($pipes[1], $pipes[2]) || !is_resource($pipes[1]) || !is_resource($pipes[2])) {
        proc_terminate($process);

        throw new RuntimeException('Cannot read command output: ' . implode(' ', $command));
    }
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($process);
    if (!is_string($stdout) || !is_string($stderr)) {
        throw new RuntimeException('Cannot read command output: ' . implode(' ', $command));
    }
    if ($exitCode !== 0) {
        throw new RuntimeException(sprintf(
            "Command failed (%d): %s\n%s\n%s",
            $exitCode,
            implode(' ', $command),
            $stdout,
            $stderr,
        ));
    }

    return $stdout;
}

function removeTree(string $path): void
{
    if (!is_dir($path)) {
        return;
    }
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST,
    );
    foreach ($iterator as $file) {
        if (!$file instanceof SplFileInfo) {
            throw new RuntimeException('Cleanup iterator returned an unsupported entry.');
        }
        if ($file->isDir() && !$file->isLink()) {
            rmdir($file->getPathname());
        } else {
            unlink($file->getPathname());
        }
    }
    rmdir($path);
}
