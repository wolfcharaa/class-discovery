<?php

declare(strict_types=1);

namespace Wolfcharaa\ClassDiscovery;

/**
 * Deterministic inputs which a host may use to decide whether discovery is stale.
 *
 * The configuration fingerprint is source-owned and opaque to the host. The
 * resource list is canonicalized, deduplicated, and sorted, but this value does
 * not prescribe how resource contents or directory trees are fingerprinted.
 */
final readonly class DiscoverySourceDescription
{
    public string $configurationFingerprint;

    /** @var list<DiscoveryResource> */
    public array $resources;

    /** @param list<DiscoveryResource> $resources */
    public function __construct(string $configurationFingerprint, array $resources)
    {
        if (trim($configurationFingerprint) === '') {
            throw new \InvalidArgumentException('A discovery source configuration fingerprint must not be empty.');
        }

        $this->configurationFingerprint = $configurationFingerprint;
        $this->resources = self::normalizeResources($resources);
    }

    /**
     * @param array<array-key, mixed> $resources
     * @return list<DiscoveryResource>
     */
    private static function normalizeResources(array $resources): array
    {
        if (!array_is_list($resources)) {
            throw new \InvalidArgumentException('Discovery source resources must be a list of DiscoveryResource values.');
        }
        $normalized = [];
        foreach ($resources as $resource) {
            if (!$resource instanceof DiscoveryResource) {
                throw new \InvalidArgumentException('Discovery source resources must contain only DiscoveryResource values.');
            }
            if ($resource->path === '') {
                throw new \InvalidArgumentException('A discovery source resource path must not be empty.');
            }

            $path = SourceCollector::canonicalPath($resource->path);
            $normalized[($resource->directory ? 'd:' : 'f:') . $path] = new DiscoveryResource(
                $path,
                $resource->directory,
            );
        }
        $resources = array_values($normalized);
        usort(
            $resources,
            static fn(DiscoveryResource $a, DiscoveryResource $b): int => [
                $a->path,
                $a->directory,
            ] <=> [
                $b->path,
                $b->directory,
            ],
        );

        return $resources;
    }
}
