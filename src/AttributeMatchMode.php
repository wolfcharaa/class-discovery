<?php

declare(strict_types=1);

namespace Wolfcharaa\ClassDiscovery;

/** Selects an exact attribute class or any applied attribute implementing/extending a target type. */
enum AttributeMatchMode
{
    case Exact;
    case InstanceOf;
}
