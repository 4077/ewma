# Ядро ewma — документация модуля

Это документация ядра фреймворка (модуль `ewma`, namespace `ewma`). Файлы лежат в `modules/ewma/-/docs/` и доступны в Obsidian-vault `docs/` по пути `docs/architecture/` (симлинк на эту папку).

## Архитектура ядра

| Документ | О чём |
|---|---|
| [overview.md](overview.md) | Слои, точки входа, bootstrap, режимы запроса (ROUTE/XHR/CLI) |
| [controller.md](controller.md) | Функциональность контроллера: свойства, `__meta__`, `c/n/d/s/v`, ассеты, роутинг |
| [processes.md](processes.md) | Система процессов: запуск, `proc/…`, сигналы, `ProcessDispatcher`/`AppProcess` |
| [service-container.md](service-container.md) | ⚠ Экспериментальная подсистема сервисов: `Service`/`Provider`, ленивый DI, `__branch__`, `$proxy`, грабли, предложения |
| [nodes.md](nodes.md) | Узел = контроллер + less/css + js + tpl; `node id`, изоляция, `__meta__`, `c/d/s/v` |
| [modules.md](modules.md) | Модули, `settings.php`, master/slave, virtual/vendor/external, кеш |
| [config.md](config.md) | Конфиги: `config/env` → `main` + `envs/*`, компиляция в `cache/` и `.docker/.env`, ключи, секреты |
| [models-and-schemas.md](models-and-schemas.md) | Папки `-/models` (Eloquent) и `-/schemas` (blueprint); установка модулей/создание таблиц (задумано) |
| [autoload.md](autoload.md) | Автозагрузка по конвенции (models/controllers/src) |
| [paths.md](paths.md) | DSL путей и резолвер (`/ \ ^ @ < > ~ #`) |

## Документация других модулей

Документы модулей живут в самих модулях — `modules/<модуль>/-/docs/` — и собраны в vault по пути `docs/modules/<модуль>/` (см. [../modules/README.md](../modules/README.md)).
