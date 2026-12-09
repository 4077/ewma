# Обзор архитектуры

Слоистая архитектура: **точка входа → bootstrap → сервисы → контроллеры-узлы → пути → роутинг → представления**.

## Точки входа

### HTTP — `public_html/index.php`

```php
chdir($appRoot);
include 'modules/-/src/autoload.php';   // свой автозагрузчик
include 'modules/-/src/helpers.php';    // глобальный словарь функций
include 'modules/-/src/constants.php';  // AA/RA/RR
include 'vendor/laravel/framework/.../helpers.php';

Autoload::boot($appRoot);

$app = \ewma\App\App::getInstance($appRoot);
$app->publicRoot = __DIR__;
$app->database->startQueryLog();
$app->request->handle();
```

### CLI — `./cli`

Тот же bootstrap, но `App::getInstance($appRoot, REQUEST_MODE_CLI)` и `request->handleCliRequest($call)`. Вызов задаётся как `path method key=value` либо `--json '[...]'`. Поддерживает `--guest`, `--user/-u`, `--host/-h`, `--force-path/-p`. Хост берётся из `.cli` (`['host' => '...']`).

### Сборка конфига — `config/compile.php`

Отдельная точка входа: компилирует конфиг окружения в `cache/config.php` + `cache/envs.php` и генерирует `.docker/.env`. Запускается через `config/compile.sh`.

## Порядок bootstrap (`App::boot()`)

Порядок критичен (комментарии `#1..#8` в `App.php`):

1. `#1` — cache: задать каталог (`cache`) и режим (PHP-массивы).
2. `#2` — конфиг приложения (`ewma\App\Config::get()`), env-name, имя приложения.
3. `#3` — БД (`database->up()`), зависимость для #6.
4. `#4` — резолвер путей (`paths->resolver->up()`), зависимость для #6.
5. `#5` — контроллеры: корневого модуля, модуля `ewma`, и `requestHandler`; затем `~events:bindDispatchers`.
6. `#6` — авторизация (`access->auth->perform()`) в не-CLI режиме.
7. `#7` — storage и session (`up()`).
8. `#8` — openssl, вычисление host/scheme/url, locale, `Content-type`.

Результат: `$app->rootController` (корневой модуль), `$app->ewmaController`, `$app->requestHandlerController`, `$app->url/host/scheme/mode/route`.

## Слои

```
                ┌────────────────────────────────────────────┐
  HTTP / CLI →  │ index.php / cli  → Autoload → App          │
                └───────────────┬────────────────────────────┘
                                │  App (Service) — держит сервисы
     ┌──────────────────────────┼───────────────────────────┐
     │  Request → маршрутизация по режиму (Route/XHR/CLI)   │
     └───────┬───────────────────────┬──────────────────────┘
             │ Route                 │ XHR / Fetch
             ▼                       ▼
        Router-узлы            requestHandlerController
        (routers/handlers)     `_call([path,data])->perform()`
             │                       │
             └──────────┬────────────┘
                        ▼
              Контроллеры-узлы (Controller + __meta__)
                        │  c()/n()/d()/s()/v()/css()/js()
                        ▼
         Пути (Resolver) · Хранилища (Session/Storage) · БД (Eloquent)
```

## Три режима запроса

`App` различает режимы константами:

| Константа | Значение | Как определяется |
|---|---|---|
| `REQUEST_MODE_ROUTE` | 0 | обычный браузерный GET (рендер страницы) |
| `REQUEST_MODE_XHR` | 1 | `X-Requested-With: XMLHttpRequest` (или `Fetch`) |
| `REQUEST_MODE_CLI` | 2 | запуск через `./cli` |

`Request::handle()`:
- `X-Requested-With: Fetch` → payload JSON с полями `call`, `tab`, `roundelay`.
- `isXmlHttpRequest()` → `call` из POST/GET.
- иначе → route-запрос.

XHR-вызов — это пара `call = [путь, данные]`. Обработка: либо `handlers()->render()` (если путь начинается с `#`), либо `requestHandlerController->_call($call)->perform(XHR)`.

## Что где хранится (кеши)

| Артефакт | Кто пишет |
|---|---|
| `cache/autoload.php` | `Ewma\Autoload` (карта класс→файл) |
| `cache/config.php`, `cache/envs.php` | `ewma\App\Config\Compiler` |
| `cache/modules.php` | `ewma\Modules\Modules` |
| `cache/templates/**` | `ewma\Views\View` (компиляция `.tpl`) |
| `cache/pathResolver`, `cache/routers`, `cache/handlers`, `cache/cssCompiler` | соответствующие сервисы/модули |

**Сброс кеша.** После изменения PHP-кода, установки пакетов (модулей фреймворка или других composer-пакетов) или `git pull` **необходимо и достаточно** выполнить `\ewma~cache:reset` (сброс `cache/`). Перезапускать PHP (php-fpm/opcache) не требуется — кеши пересобираются сами.

## Связанные документы

- [service-container.md](service-container.md) — устройство сервисов («позвоночник» App). ⚠ Это **экспериментальная** подсистема: использовать с осторожностью, в будущем будет заменена.
- [nodes.md](nodes.md) — контроллеры-узлы.
- [modules.md](modules.md), [autoload.md](autoload.md), [paths.md](paths.md).
