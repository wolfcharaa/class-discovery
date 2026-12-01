---
doc_id: extension.custom-sources
contract_revision: 2
---
# Реализация custom discovery source

[English](../en/custom-sources.md) · [Индекс документации](README.md)

Создавайте custom `DiscoverySource`, только когда `ComposerJsonSource`,
`ExplicitRootSource` и `ExplicitSymbolSource` не могут представить catalog,
которым уже владеет host. Source добавляет declarations; он не загружает
classes, не проверяет attributes, не разрешает services и не публикует domain
registry.

## Реализация и размещение

Размещайте реализацию в consumer application или integration package,
владеющем catalog. Во время `collect()` добавляйте:

- `path($symbol, $file)` для одной authoritative пары class/file;
- `autoload($symbol)`, когда активный autoloader уже владеет точным symbol;
- `resource($path, $directory)` для file или directory, который host может
  включить в собственное freshness evidence.

```php
use Wolfcharaa\ClassDiscovery\DiscoverySource;
use Wolfcharaa\ClassDiscovery\SourceCollector;

final readonly class GeneratedCatalogSource implements DiscoverySource
{
    /** @param array<class-string, string> $catalog */
    public function __construct(private array $catalog) {}

    public function collect(SourceCollector $collector): void
    {
        foreach ($this->catalog as $class => $file) {
            $collector->path($class, $file);
            $collector->resource($file);
        }
    }
}
```

Paths canonicalized при добавлении. Точные duplicate candidates позже
схлопываются; conflicting path/autoload или case-insensitive symbol entries
завершаются ошибкой до первого listener callback. После source collection
collector закрывается, поэтому сохранённая ссылка не может изменить discovery
plan.

## Composition и invocation

Создайте source в application composition root и передайте его тому же public
entrypoint, что и built-in source:

```php
$report = (new DiscoveryEngine())->run(
    sources: [new GeneratedCatalogSource($catalog)],
    listeners: [$listener],
);
```

Полный shared example содержит candidate, source, listener, composition,
invocation и наблюдаемый результат:

```bash
php examples/custom-source/run.php
# custom_source_candidates=1 matches=1 resources=1
```

После установки через Composer используйте:

```bash
php vendor/romanfedorskij/class-discovery/examples/custom-source/run.php
```

## Ошибки и verification

Неверное значение source даёт `CD003`, исключение из `collect()` — `CD010`, а
ошибка source iterable — `CD011`. Conflicting candidates дают `CD020`, неверный
authoritative file — `CD021`. Все ошибки представлены `DiscoveryFailed`, при
наличии сохраняют protected cause и останавливают работу до listener dispatch.

Не бросайте созданный consumer-кодом `DiscoveryFailed` ради собственных stable
codes. На source boundary он остаётся extension throwable: engine нормализует
его в `CD010` (или `CD011` при materialization iterable), сохраняет тот же
object в `previous` и не копирует его message в public diagnostic.

Проверяйте custom source через `DiscoveryEngine::run()`, а не отдельный вызов
`collect()`. Assert должен охватывать domain output, canonical report resources,
duplicate/conflict behavior и отсутствие scan unrelated vendor packages. Правила
исправления и retry приведены в [diagnostics](diagnostics.md).

Не сохраняйте `SourceCollector`, не запускайте новый filesystem scan внутри
listener и не используйте custom source как container/provider abstraction.
Такие решения обходят complete-plan и explicit-composition boundaries пакета.
