---
doc_id: reference.diagnostics
contract_revision: 2
---
# Diagnostics и retry boundary

[English](../en/diagnostics.md) · [Индекс документации](README.md)

`DiscoveryEngine::run()` и
`Bridge\Psr11\PsrContainerListenerProvider` представляют ошибки package как
`DiscoveryFailed`. Метод `diagnostics()` возвращает безопасный structured
context; при переводе исключения на framework или CLI boundary сохраняйте
`getPrevious()`. Сообщение вложенного исключения может содержать application
secrets и не копируется в public diagnostic.

Каждый `DiscoveryDiagnostic` содержит стабильный `code`, lifecycle `phase`,
безопасные `subjectKind`/`subject`, expected/actual при наличии, source path,
тип/индекс listener и class protected cause. Коды ниже входят в стабильный
диагностический контракт 1.x: minor releases могут добавлять коды, но не меняют
несовместимо смысл существующего кода.
Созданный consumer-кодом `DiscoveryFailed` не считается package-owned
diagnostic. Если custom source или iterable бросает его, engine оборачивает
исключение в управляемый lifecycle code (`CD010`, `CD011` или `CD012`) и
сохраняет тот же object в `previous`. Поэтому extension message не может обойти
безопасную public boundary. Public constructor требует непустой список
instances `DiscoveryDiagnostic`.

## Индекс кодов и исправлений

| Code | Phase и владелец исправления | Прямое исправление | Verification и retry |
| --- | --- | --- | --- |
| `CD001` | configuration; PSR-11 composition | Зарегистрировать listener ID и все его dependencies. | Повторно materialize `PsrContainerListenerProvider`; retry безопасен до discovery. |
| `CD002` | configuration; PSR-11 composition | Связать ID с object, реализующим `DiscoveryListener`. | Разрешить provider и запустить bootstrap; до ошибки listener не выполнялся. |
| `CD003` | configuration; source bootstrap | Передавать только instances `DiscoverySource`. | Повторить `DiscoveryEngine::run()`; retry безопасен. |
| `CD004` | configuration; source/bootstrap policy | Передать хотя бы один source, кроме all-ready compiled path. | Успешный report имеет `sourceCount > 0` или `sourceCount === 0` только для all-ready. |
| `CD005` | configuration; listener bootstrap | Передавать только готовые instances `DiscoveryListener`. | Повторить bootstrap; sources ещё не materialized. |
| `CD006` | configuration; listener bootstrap | Удалить повтор того же object; разные instances допустимы. | Проверить `listenerCount` успешного run. |
| `CD007` | configuration; listener bootstrap | Передать хотя бы один listener. | Успешный `run()` возвращает report. |
| `CD008` | configuration; listener declaration | Исправить target type и native class/method flags `Attribute`. | Target validation завершается до preparation/source iteration; retry безопасен. |
| `CD009` | configuration; listener declaration | Добавить `ClassAttributeTarget`, `MethodAttributeTarget` или `TypeTarget`. | Запустить тот же bootstrap и проверить report/result. |
| `CD010` | source collection; source implementation/configuration | Исправить manifest, root, mapping или candidate из diagnostic и проверить protected `previous`. | Повторить run с начала; callbacks не выполнялись. |
| `CD011` | configuration; source provider | Исправить throwing source iterable/generator. | Снова materialize через `run()`; source не собирался. |
| `CD012` | configuration; listener provider | Исправить throwing listener iterable/generator. | Снова materialize через `run()`; source не читался. |
| `CD013` | listener preparation; compiled listener/host policy | Исправить required artifact, dependency или acceptance policy. | Повторять полный run только после reconciliation более раннего preparation state. |
| `CD020` | catalog validation; владелец source catalog | Удалить conflicting case-insensitive symbols или path/autoload entries. | Повторить run и проверить catalog/report counts; callbacks не выполнялись. |
| `CD021` | loading; владелец source/catalog | Обеспечить readable authoritative file с точным symbol/casing без ранней conflicting load. | Сравнить `expected`/`actual`; при необходимости повторить в fresh compatible process. |
| `CD030` | matching; listener target/application metadata | Проверить protected `previous` и исправить metadata target/class из diagnostic. | После исправления повторить run; полный plan не дошёл до dispatch. |
| `CD040` | listener dispatch; listener implementation | Reconcile или удалить более ранние listener-owned effects и исправить `listen()`. | Retry допустим только для idempotent или явно reconciled effects. |
| `CD041` | listener finalization; listener/host publication | Reconcile уже finalized results и исправить `finalize()`. | Retry только после разрешения partial publication; поздние listeners не finalized. |

## PSR-11 composition (`CD001`–`CD002`)

