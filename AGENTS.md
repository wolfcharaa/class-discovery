# Class Discovery agent navigation

This repository is a reusable Composer package. Use the global `development`
skill for implementation and verification. Keep framework integrations at the
composition boundary and do not add automatic discovery side effects.

## Start here

1. Read [README.md](README.md) for the supported bootstrap path.
2. Use only symbols documented in `docs/reference/public-api.md`; never import
   implementation types marked `@internal`.
3. For consumer integration, read the packaged
   [`class-discovery-integration` skill](resources/skills/class-discovery-integration/SKILL.md).

## Invariants

- Sources and listeners are explicit, ordered, and materialized before scanning.
- Path-backed candidates load only their catalogued canonical file.
- Build the complete match plan before the first listener callback.
- Preserve original throwables as `previous`; never expose arbitrary nested
  exception messages in public diagnostics.
- Never log, mutate a container, scan all vendor packages, install Composer
  hooks, or own domain registry artifacts.

## Verification

```bash
composer check
composer skills:check
```

Before a release, also validate lowest dependencies, the dist archive, and a
clean installed-consumer example.
