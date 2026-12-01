<?php

declare(strict_types=1);

namespace ClassDiscoveryExample;

use Wolfcharaa\ClassDiscovery\ClassAttributeTarget;
use Wolfcharaa\ClassDiscovery\ComposerJsonSource;
use Wolfcharaa\ClassDiscovery\DiscoveredClass;
use Wolfcharaa\ClassDiscovery\DiscoveryEngine;
use Wolfcharaa\ClassDiscovery\DiscoveryListener;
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
final readonly class Discoverable
{
    public function __construct(public string $id) {}
}

#[ClassAttributeTarget(Discoverable::class)]
final class RecordingListener implements DiscoveryListener
{
    /** @var list<array{class: class-string, id: string}> */
    public array $discovered = [];

    public function listen(DiscoveredClass $class, MatchCollection $matches): void
    {
        foreach ($matches->classAttributes() as $match) {
            $attribute = $match->attribute->newInstance();
            if (!$attribute instanceof Discoverable) {
                throw new \LogicException('Unexpected discovery attribute.');
            }
            $this->discovered[] = ['class' => $class->name(), 'id' => $attribute->id];
        }
    }

    public function finalize(): void {}
}

$listener = new RecordingListener();
$report = (new DiscoveryEngine())->run(
    [new ComposerJsonSource(__DIR__ . '/composer.json')],
    [$listener],
);
$result = $listener->discovered[0] ?? throw new \RuntimeException('Expected one discovered class.');

printf(
    "Discovered %s as %s (%d match, %d callback)\n",
    $result['class'],
    $result['id'],
    $report->matchCount,
    $report->callbackCount,
);
