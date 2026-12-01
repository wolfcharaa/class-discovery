---
doc_id: documentation.index
contract_revision: 3
---
# Class Discovery documentation

[Русский](../ru/README.md) · [Package README](../../README.md)

Class Discovery is a standalone Composer package. It owns explicit source
collection, deterministic matching, safe loading, and listener lifecycle. The
host owns its container, domain registry, compiled artifact format, freshness
policy, publication, and deployment process.

## Start and choose a path

- Run the shortest packaged bootstrap from the [package README](../../README.md).
- Choose `ComposerJsonSource`, `ExplicitRootSource`, or `ExplicitSymbolSource`
  before implementing an extension.
- Implement a [custom source](custom-sources.md) only when those ready sources
  cannot represent an existing catalog; the same guide covers optional cheap
  input descriptions for artifact-owning adapters.
- Use a [compiled listener](compiled-listeners.md) when a listener can load and
  validate its own result without another application scan.
- Read [combine listener targets](listener-targets.md) when one listener uses
  class, method, or type targets together or requires an AND condition.
- Use [diagnostics and retry guidance](diagnostics.md) when bootstrap fails.
- Look up exact exported signatures in the shared
  [generated public API](../reference/public-api.md).

## Observable examples

```bash
php examples/basic/run.php
php examples/custom-source/run.php
php examples/compiled/run.php
```

The examples are shared by both language editions and are also executed from
the Composer distribution archive by `composer archive:check`.

## Current release boundary

The current Packagist test release is `v1.0.0-alpha.2`; no stable tag exists
yet. The package README gives the exact alpha installation command. Public
symbols remain pre-1.0; use only the generated allowlist and avoid types marked
`@internal`.
