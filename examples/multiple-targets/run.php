<?php

declare(strict_types=1);

use Wolfcharaa\ClassDiscovery\ClassAttributeTarget;
use Wolfcharaa\ClassDiscovery\DiscoveredClass;
use Wolfcharaa\ClassDiscovery\DiscoveryEngine;
use Wolfcharaa\ClassDiscovery\DiscoveryListener;
use Wolfcharaa\ClassDiscovery\ExplicitSymbolSource;
use Wolfcharaa\ClassDiscovery\MatchCollection;
use Wolfcharaa\ClassDiscovery\MethodAttributeTarget;
use Wolfcharaa\ClassDiscovery\MethodScope;

$autoloaders = [
    dirname(__DIR__, 2) . '/vendor/autoload.php',
    dirname(__DIR__, 4) . '/autoload.php',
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

#[Attribute(Attribute::TARGET_CLASS)]
final readonly class Feature
{
    public function __construct(public string $name) {}
}

#[Attribute(Attribute::TARGET_METHOD)]
final readonly class Handles
{
    public function __construct(public string $operation) {}
}

#[Feature('billing')]
final class BillingFeature
{
    #[Handles('charge')]
    public function charge(): void {}
}

final class MaintenanceFeature
{
    #[Handles('cleanup')]
    public function cleanup(): void {}
}

#[ClassAttributeTarget(Feature::class)]
#[MethodAttributeTarget(Handles::class, MethodScope::Declared)]
final class CompleteFeatureListener implements DiscoveryListener
{
    public int $callbackCount = 0;

    /** @var list<class-string> */
    public array $accepted = [];

    public function listen(DiscoveredClass $class, MatchCollection $matches): void
    {
        ++$this->callbackCount;

        // Targets use OR for delivery. The domain requires class AND method,
        // so reject incomplete collections before changing domain state.
        if ($matches->classAttributes() === [] || $matches->methodAttributes() === []) {
            return;
        }

        $this->accepted[] = $class->name();
    }

    public function finalize(): void {}
}

$listener = new CompleteFeatureListener();
$report = (new DiscoveryEngine())->run(
    sources: [new ExplicitSymbolSource([
        BillingFeature::class,
        MaintenanceFeature::class,
    ])],
    listeners: [$listener],
);

printf(
    "callbacks=%d matches=%d accepted=%d\n",
    $report->callbackCount,
    $report->matchCount,
    count($listener->accepted),
);
