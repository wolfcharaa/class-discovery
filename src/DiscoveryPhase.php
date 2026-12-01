<?php

declare(strict_types=1);

namespace Wolfcharaa\ClassDiscovery;

enum DiscoveryPhase: string
{
    case Configuration = 'configuration';
    case ListenerPreparation = 'listener_preparation';
    case SourceCollection = 'source_collection';
    case CatalogValidation = 'catalog_validation';
    case Loading = 'loading';
    case Matching = 'matching';
    case ListenerDispatch = 'listener_dispatch';
    case ListenerFinalization = 'listener_finalization';
}
