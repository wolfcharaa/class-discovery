---
doc_id: documentation.index
contract_revision: 3
---
# Документация Class Discovery

[English](../en/README.md) · [README пакета](../../README.ru.md)

Class Discovery — самостоятельный Composer package. Он отвечает за explicit
source collection, deterministic matching, безопасную загрузку и listener
lifecycle. Host владеет container, domain registry, форматом compiled artifact,
freshness policy, публикацией и deployment process.

## Начало работы и выбор пути

- Запустите кратчайший packaged bootstrap из [README пакета](../../README.ru.md).
- До создания extension выберите `ComposerJsonSource`, `ExplicitRootSource` или
  `ExplicitSymbolSource`.
- Реализуйте [custom source](custom-sources.md), только если готовые sources не
  могут представить существующий catalog; это же руководство описывает
  optional дешёвое описание inputs для adapter-owned artifacts.
- Используйте [compiled listener](compiled-listeners.md), когда listener может
  загрузить и проверить собственный результат без нового scan приложения.
- Прочитайте [о комбинировании listener targets](listener-targets.md), когда
  один listener использует вместе class, method или type targets либо требует
  условие AND.
- При ошибке bootstrap обратитесь к [diagnostics и retry guidance](diagnostics.md).
- Точные exported signatures находятся в общем
  [generated public API](../reference/public-api.md).

## Наблюдаемые примеры

```bash
php examples/basic/run.php
php examples/custom-source/run.php
php examples/compiled/run.php
```

Обе языковые версии используют одни examples. Команда
`composer archive:check` также запускает их из Composer distribution archive.

## Текущая release boundary

Текущая тестовая версия на Packagist — `v1.0.0-alpha.2`; стабильный tag пока
отсутствует. README пакета содержит точную команду установки alpha. Public
symbols остаются pre-1.0; используйте только generated allowlist и не
импортируйте types с `@internal`.
