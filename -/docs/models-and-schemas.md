# Модели и схемы модуля (`-/models`, `-/schemas`)

В каталоге `-/` модуля есть две папки, связанные с данными:

- **`-/models/`** — Eloquent-модели (доступ к таблицам).
- **`-/schemas/`** — описания таблиц (blueprint) — **экспериментально**, использовались в старом установщике модулей.

## `-/models/` — модели

- namespace: `<namespace модуля>\models` (например `std\queue\models\Job`).
- файл: `-/models/<Имя>.php`.
- база: `\Model` — `modules/-/src/Model.php` (`extends Illuminate\Database\Eloquent\Model`):
  ```php
  class Model extends \Illuminate\Database\Eloquent\Model
  {
      public $timestamps = false;
      protected $guarded = ['id'];

      public static function getBuilder() { return \DB::table((new static)->getTable()); }
      public function hasPivot($relation, $relatedModel) { ... }
  }
  ```
- **Автозагрузка:** имя класса с сегментом `models` грузится из `-/models/` (см. [autoload.md](autoload.md)). То есть `std\queue\models\Job` → `modules/std-queue/-/models/Job.php`.
- Конвенции: явное `$table`, связи (`belongsTo/hasMany/belongsToMany` с указанием pivot-таблиц), «наблюдатели» (`XObserver` + `X::observe(...)`), статические геттеры (`getByLogin`, `getByUniqueField`), `use \SleepingOwl\WithJoin\WithJoinTrait` у части моделей.

## `-/schemas/` — схемы таблиц

- namespace: `<namespace модуля>\schemas` (например `std\queue\schemas\Job`).
- файл: `-/schemas/<Имя>.php`.
- база: `\Schema` — `modules/-/src/Schema.php`:
  ```php
  abstract class Schema
  {
      public $table;
      abstract public function blueprint();
  }
  ```
- `blueprint()` возвращает **замыкание**, принимающее `Illuminate\Database\Schema\Blueprint`:
  ```php
  namespace std\queue\schemas;

  class Job extends \Schema
  {
      public $table = 'std_queue';

      public function blueprint()
      {
          return function (\Illuminate\Database\Schema\Blueprint $table) {
              $table->engine = 'InnoDB';
              $table->increments('id');
              $table->string('instance')->default('');
              // ... колонки, индексы
          };
      }
  }
  ```
- Примеры: `std\queue\schemas\Job` → `std_queue`; `ewma\access\schemas\User` → `ewma_access_users`; `ewma\schemas\Session` → `ewma_sessions`.

### Статус: экспериментально

- **В автозагрузке правила для сегмента `schemas` нет** (обрабатываются только `models` и `controllers`, см. [autoload.md](autoload.md)). Поэтому по FQCN класс схемы из `-/schemas/` не поднимается — предполагается читать файлы **сканированием** `-/schemas/*.php` и брать из каждого `$table` + `blueprint()`.
- **Реального потребителя сейчас нет**: `blueprint()` не вызывается нигде в рантайме. Схемы — задел/эксперимент под установщик модулей.
- Объём: ~122 файла схем и ~241 файл моделей; у части модулей модели есть, а схем нет (например `cc`, `std-files`, `std-tags`, `tgBots`) — их предстоит воссоздавать из БД.

## Установка модулей и создание таблиц (задумано)

> Ниже — **план/замысел**, в коде полностью ещё не реализован.

- Модули — это **composer-пакеты** с `"type": "ewma-module"`. Плагин `fed/ewma-module-installer-plugin` (`vendor/fed/...`) лишь определяет путь установки: `modules-vendor/<vendor>/<name>` (локальные модули живут в `modules/`).
- **Цель:** при **первом `require`** пакета создавать таблицы из его `-/schemas/*` — если они ещё не созданы (idempotent install).
- Интерфейс установщика: `\ewma\Interfaces\ModuleInstallerInterface` — сейчас объявляет только `install()`:
  ```php
  interface ModuleInstallerInterface { public function install(); }
  ```
  - Известный установщик: `modules/ewma/-/data/install/main.php` (класс `ewma\installer\Main`) — копирует favicons (legacy, вызывается вручную/узлом `\ewma install:run`).
  - У `ewma-handlers\Installer` есть **нестандартный** `getSchemas()` (заглушка) — идея, не вошедшая в интерфейс.
- **Планируемая миграция:** воссоздать `-/schemas/` во всех модулях по уже существующим таблицам БД, чтобы потом использовать их при установке модулей.

## Замечания

- Схемы **не влияют** на текущее приложение — таблицы уже созданы в БД; схемы нужны для установки «с нуля».
- `blueprint()` — это Illuminate `Blueprint` (движок InnoDB и т.п.), совместим с `ewma\Database` (Capsule).
- При чтении схем вручную учитывай, что имя класса/неймспейс для автозагрузки не сработает — подключай файл по пути.

## Связанные документы

- [modules.md](modules.md) — структура каталога `-` модуля.
- [autoload.md](autoload.md) — как грузятся `models` (и почему `schemas` — нет).
- [overview.md](overview.md) — БД (`ewma\Database\Service`).
