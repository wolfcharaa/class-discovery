---
doc_id: guide.listener-targets
contract_revision: 1
---
# Комбинирование listener targets

[English](../en/listener-targets.md) · [Индекс документации](README.md)

Listener может объявить любую повторяемую комбинацию `ClassAttributeTarget`,
`MethodAttributeTarget` и `TypeTarget`. Используйте один listener, когда эти
группы targets формируют один application-owned результат и имеют общий
finalization lifecycle. Для независимых результатов либо отдельных failure и
publication boundaries используйте разные listeners.

## Семантика delivery

Targets используют OR-семантику для решения о delivery, а `MatchCollection`
сохраняет все совпадения:

1. Engine проверяет каждый объявленный target для найденного class.
2. Если совпадений нет, `listen()` для пары listener/class не вызывается.
3. Одно или несколько совпадений дают ровно один вызов `listen()`.
4. Этот вызов получает все class, method и type matches от targets listener.

Поэтому один class-attribute match и три method-attribute matches дают один
callback и четыре matches. `DiscoveryReport::callbackCount` считает deliveries,
а `matchCount` — отдельные matches внутри них.

Используйте typed views в соответствии с принимаемым решением:

```php
$matches->classAttributes();  // list<ClassAttributeMatch>
$matches->methodAttributes(); // list<MethodAttributeMatch>
$matches->types();            // list<TypeMatch>
$matches->all();              // все matches в детерминированном порядке
```

## Требование нескольких групп через AND

У engine нет composite AND target. Объявите все группы, metadata которых нужны
listener, затем проверьте domain condition до изменения его состояния:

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

        // Обе группы совпали. Здесь собирается application-owned результат.
    }

    public function finalize(): void
    {
        // Проверить или опубликовать только принятый результат.
    }
}
```

Это application-level AND filter. Engine всё равно учитывает callback, когда
совпала только одна группа: этот class удовлетворил OR delivery contract
listener. Выполняйте guard до counters, изменения registry, I/O и других domain
side effects, допустимых только для полного условия.

Shared runnable example содержит class с обеими группами и class только с
method group:

```bash
php examples/multiple-targets/run.php
# callbacks=2 matches=3 accepted=1
```

Два classes дают две deliveries и три matches, но listener принимает только
полный class+method case. Полный код находится в
[`examples/multiple-targets/run.php`](../../examples/multiple-targets/run.php).

## Выбор method scope и порядок

- `MethodScope::Declared` рассматривает методы, объявленные найденным class,
  включая любую visibility.
- `MethodScope::Effective` также рассматривает inherited public/protected
  methods, но не недоступные private methods parent class.
- Class attributes являются direct-only: attribute parent class не наследуется.
- Matches сохраняют declaration order targets listener, canonical method order
  и native порядок repeated attributes.
- Каждое repeated application attribute создаёт отдельный match. Повтор одного
  target declaration также повторяет его matches; не дублируйте одинаковые
  targets, если duplicate evidence не требуется намеренно.

Engine строит полный plan для всех active listeners и classes до первого
callback. Неверные target declarations дают `CD008` до source materialization;
matching failures используют `CD030` и происходят до любого listener callback.

## Проверка контракта listener

Тестируйте public path `DiscoveryEngine::run()` с fixtures для:

- class, совпадающего со всеми обязательными группами;
- class, совпадающего только с каждой отдельной группой;
- class без совпадений;
- repeated attributes, когда multiplicity имеет значение;
- ожидаемых `callbackCount`, `matchCount`, принятого domain result и финальной
  publication.

Для compiled listener те же target rules применяются, только когда `prepare()`
возвращает `DiscoveryRequired`. Listener, вернувший `Ready`, не получает ни
`listen()`, ни `finalize()` в этом run.
