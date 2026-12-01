---
doc_id: extension.compiled-listeners
contract_revision: 1
---
# Повторное использование compiled result listener

[English](../en/compiled-listeners.md) · [Индекс документации](README.md)

Используйте `CompiledListener`, когда domain listener может загрузить ранее
собранный registry, provider или другой immutable result и не должен повторно
сканировать проект. Class Discovery решает только, участвует ли listener в
текущем run. Формат и storage artifact, freshness, build identity, validation,
publication и typed result остаются ответственностью listener.

Не реализуйте interface только из-за возможного наличия cache file. Возвращая
`CompiledListenerState::Ready`, listener подтверждает, что результат уже
загружен, проверен и готов к использованию.

## Lifecycle

`DiscoveryEngine::run()` materializes и validates каждый listener и его typed
targets до preparation. Затем в caller order один раз вызывает `prepare()` у
каждого `CompiledListener`.

| Результат preparation | Поведение engine | Ответственность listener |
| --- | --- | --- |
| `Ready` | Исключает listener из matching, `listen()` и `finalize()` | Предоставить загруженный и проверенный domain result |
| `DiscoveryRequired` | Включает listener в обычный shared scan | Собрать результат через `listen()` и проверить или опубликовать его в `finalize()` |
| Исключение | Останавливается до source materialization с `CD013` | Исправить или заменить listener-owned artifact/policy и повторить полный run |

Если готовы все listeners, engine не materializes source iterable, не собирает
candidates, не загружает catalogued candidate classes и не вызывает finalizer.
Target validation всё ещё может autoload точный attribute, class или interface,
названный listener. Для ready path допустим пустой source list. Если discovery
нужен хотя бы одному compiled или ordinary listener, требуется source, а пустой
list даёт `CD004`.

Для mixed listener set sources сканируются один раз, а matches получают только
listeners, запросившие discovery. Diagnostics сохраняют исходный caller index
каждого active listener.

## Реализация, composition и invocation

Обычно domain listener получает storage и policy через constructor. Метод
`prepare()` применяет policy и возвращает одно из двух состояний. Fragment ниже
намеренно частичный; полный executable class использует тот же contract в shared
example.

```php
use Wolfcharaa\ClassDiscovery\CompiledListener;
use Wolfcharaa\ClassDiscovery\CompiledListenerState;

final class RegistryListener implements CompiledListener
{
    public function __construct(
        private RegistryArtifactStore $artifacts,
        private RegistryRefreshPolicy $policy,
    ) {}

    public function prepare(): CompiledListenerState
    {
        $artifact = $this->artifacts->loadIfAccepted($this->policy);
        if ($artifact === null) {
            return CompiledListenerState::DiscoveryRequired;
        }

        $this->registry = $artifact->registry();

        return CompiledListenerState::Ready;
    }

    // Typed target attributes, listen(), finalize() и registry() находятся здесь.
}
```

Placeholder types и `registry` listener принадлежат приложению, а не Class
Discovery. Создайте concrete listener в host bootstrap и передайте тот же
instance в engine:

```php
$listener = new RegistryListener($artifacts, $policy);
$report = (new DiscoveryEngine())->run($sources, [$listener]);
$registry = $listener->registry();
```

Запустите полный example из checkout или установленного package:

```bash
php examples/compiled/run.php
php vendor/romanfedorskij/class-discovery/examples/compiled/run.php
# build_discovery=1 runtime_ready=1 services=1
```

Example показывает extension lifecycle и atomic replacement одного file. Его
небольшая JSON schema намеренно не является production compatibility format.
Production listener должен fail closed для каждой обещанной identity: schema,
content hash, domain configuration fingerprint и application build ID.

## Выбор refresh behavior

Host выбирает listener implementation или constructor policy; engine не читает
environment variables и не определяет freshness.

- Development может вернуть `DiscoveryRequired` для missing/stale result и
  опубликовать замену в `finalize()`.
- Controlled build может явно форсировать `DiscoveryRequired`.
- Production обычно возвращает `Ready` только после strict artifact validation
  и бросает исключение, если обязательный artifact отсутствует, повреждён или
  относится к другой build. Silent live-discovery fallback — policy listener или
  host, а не default пакета.

`prepare()` должен загружать или проверять существующее состояние, а не
публиковать новый внешний effect. Если последующая preparation или discovery
phase завершается ошибкой, более ранние ready listeners не откатываются.

## Publication, failures и verification

`finalize()` — последний domain callback для listener, которому требовался
discovery, поэтому listener может проверить или atomically publish собственный
result. Engine не может сделать несколько listener-owned files одной
transaction: ранний finalizer может завершиться до ошибки следующего. Для
coherent multi-artifact release host должен публиковать во временный
release-specific directory и продвигать один host-owned manifest только после
успешного полного engine run.

Report различает оба пути:

- `readyListenerCount` считает compiled listeners, вернувшие `Ready`;
- `discoveryListenerCount` считает ordinary и compiled listeners, вошедшие в
  discovery;
- `finalizedListenerCount` считает только успешно finalized discovery listeners.

Report не содержит domain result. Получайте его через typed API concrete
listener после возврата `run()`. Проверяйте stale build path и fresh runtime
path, invalid required artifact с `CD013` и all-ready run, который не обращается
к source iterable. Перед реализацией retry прочитайте
[diagnostics](diagnostics.md).
