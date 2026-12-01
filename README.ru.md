# Class Discovery

[English](README.md)

Независимый от фреймворка поиск PHP 8.2+ классов в явно выбранных Composer
sources. Библиотека строит один детерминированный план совпадений и передаёт
подходящие классы готовым listener objects, не превращая engine в service
locator.

Публичный API остаётся pre-1.0. Текущая тестовая версия —
`v1.0.0-alpha.2`; стабильный release ещё не опубликован.

## Когда библиотека подходит

Используйте пакет, когда несколько библиотек повторяют bootstrap «прочитать
Composer classes, проверить attributes и собрать registry». Он предоставляет:

- production-поиск по PSR-4 и classmap из одного явно выбранного
  `composer.json`;
- повторяемые типизированные targets listener для class attributes, method
  attributes и отношений class/interface;
- загрузку path-backed candidates только из их authoritative files и полный
  match plan до первого callback;
- готовые listener instances, включая явный PSR-11 provider;
- opt-in compiled listeners, которые могут загрузить собственный проверенный
  результат и не участвовать в source collection;
- безопасные diagnostics с исходным исключением в `previous`.

Пакет не сканирует все установленные dependencies, не изменяет container, не
создаёт прикладные attribute objects автоматически, не выбирает cache freshness
и не определяет формат domain registry artifact. Эти решения принадлежат host
application или listener.

## Требования

- PHP 8.2 или новее;
- `ext-json`;
- `composer/class-map-generator` 1.9;
- `psr/container` 1.x или 2.x.

## Установка alpha-версии

Alpha-теги публикуются через Packagist. Укажите точную тестовую версию, чтобы
Composer не выбрал другую pre-release автоматически:

```bash
composer require romanfedorskij/class-discovery:1.0.0-alpha.2
```

В contributor checkout установите dependencies и запустите packaged example:

```bash
composer install
php examples/basic/run.php
```

Ожидаемый результат example:

```text
Discovered ClassDiscoveryExample\ConsoleAction as console.action (1 match, 1 callback)
```

Для локальной разработки с uncommitted changes отдельный consumer может вместо
этого использовать Composer path repository, указывающий на checkout:

```bash
composer config repositories.class-discovery path /absolute/path/to/class-discovery
composer require romanfedorskij/class-discovery:@dev
```

## Bootstrap

Listener объявляет принимаемые metadata. Engine отражает application attribute,
но создание его object оставляет listener. Следующий host bootstrap предполагает,
что `$container` — PSR-11 container приложения:

```php
<?php

use Wolfcharaa\ClassDiscovery\Bridge\Psr11\PsrContainerListenerProvider;
use Wolfcharaa\ClassDiscovery\ClassAttributeTarget;
use Wolfcharaa\ClassDiscovery\ComposerJsonSource;
use Wolfcharaa\ClassDiscovery\DiscoveredClass;
use Wolfcharaa\ClassDiscovery\DiscoveryEngine;
use Wolfcharaa\ClassDiscovery\DiscoveryListener;
use Wolfcharaa\ClassDiscovery\MatchCollection;

#[Attribute(Attribute::TARGET_CLASS)]
final readonly class RegisterService
{
    public function __construct(public string $id) {}
}

#[RegisterService('clock')]
final class ClockService {}

#[ClassAttributeTarget(RegisterService::class)]
final class ServiceDiscoveryListener implements DiscoveryListener
{
    /** @var array<string, class-string> */
    private array $services = [];

    public function listen(DiscoveredClass $class, MatchCollection $matches): void
    {
        foreach ($matches->classAttributes() as $match) {
            /** @var RegisterService $attribute */
            $attribute = $match->attribute->newInstance();
            $this->services[$attribute->id] = $class->name();
        }
    }

    public function finalize(): void
    {
        // Здесь проверяется или публикуется полный application-owned registry.
    }
}

$report = (new DiscoveryEngine())->run(
    sources: [new ComposerJsonSource(__DIR__ . '/composer.json')],
    listeners: new PsrContainerListenerProvider(
        container: $container,
        listenerIds: [ServiceDiscoveryListener::class],
    ),
);
```

