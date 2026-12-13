# Пути узлов и резолвер

Адрес узла в ewma — **строка**. Это одновременно гибко и коварно: строку легко собрать динамически, но легко и ошибиться. Резолвер превращает её в каноническую форму `modulePath nodePath`.

## Канонический (absolute) путь

```
<modulePath> <nodePath>[:method][:args][|instance]
```

- разделитель модуля и узла — **пробел**;
- `:method` — метод контроллера; `:args` — аргументы;
- `|instance` — инстанс (второй «экземпляр» того же узла); **всегда в самом конце**, после метода и аргументов.

Разбор: `Paths::separateAbsPath()` (split по пробелу), `Controllers::renderAbsPath()` (добавляет `:method[:args][|instance]`).

Внутри хранится как `modulePath + ' ' + nodePath`. `node id` (для CSS/JS) — производное: `namespace_модуля__путь_узла` (см. [nodes.md](nodes.md)).

## DSL относительных путей (префиксы)

Резолвер (`ewma\Paths\Resolver::resolve($path, $basePath)`) определяет тип по **первому символу**:

| Префикс | Смысл | Примеры |
|---|---|---|
| `/` | от корня **корневого модуля** (или путь модуля) | `/main`, `/main/view`, `/abc main`, `/abc/def main/view` |
| `\` | от **неймспейса** модуля | `\abc main`, `\abc\def main/view`, `\abc/def main/view` |
| `^` | относительно **мастер-модуля** | `^`, `^abc`, `^abc/def`, `^abc main`, `^abc/def main/view` |
| `@` | относительно **родительского модуля** | `@`, `@abc`, `@abc/def`, `@abc main` |
| `<` / `<<` | относительно **одного из N родительских** (число `<` = глубина вверх) | `<abc`, `<<abc/def main/view` |
| `>` | **вложенный узел** (внутри текущего узла) | `>abc`, `>abc/def` |
| `~` | сокращение для `main` | `\ewma~logs` = `\ewma main/logs` |
| `#` | **не путь**, а **handler-source** (обрабатывается `handlers()->render`) | `#modules/ewma-access:importCat` |
| (нет префикса) | относительно **текущего модуля** | `abc`, `abc/def`, `abc main` |

### Короткие формы (`replaceShorts`)

- `^`  → `^ main`
- `>`  → `>main`
- `@`  → `@main`

### Тильда (`replaceTildes`)

`~` превращается в `main`, при этом нормализуются слеши и добавляется пробел, разделяющий часть модуля и часть узла:

- `\ewma~logs` → `\ewma main/logs` (неймспейс `ewma`, узел `main/logs`);
- `~css` → `main/css` (узел `main/css` текущего модуля).

Правила: нельзя два пробела, пробел не может стоять правее первой тильды; лишние слеши вокруг пробелов убираются.

## Как это выглядит в коде

- `$this->_p($path)` — абсолютный путь относительно текущего контроллера (через `Controllers::renderAbsPath`).
- `$this->c($path, $data)` — вызвать узел/метод по пути (`path:method`).
- `$this->n($path)` — получить контроллер узла.
- `$this->_nodeId($path)` / `_nodeNs($path)` — `node id`/`nodeNs` для произвольного относительного пути.
- `$this->_nodeFilePath($path, $type)` — путь к файлу узла (`type` = `controllers|js|less|css|templates`) — используется при сборке ассетов и рендере шаблонов.

`#`-пути (`#source`) в `Controllers::call` идут в `handlers()->render($source, $data)` — это вызов **обработчика** (`ewma-handlers`), а не узла.

## Кеш резолвера

Результаты `resolve($path, $basePath)` кешируются в памяти и в `cache/pathResolver` (`keyPath => resolved`). Кеш пишется на `app/terminate` (отключается `noSave()`). Есть защита/логирование аномалий (`pathResolverScalarBug`). Сброс — удалить `cache/pathResolver` или `\ewma~cache:reset`.

## Разобранный пример

Пусть текущий контроллер — узел `cp/modules` модуля `ewma\dev\ui` (т.е. `basePath = "ewma/dev/ui cp/modules"`).

| Вызов | Первый символ | Тип | Результат (модуль / узел) |
|---|---|---|---|
| `>xhr:view` | `>` | вложенный узел | `ewma/dev/ui` / `cp/modules/xhr` |
| `>content:view` | `>` | вложенный | `ewma/dev/ui` / `cp/modules/content` |
| `@tag` | `@` | родительский модуль | родитель `ewma/dev` / узел `tag` |
| `^modules` | `^` | мастер-модуль | мастер-модуль текущего / узел `modules` |
| `\std\ui dialogs~` | `\` | по неймспейсу | `std/ui` / `dialogs` |
| `#modules/ewma-access:importCat` | `#` | handler | вызов обработчика |
| `/main/view` | `/` | от корневого модуля | `modules/-` / `main/view` |

### Правило: `\` — только namespace

`\` всегда означает **namespace** модуля, а не путь модуля.

- `\std\ui\auth login` — правильно.
- `\std-ui-auth login` — ошибка: `std-ui-auth` — это **путь модуля**, а не namespace.
- Путь модуля — только с `/`: `/std-ui-auth login`.

`_p('>...')` возвращает module-path absolute (`/module-path node`), а не namespace. Для явных вызовов из кода используйте namespace (`\std\ui\auth login`).

## Подводные камни

1. **Пробел — значимый разделитель.** `abc main` (модуль + узел) ≠ `abc main/view`. Лишний/недостающий пробел — самая частая ошибка.
2. **Регистр неймспейсов** в `\`-путях должен совпадать с реальным неймспейсом модуля.
3. **`^`/`@`/`<` ведут «в модули», а не «в узлы»** — понимание дерева модулей (master/parent) критично.
4. **Кеш резолвера** может пережить правки — при странных путях сбросьте `cache/pathResolver`.
5. **`#` — это не узел.** Такой путь уходит в `handlers()`, и обработчик может быть не найден (тогда пусто/ошибка в логе).
6. **`node id` ≠ путь.** Для CSS/JS/шаблонов нужен именно `node id` (плоский), а не строка пути.

## Связанные документы

- [nodes.md](nodes.md) — что такое узел и `node id`.
- [modules.md](modules.md) — дерево модулей (master/parent).
- [../modules/ewma-routers.md](../modules/ewma-routers/README.md) и [../modules/ewma-handlers.md](../modules/ewma-handlers/README.md) — `#`-обработчики и роутинг.