Неверная application composition оставляет configured ID unresolved или
связывает его с посторонним object:

```php
$provider = new PsrContainerListenerProvider(
    container: $container,
    listenerIds: [ServiceDiscoveryListener::class], // binding отсутствует/неверен
);
```

Исправьте application container definition, чтобы тот же ID возвращал готовый
listener, затем вызовите provider через engine:

```php
$container->set(ServiceDiscoveryListener::class, new ServiceDiscoveryListener());

$report = (new DiscoveryEngine())->run(
    [new ComposerJsonSource(__DIR__ . '/composer.json')],
    new PsrContainerListenerProvider($container, [ServiceDiscoveryListener::class]),
);
```

Точный способ registration зависит от host; `$container->set()` — illustrative,
а не API Class Discovery. Verification — успешный `run()` и domain result
listener.

## Bootstrap collections (`CD003`–`CD007`, `CD011`–`CD012`)

Не передавайте class names, factories, повтор одного object или lazy providers,
которые бросают исключение во время iteration:

```php
$engine->run(
    sources: [ComposerJsonSource::class],
    listeners: [$listener, $listener],
);
```

Создайте готовые objects один раз в application composition root:

```php
$engine->run(
    sources: [new ComposerJsonSource(__DIR__ . '/composer.json')],
    listeners: [$listener],
);
```

Для all-ready compiled listeners `sources: []` — единственный допустимый пустой
source case. Configuration failures происходят до source scan, поэтому после
исправления composition retry безопасен.

## Listener targets (`CD008`–`CD009`, `CD030`)

Listener без target metadata или с unavailable/wrong-location attribute не
может определить match plan:

```php
final class ServiceListener implements DiscoveryListener
{
    // Одних listen() и finalize() недостаточно.
}
```

Исправьте declaration application-owned listener и вызовите тот же engine
bootstrap:

```php
#[ClassAttributeTarget(RegisterService::class)]
final class ServiceListener implements DiscoveryListener
{
    // listen() и finalize()
}

$report = $engine->run($sources, [new ServiceListener()]);
```

Для exact matching native declaration `#[Attribute(...)]` у `RegisterService`
должна разрешать выбранный class/method location. `CD030` сохраняет unexpected
reflection cause и также происходит до callback.

## Sources, catalog и loading (`CD010`, `CD020`, `CD021`)

Не позволяйте двум source entries связывать один PHP symbol с разными files и
не смешивайте path/autoload ownership:

```php
$collector->path(App\Handler::class, '/app/src/Handler.php');
$collector->path(App\Handler::class, '/app/generated/Handler.php');
```

Оставьте одну authoritative entry, а freshness resources запишите отдельно:

```php
$collector->path(App\Handler::class, '/app/src/Handler.php');
$collector->resource('/app/src/Handler.php');
```

Для `CD021` поле `expected` — catalogued canonical file, а `actual` — file из
reflection или `null`, если symbol не загружен. Исправьте consumer-owned
catalog/source и повторите run в process, где неверный symbol ещё не defined.

## Compiled preparation (`CD004`, `CD013`)

Не считайте само наличие file готовностью и не включайте silent fallback в
strict production policy:

```php
public function prepare(): CompiledListenerState
{
    return is_file($this->artifact)
        ? CompiledListenerState::Ready
        : CompiledListenerState::DiscoveryRequired;
}
```

Загрузите и проверьте все identities, обещанные host. Возвращайте `Ready` только
с usable typed result; `DiscoveryRequired` — только когда policy разрешает
rebuild. Иначе бросьте исключение, которое engine представит как `CD013`:

```php
public function prepare(): CompiledListenerState
{
    $artifact = $this->store->loadAndValidate($this->buildId);
    if ($artifact === null && $this->policy->allowsRebuild()) {
        return CompiledListenerState::DiscoveryRequired;
    }
    $this->registry = $artifact ?? throw new RuntimeException('Required artifact is unavailable.');

    return CompiledListenerState::Ready;
}
```

Проверяйте build run, fresh all-ready run с untouched source iterable и invalid
required artifact, который завершается до fallback. Если поздняя preparation
падает, более ранние listeners уже могли загрузить state; rollback отсутствует.

## Listener side effects (`CD040`–`CD041`)

Engine строит полный active-listener match plan до первого `listen()`, но не
может откатить application effects. По возможности собирайте данные в памяти
listener и публикуйте atomically в `finalize()`. После ошибки `listen()` или
`finalize()` нельзя автоматически повторять run: сначала reconcile completed
callbacks/artifacts или докажите idempotency. Host, координирующий несколько
artifacts, сам предоставляет release manifest/transaction boundary.