Зарегистрируйте `ServiceDiscoveryListener` как готовый service в PSR-11
container приложения. `PsrContainerListenerProvider` разрешает все перечисленные
IDs до source scan; engine никогда не запрашивает у container найденные classes.

Для method attributes добавьте `MethodAttributeTarget` и явно выберите
`MethodScope::Declared` или `MethodScope::Effective`. Для structural matching
используйте `TypeTarget` с autoloadable class или interface.

## Повторное использование compiled result listener

Реализуйте `CompiledListener`, только когда listener может загрузить и проверить
собственный результат без сканирования application sources. Метод `prepare()`
выбирает путь текущего запуска:

```php
use Wolfcharaa\ClassDiscovery\CompiledListener;
use Wolfcharaa\ClassDiscovery\CompiledListenerState;

final class ServiceDiscoveryListener implements CompiledListener
{
    public function prepare(): CompiledListenerState
    {
        $registry = $this->artifacts->loadIfValid();
        if ($registry === null) {
            return CompiledListenerState::DiscoveryRequired;
        }

        $this->registry = $registry;

        return CompiledListenerState::Ready;
    }

    // Targets, listen(), finalize() и typed result принадлежат приложению.
}
```

Это частичный fragment: `$artifacts` и `$registry` — domain-owned values.
`Ready` означает, что результат уже загружен и проверен, а не только наличие
cache file. Такой listener не получает вызовы `listen()` и `finalize()`.
`DiscoveryRequired` включает обычный shared scan.

Когда готовы все listeners, engine не materializes и не collects sources, а
`sources: []` допустим. Иначе ordered source list должен быть непустым. Mixed
набор сканируется один раз; callbacks получают только обычные listeners и
compiled listeners, запросившие discovery.

Пакет не решает, нужно ли stale result пересобрать, отвергнуть или принять. Dev
policy может выбрать refresh-on-stale, а production policy — потребовать
artifact с build identity и завершиться ошибкой. Полный контракт приведён в
[руководстве по compiled listener](docs/ru/compiled-listeners.md), runnable
example — в `examples/compiled/run.php`.

## Выбор source

| Source | Когда выбирать | Граница |
| --- | --- | --- |
| `ComposerJsonSource` | Package или application владеет Composer manifest | Читает production `psr-4`, `classmap` и `exclude-from-classmap`, раскрывает classmap `*`, игнорирует `autoload-dev` и dependencies |
| `ExplicitRootSource` | Bootstrap владеет точным набором files/directories | Сканирует только эти roots |
| `ExplicitSymbolSource` | Bootstrap уже знает точные class names | Использует активный autoloader и не сканирует directories |
| `DiscoverySource` | Существующие sources не выражают нужный catalog | Реализация передаёт candidates через `SourceCollector` и не загружает symbols самостоятельно |

Sources и listeners сохраняют caller order; targets и repeated attributes —
declaration order. Catalog symbols и reflected methods используют стабильную
canonical sort. Точные duplicates схлопываются, conflicting declarations
завершают работу до dispatch.

`ComposerJsonSource` разрешает paths относительно manifest, включая `../`,
несколько PSR-4 roots и настроенный `vendor-dir`. Root внутри vendor не
выбирается, vendor и excluded directories отсекаются до traversal. Вложенные
directory symlinks не обходятся; передайте сам symlink как explicit root, если
его target выбран намеренно.

## Matching semantics

- Несколько targets одного listener используют OR-семантику для dispatch. Если
  совпал хотя бы один target, listener получает один callback для class со
  всеми class, method и type matches от всех своих targets. Если нужны
  одновременно class AND method metadata, listener проверяет обе отфильтрованные
  коллекции до выполнения side effects.
- Class attributes берутся только с найденного class; PHP не наследует их от
  parent class.
- `AttributeMatchMode::Exact` использует case-insensitive class identity PHP и
  проверяет, разрешает ли native `Attribute` нужный class/method location.
  `InstanceOf` проверяет отношение attribute class/interface.
- `MethodScope::Declared` рассматривает все visibility, объявленные найденным
  class. `MethodScope::Effective` добавляет inherited public/protected methods,
  но не недоступные private methods parent class.
