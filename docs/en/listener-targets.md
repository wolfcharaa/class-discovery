---
doc_id: guide.listener-targets
contract_revision: 1
---
# Combine listener targets

[Русский](../ru/listener-targets.md) · [Documentation index](README.md)

A listener may declare any repeatable combination of `ClassAttributeTarget`,
`MethodAttributeTarget`, and `TypeTarget`. Use one listener when those target
groups contribute to one application-owned result and share one finalization
lifecycle. Use separate listeners when they build independent results or need
independent failure and publication boundaries.

## Understand delivery semantics

Targets use OR semantics to decide delivery, while `MatchCollection` preserves
all matches:

1. The engine evaluates every declared target for a discovered class.
2. No match means no `listen()` call for that listener/class pair.
3. One or more matches produce exactly one `listen()` call.
4. That call receives every class, method, and type match produced by the
   listener's targets.

Therefore a class with one class-attribute match and three method-attribute
matches produces one callback and four matches. `DiscoveryReport::callbackCount`
counts deliveries; `matchCount` counts the individual matches inside them.

Use the typed views according to the decision being made:

```php
$matches->classAttributes();  // list<ClassAttributeMatch>
$matches->methodAttributes(); // list<MethodAttributeMatch>
$matches->types();            // list<TypeMatch>
$matches->all();              // every match in deterministic order
```

## Require several groups with AND

The engine has no composite AND target. Declare every group whose metadata the
listener needs, then enforce the domain condition before changing listener
state:

```php
#[ClassAttributeTarget(Feature::class)]
#[MethodAttributeTarget(Handles::class, MethodScope::Declared)]
final class CompleteFeatureListener implements DiscoveryListener
{
    public function listen(DiscoveredClass $class, MatchCollection $matches): void
    {
        if ($matches->classAttributes() === []
            || $matches->methodAttributes() === []) {
            return;
        }

        // Both groups matched. Collect the application-owned result here.
    }

    public function finalize(): void
    {
        // Validate or publish only the accepted result.
    }
}
```

This is an application-level AND filter. The engine still records a callback
when only one group matched, because that class satisfied the listener's OR
delivery contract. Apply the guard before counters, registry mutation, I/O, or
other domain side effects that should occur only for the complete condition.

The shared runnable example includes one class matching both groups and one
class matching only the method group:

```bash
php examples/multiple-targets/run.php
# callbacks=2 matches=3 accepted=1
```

The two classes cause two deliveries and three total matches, but the listener
accepts only the complete class+method case. The full source is in
[`examples/multiple-targets/run.php`](../../examples/multiple-targets/run.php).

## Choose method scope and ordering

- `MethodScope::Declared` considers methods declared by the discovered class,
  including every visibility.
- `MethodScope::Effective` also considers inherited public and protected
  methods, but not inaccessible private parent methods.
- Class attributes are direct-only; a parent class attribute is not inherited.
- Matches preserve listener-target declaration order, canonical method order,
  and native repeated-attribute order.
- Each repeated application attribute produces its own match. Repeating the
  same target declaration also repeats its matches; do not duplicate identical
  targets unless duplicate evidence is intentional.

The engine constructs the complete plan for every active listener and class
before the first callback. Invalid target declarations fail with `CD008` before
source materialization; matching failures use `CD030` and occur before any
listener callback.

## Verify the listener contract

Test the public `DiscoveryEngine::run()` path with fixtures for:

- a class matching every required group;
- a class matching only each individual group;
- a class matching none of them;
- repeated attributes when multiplicity matters;
- expected `callbackCount`, `matchCount`, accepted domain result, and final
  publication.

For a compiled listener, the same target rules apply only when `prepare()`
returns `DiscoveryRequired`. A listener returning `Ready` receives neither
`listen()` nor `finalize()` for that run.
