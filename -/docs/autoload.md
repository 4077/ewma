# Автозагрузка

Фреймворк не использует PSR-4. Есть собственный загрузчик `Ewma\Autoload` с конвенциями и слоем кеша.

## Точка инициализации

`modules/-/src/autoload.php` (`class Autoload::boot($appRoot)`):

1. подключает `vendor/autoload.php` (Composer) — для сторонних пакетов;
2. подключает `modules/ewma/-/src/Autoload.php` (или вендорную копию из `modules-vendor/fed/ewma/...`);
3. зовёт `\Ewma\Autoload::init($appRoot)` и регистрирует `\Ewma\Autoload::load` через `spl_autoload_register`.

## Алгоритм `Ewma\Autoload::load($class)`

Порядок (см. docblock в `Autoload.php`):

1. **Кеш.** Если класс уже в `cache/autoload.php` — берётся путь оттуда (`false` = «класса нет»).
2. **Сегмент `models`.** Если полное имя содержит `\models\` — часть слева = неймспейс модуля, справа — путь внутри `-/models/`:
   `\ewma\models\Session` → `<dir модуля ewma>/-/models/Session.php`.
3. **Сегмент `controllers`.** Если содержит `\controllers\` — слева неймспейс модуля, справа путь внутри `-/controllers/`; **последний сегмент приводится к нижнему регистру** (`lcfirst`):
   `\std\ui\grid\controllers\PerPageSelector` → `<dir>/-/controllers/perPageSelector.php`.
4. **По неймспейсу модуля (`-/src`).** Ищется самый длинный префикс имени класса, совпадающий с неймспейсом какого-либо модуля; остаток — путь внутри `-/src/`:
   `\ewma\App\App` → `modules/ewma/-/src/App/App.php`.
5. **Корневой модуль.** Иначе — поиск в `-/src` корневого модуля.
6. **Composer.** Всё остальное — штатная автозагрузка Composer.

Найденный путь (или `false`) записывается в кеш; при изменениях `Autoload::$cacheUpdated = true`, и после запроса кеш сохраняется (`Autoload::saveCache()` вызывает `index.php` в конце).

## Регистрация модулей для автозагрузки

`init()` жёстко регистрирует модуль `ewma` (локальный `modules/ewma`, если есть, иначе вендорный). Остальные модули регистрируются позже, при подъёме `Modules` (`ewma\Modules\Modules::load()` вызывает `Autoload::registerModule($ns, $path, $dir)` для каждого). Т.е. автозагрузка классов прикладных модулей становится доступной **после** инициализации сервиса `modules`.

## Кеш `cache/autoload.php`

Файл-массив `class => relativePath | false`. Пишется через `awrite`. Ускоряет поиск и фиксирует «отрицательные» результаты. Сбрасывать — удалить `cache/autoload.php` (или общий `\ewma~cache:reset`).

## Примеры «класс → файл»

| Класс | Файл |
|---|---|
| `ewma\App\App` | `modules/ewma/-/src/App/App.php` |
| `ewma\models\Session` | `modules/ewma/-/models/Session.php` |
| `std\ui\grid\controllers\PerPageSelector` | `modules/std-ui-grid/-/controllers/perPageSelector.php` |
| `\Controller` (корень) | `modules/-/src/Controller.php` |
| `\Model` | `modules/-/src/Model.php` |
| `\Schema` | `modules/-/src/Schema.php` |
| `\DB` | `modules/-/src/DB.php` |
| `\BlackHole` | `modules/-/src/BlackHole.php` |

## Подводные камни

1. **Регистр важен.** В `controllers` последний сегмент класса понижается (`lcfirst`), поэтому файл `perPageSelector.php` для класса `PerPageSelector`. В остальных местах регистр должен совпадать с диском (на case-sensitive ФС несоответствие = «класс не найден»).
2. **Порядок важен.** Классы прикладных модулей ищутся только после регистрации модулей (сервис `modules`). До `Modules::boot()` они неавтозагружаемы.
3. **`models`/`controllers` — это сегменты, а не просто подстроки.** Наличие сегмента `models`/`controllers` в **любом** месте имени переключает ветку поиска.
4. **Кеш может «залипнуть».** Отрицательные результаты тоже кешируются: если файл появился позже — нужно сбросить `cache/autoload.php`.
5. **`ewma` регистрируется дважды** логикой (в `init()` и далее), но повторная регистрация идемпотентна (`registerModule` не перезаписывает существующий неймспейс).

## Связанные документы

- [modules.md](modules.md) — откуда берутся неймспейсы модулей.
- [nodes.md](nodes.md) — контроллеры и их неймспейсы.
