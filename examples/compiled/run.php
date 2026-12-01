<?php

declare(strict_types=1);

namespace ClassDiscoveryCompiledExample;

use Wolfcharaa\ClassDiscovery\ClassAttributeTarget;
use Wolfcharaa\ClassDiscovery\CompiledListener;
use Wolfcharaa\ClassDiscovery\CompiledListenerState;
use Wolfcharaa\ClassDiscovery\DiscoveredClass;
use Wolfcharaa\ClassDiscovery\DiscoveryEngine;
use Wolfcharaa\ClassDiscovery\DiscoveryListener;
use Wolfcharaa\ClassDiscovery\ExplicitSymbolSource;
use Wolfcharaa\ClassDiscovery\MatchCollection;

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
final readonly class DiscoverableService
{
    public function __construct(public string $id) {}
}

#[DiscoverableService('console.action')]
final class ConsoleAction {}

#[ClassAttributeTarget(DiscoverableService::class)]
final class CompiledServiceListener implements CompiledListener
{
    /** @var array<string, class-string> */
    private array $services = [];

    public function __construct(private readonly string $artifactPath) {}

    public function prepare(): CompiledListenerState
    {
        if (!is_file($this->artifactPath)) {
            return CompiledListenerState::DiscoveryRequired;
        }

        $contents = file_get_contents($this->artifactPath);
        if ($contents === false) {
            throw new \RuntimeException('The compiled service artifact is not readable.');
        }
        $document = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        $services = \is_array($document) ? ($document['services'] ?? null) : null;
        if (!\is_array($document) || ($document['schema'] ?? null) !== 1 || !\is_array($services)) {
            throw new \RuntimeException('The compiled service artifact has an unsupported shape.');
        }

        $loaded = [];
        foreach ($services as $id => $class) {
            if (!\is_string($id) || !\is_string($class) || !class_exists($class)) {
                throw new \RuntimeException('The compiled service artifact contains an invalid entry.');
            }
            $loaded[$id] = $class;
        }
        $this->services = $loaded;

        return CompiledListenerState::Ready;
    }

    public function listen(DiscoveredClass $class, MatchCollection $matches): void
    {
        foreach ($matches->classAttributes() as $match) {
            $attribute = $match->attribute->newInstance();
            if (!$attribute instanceof DiscoverableService) {
                throw new \LogicException('Unexpected discovery attribute.');
            }
            $this->services[$attribute->id] = $class->name();
        }
    }

    public function finalize(): void
    {
        $contents = json_encode([
            'schema' => 1,
            'services' => $this->services,
        ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);
        $temporary = $this->artifactPath . '.' . bin2hex(random_bytes(6)) . '.tmp';

        try {
            if (file_put_contents($temporary, $contents) === false
                || !rename($temporary, $this->artifactPath)) {
                throw new \RuntimeException('The compiled service artifact could not be published.');
            }
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
    }

    /** @return array<string, class-string> */
    public function services(): array
    {
        return $this->services;
    }
}

$artifact = sys_get_temp_dir() . '/class-discovery-compiled-' . bin2hex(random_bytes(6)) . '.json';

try {
    $buildListener = new CompiledServiceListener($artifact);
    $buildReport = (new DiscoveryEngine())->run(
        sources: [new ExplicitSymbolSource([ConsoleAction::class])],
        listeners: [$buildListener],
    );

    $runtimeListener = new CompiledServiceListener($artifact);
    $runtimeReport = (new DiscoveryEngine())->run(
        sources: [],
        listeners: [$runtimeListener],
    );

    printf(
        "build_discovery=%d runtime_ready=%d services=%d\n",
        $buildReport->discoveryListenerCount,
        $runtimeReport->readyListenerCount,
        \count($runtimeListener->services()),
    );
} finally {
    if (is_file($artifact)) {
        unlink($artifact);
    }
}
