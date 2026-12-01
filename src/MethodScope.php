<?php

declare(strict_types=1);

namespace Wolfcharaa\ClassDiscovery;

/** Chooses methods declared by the dispatched class or its effective inherited method set. */
enum MethodScope
{
    case Declared;
    case Effective;
}
