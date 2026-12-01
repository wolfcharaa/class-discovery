<?php

declare(strict_types=1);

namespace ClassDiscoveryCustomSourceExample;

use Wolfcharaa\ClassDiscovery\ClassAttributeTarget;
use Wolfcharaa\ClassDiscovery\DescribedDiscoverySource;
use Wolfcharaa\ClassDiscovery\DiscoveredClass;
use Wolfcharaa\ClassDiscovery\DiscoveryEngine;
use Wolfcharaa\ClassDiscovery\DiscoveryListener;
use Wolfcharaa\ClassDiscovery\DiscoveryResource;
use Wolfcharaa\ClassDiscovery\DiscoverySourceDescription;
use Wolfcharaa\ClassDiscovery\MatchCollection;
use Wolfcharaa\ClassDiscovery\SourceCollector;

$autoloaders = [
    \dirname(__DIR__, 2) . '/vendor/autoload.php',
    \dirname(__DIR__, 4) . '/autoload.php',
];
foreach ($autoloaders as $autoloader) {
    if (is_file($autoloader)) {
        require $autoloader;
        break;
    }
}
if (!interface_exists(DiscoveryListener::class)) {
    fwrite(STDERR, "Composer autoload.php was not found.\n");
    exit(1);
}

#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class Catalogued
{
    public function __construct(public string $id) {}
}

final readonly class GeneratedCatalogSource implements DescribedDiscoverySource
{
    public function collect(SourceCollector $collector): void
    {
        $path = __DIR__ . '/src/CatalogAction.php';
        $collector->path(CatalogAction::class, $path);
        $collector->resource($path);
    }

    public function describe(): DiscoverySourceDescription
    {
        $path = __DIR__ . '/src/CatalogAction.php';

        return new DiscoverySourceDescription(
            configurationFingerprint: hash('sha256', CatalogAction::class . "\0" . $path),
            resources: [new DiscoveryResource($path, false)],
        );
    }
}

#[ClassAttributeTarget(Catalogued::class)]
final class CatalogListener implements DiscoveryListener
{
    public int $candidateCount = 0;

    public function listen(DiscoveredClass $class, MatchCollection $matches): void
    {
        ++$this->candidateCount;
    }

    public function finalize(): void {}
}

$source = new GeneratedCatalogSource();
$description = $source->describe();
$listener = new CatalogListener();
$report = (new DiscoveryEngine())->run(
    sources: [$source],
    listeners: [$listener],
);

printf(
    "custom_source_candidates=%d matches=%d resources=%d described_resources=%d\n",
    $listener->candidateCount,
    $report->matchCount,
    \count($report->resources),
    \count($description->resources),
);
