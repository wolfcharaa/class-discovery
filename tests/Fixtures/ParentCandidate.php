<?php

declare(strict_types=1);

namespace Wolfcharaa\ClassDiscovery\Tests\Fixtures;

use Wolfcharaa\ClassDiscovery\Tests\HandlerMarker;

abstract class ParentCandidate
{
    #[HandlerMarker('inherited')]
    final public function inheritedHandler(): void {}
}
