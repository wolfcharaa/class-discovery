<?php

declare(strict_types=1);

namespace Wolfcharaa\ClassDiscovery\Tests;

#[\Attribute(\Attribute::TARGET_CLASS)]
final class ChildMarker extends ParentMarker {}