- Interfaces, traits и enums могут попасть в catalog и reflection, но не
  dispatch. Abstract classes остаются dispatchable и могут совпасть с
  `TypeTarget`.

Matches сохраняют порядок listener targets, canonical method order и native
порядок repeated attributes. Matching возвращает `ReflectionAttribute`
metadata и не создаёт application attributes; вызов `newInstance()` остаётся
решением listener. Руководство
[по комбинированию listener targets](docs/ru/listener-targets.md) показывает OR,
application-level AND, callback/report counts и runnable example.

## Расширение source collection

Реализуйте `DiscoverySource`, только если built-in source models не могут
описать catalog. Добавьте точные symbols в `collect()` и при необходимости
запишите files/directories, влияющие на freshness:

```php
use Wolfcharaa\ClassDiscovery\DiscoverySource;
use Wolfcharaa\ClassDiscovery\SourceCollector;

final readonly class GeneratedCatalogSource implements DiscoverySource
{
    /** @param array<class-string, string> $classMap */
    public function __construct(private array $classMap) {}

    public function collect(SourceCollector $collector): void
    {
        foreach ($this->classMap as $class => $file) {
            $collector->path($class, $file);
            $collector->resource($file);
        }
    }
}
```

Source также может вызвать `autoload()` для точного symbol, которым уже владеет
активный autoloader. Не сохраняйте collector, не загружайте symbols, не
сканируйте unrelated packages и не работайте с container: после `collect()`
engine закрывает collector и сам выполняет loading, validation и dispatch.

Если integration adapter нужны дешёвые freshness inputs до discovery,
реализуйте optional `DescribedDiscoverySource`. Built-in Composer и
explicit-root sources уже возвращают opaque configuration fingerprint и
canonical resources без cataloguing или загрузки declarations. Hashing policy,
artifacts, locks и publication остаются ответственностью host.

Полный [custom-source guide](docs/ru/custom-sources.md) показывает placement,
composition, optional input descriptions, invocation, failures и verification.
Shared example запускается из checkout или установленного package:

```bash
php examples/custom-source/run.php
# custom_source_candidates=1 matches=1 resources=1 described_resources=1
```

## Lifecycle и failure boundary

`DiscoveryEngine::run()` выполняется синхронно и допускает повторные вызовы.
Каждый run:

1. materializes listeners и проверяет их targets;
2. prepares compiled listeners и немедленно возвращает report, если все готовы;
3. только при необходимости discovery materializes sources и строит полный
   class catalog;
4. загружает path-backed candidates и вычисляет matches для всех active
   listeners;
5. вызывает `listen()` один раз для каждого совпавшего class;
6. после успешных deliveries вызывает `finalize()` один раз для каждого
   listener, участвовавшего в discovery.

`finalize()` вызывается и для discovery listener без matches. Ready compiled
listener не получает dispatch или finalization. Ошибка preparation, listener
или finalization немедленно останавливает run. Более ранние effects могут уже
существовать, поэтому перед повтором host должен их reconcile или обеспечить
idempotency.

На bootstrap boundary перехватывайте `DiscoveryFailed`. Его diagnostics
содержат безопасный package context; исходная причина доступна через
`getPrevious()`.

## Документация

- [Индекс русской документации](docs/ru/README.md)
- [Generated public API](docs/reference/public-api.md)
- [Diagnostics и retry boundary](docs/ru/diagnostics.md)
- [Compiled-listener lifecycle](docs/ru/compiled-listeners.md)
- [Custom source extension](docs/ru/custom-sources.md)
- [Packaged agent integration skill](resources/skills/class-discovery-integration/SKILL.md)
- [Changelog](CHANGELOG.md)

## Разработка

```bash
composer install
composer check
composer test:coverage
composer archive:check
```

`test:coverage` требует Xdebug или PCOV и проверяет минимум 90% line coverage
для `src/`. `archive:check` собирает Composer TAR, устанавливает его unpacked
contents без development dependencies и path symlink и запускает все shipped
examples.

Лицензия: [MIT](LICENSE).
