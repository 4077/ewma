# Контроллер (`ewma\Controllers\Controller`) — функциональность

Базовый класс всех узлов-контроллеров. От него наследуются `\Controller` (корневой модуль) и все прикладные контроллеры. Здесь — что умеет контроллер и как этим пользоваться. Общая модель узла — в [nodes.md](nodes.md).

Исходники: `Controllers/Controller.php`, `Controllers/Controller/Meta.php`, `Controllers/Controller/Logger.php`, `Controllers/Call.php`, `Controllers/Controllers.php`.

## Как контроллер появляется и запускается

- Контроллеры создаются не «вручную», а через сервис `Controllers` (`$app->controllers`).
  - `Controllers::getPrototype($absPath)` — находит модуль и класс `\<ns>\controllers\…`, создаёт **прототип** (или «виртуальный» контроллер без файла).
  - `Controllers::call($path, $data, $caller)` — клонирует прототип, проставляет `__meta__` и вызывает метод.
- Адресация — строкой `<modulePath> <nodePath>[:method][:args][|instance]` (см. [paths.md](paths.md)).
- Если метод не найден — в консоль пишется предупреждение (не исключение). Виртуальные узлы помечаются `__meta__->virtual`.

### Жизненный цикл (переопределяемые хуки)

```
__create()    // создание экземпляра
__recreate()  // повторный запуск singleton-узла
__run()       // перед вызовом метода
  <вызываемый метод>
__done()      // после
```
Плюс внутренний `__run__($method)` — «двигатель»: проверяет доступ и блокировку, зовёт `__run()`, вызывает метод с `__meta__->args`, при необходимости триггерит события, зовёт `__done()`, возвращает результат. И `bindCall($path, Closure)` — задел (в коде помечен «доделать/выбросить»).

## Вложенные контроллеры `xhr` и `app`

Служебные интерфейсы узла размещаются **во вложенных контроллерах того же узла** (на том же относительном пути, в подпапке `xhr/` или `app/`):

- **`xhr`** — интерфейс приёма **XHR-запросов**, предназначенный только для этого (публикуется наружу, вызывается с клиента). Файл: `-/controllers/<путь>/xhr.php`, класс `Xhr`, обычно `public $allow = self::XHR;` (или `self::ALL`). Вызов из основного контроллера/шаблонов: `>xhr:method`.
- **`app`** — интерфейс для **вызовов внутри приложения** (колбэки, обработчики, служебные методы), **без публикации в интернет**. Файл: `-/controllers/<путь>/app.php`, класс `App`. Вызов: `>app:method`.

Основные методы самого узла (рендер `view`, `reload` и т.п.) остаются в **основном** контроллере узла. Не смешивайте: метод, который принимает XHR-запрос, должен жить в `xhr`, а не в основном контроллере.

Пример (узел `ewma/access/ui/users main`): рендер — в `main.php`, XHR-методы (`create`, `delete`, `setFilter`, …) — в `main/xhr.php`.

## Свойства-настройки

| Свойство | Смысл |
|---|---|
| `$app` | экземпляр `\ewma\App\App` |
| `$__meta__` | мета-объект `Controller\Meta` (см. ниже) |
| `$__logger__` | логгер узла (создаётся лениво) |
| `$allow` | битовая маска допустимых источников вызова: `XHR`, `APP` (по умолчанию), `RMT`, `ALL` |
| `$singleton` | если `true` — повторный вызов вернёт тот же экземпляр |
| `$data` | данные, с которыми вызван контроллер |
| `$__input__`, `$__output__` | конвейерные вход/выход |

## Метаданные `__meta__` (`Controller\Meta`)

`id`, `callerId`, `instance`, `moduleNamespace`, `modulePath`, `nodePath`, `absPath`, `nodeId`, `nodeNs`, `virtual`, `module`, `masterModule`, `calledMethod`, `allowForCallPerform`, `locked`, `route`, `baseRoute`, `routeResponse`, `args`. Методы: `setArgs()`, `setData()`.

## Данные вызова

- `data($path=false, $value=null)` — чтение/установка данных вызова (по пути-строке; при передаче `$value` — set и возврат `$this`).
- `dataHas(...$rules)` (protected) — проверка наличия/типов данных. Правило вида `'path type'`, где type ∈ `array,bool,float,int,numeric,object,resource,string,scalar` (несколько правил — через аргументы).

## Конвейер ввода/вывода

- Ввод: `input_($path,$value)`, `inputAA/RA/RR($data)`, `&_input($path=false)`.
- Вывод: `output_($path,$value)`, `outputAA/RA/RR($data)`, `&_output($path=false,$default=null)`.

## Блокировка и логирование

- `lock($message=false)` / `unlock()` — запрет запуска метода (флаг `__meta__->locked`); при `lock` и суперпользователе пишет в консоль.
- `log($content='')` — запись в лог узла (`Controller\Logger` → `logs/…`).

## Адресация и структура узла

| Метод | Что делает |
|---|---|
| `_nodeId($path=false)` | `node id` узла (или относительного пути) |
| `_nodeNs($path=false)` | `nodeNs` (неймспейс узла) |
| `_nodeInstance($path=false)` | `nodeId/instance` |
| `_instance($force=false)` / `instance_($instance)` | чтение/установка инстанса |
| `_p($path=false)` | абсолютный путь к узлу/методу относительно текущего (module-path, не namespace) |
| `_callerP($path=false)` | `_p` у вызывающего |
| `_methodAbsPath($name)` | `absPath:method` |
| `_calledMethodIn($list)` | вызван ли текущий метод из списка |
| `_nodeFilePath($path, $type)` / `_nodeFileAbsPath(...)` | путь к файлу узла (`type`: controllers/js/less/css/templates) |
| `_protected()` / `_public()` / `_publicUrl()` | файловые пути в `tmp`/`files` по `node id` |
| `_route($appendPath=false)` | текущий маршрут (+суффикс) |

## Модуль, приложение, окружение

- Модуль: `_module()`, `_masterModule()`, `_moduleController()`, `_masterModuleController()`.
- Приложение: `_appConfig($path=false)`, `_appName()`, `_appNameIn($names)`.
- Окружение: `_envName($full=false)`, `_envFullName()`, `_envNameIn($names)`.

## Пользователь и доступ

- `_user($field=false)` — текущий пользователь (или его поле).
- `isSuperuser()` — суперпользователь (по `config access/superusers`).
- `a($permissionPattern='')` — проверка права доступа (`$user->hasPermission(...)`).
- Внутренняя `_allowed()` — сверяет `$allow` с `allowForCallPerform` вызывающего.

## Вызовы других узлов

| Метод                                                   | Назначение                                                                                                                           |
| ------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------ |
| `c($path=false, $data=[], $dataMappings=null)`          | вызвать узел/метод; вернуть результат. `$dataMappings`: `true` → `aa($data, $this->data)`, массив → `remap($data, $this->data, ...)` |
| `n($path=false)`                                        | получить контроллер узла (копия прототипа, без запуска)                                                                              |
| `c_($path, $mergeData=[], $mergeMode=RA)`               | прокси-вызов через `_caller()` с объединением данных (`AA`/`RA`/`RR`)                                                                |
| `async($path, $data, $dataMappings)`                    | отложенный запуск через CLI (`nohup ./cli`); результат не возвращается                                                               |
| `proc($path, $data, $dataMappings)`                     | запуск через `processDispatcher->create()` (возвращает процесс)                                                                      |
| `_c($caller=false, $data=[], $instance=false)` (static) | вызвать этот же узел у указанного вызывающего                                                                                        |
| `e($path, $filter=null)` / `se($path, $filter=null)`    | диспетчеры session-/storage-events                                                                                                   |
| `_call($input=false)`                                   | объект `Call` (обёртка вызова)                                                                                                       |
| `_abs()`                                                | `Call`-эксплойт (path+data) относительно вызывающего                                                                                 |

`Call` (`Controllers/Call.php`): `set/path/data/aa/ra/explode/explodeNamed` + `perform($allowForCallPerform)`/`async(...)`. Удобно для отложенных/параметризованных вызовов.

`Controllers` (сервис): `call/getNodeController/getPrototype/getById/explodeToPathAndInstance/renderAbsPath`.

## Хранилища узла (storage / session)

`_dataNode()` — общее ядро; данные адресуются **по узлу** (модуль + `nodePath` + инстанс).

| Метод | Хранилище |
|---|---|
| `&d($path=false, $data=[], $mergeMode=AA)` | storage (БД, персистентно) |
| `&s($path=false, $data=[], $mergeMode=AA)` | session |
| `&otherS($key, $path=false, $data=[], $mergeMode=AA)` | session другого ключа |
| `&dmap_/smap_($path, $mappings='*')` | записать данные узла в `data` |
| `&_dmap/_smap($path, $mappings='*')` | прочитать данные узла из `data` |
| `&dmap/smap($path, $mappings='*')` | то и другое |

Путь в `d()`/`s()` может содержать `:` — часть до него адресует **узел**, после — **данные внутри** него. `mergeMode`: `AA` (дополнить), `RA` (дополнить+перезаписать), `RR` (заменить).

## Представление и ассеты

| Метод | Назначение |
|---|---|
| `v($path=false, $data=[])` | создать `View` по шаблону узла; сам проставляет `__NODE_ID__` и `__INSTANCE__` |
| `css()` | подключить LESS узла (+ vars/imports) |
| `js()` | подключить JS узла (можно с вызовом) |
| `jsCall()` / `jsRaw($code)` | добавить JS-вызов / сырой JS |
| `jquery($input=false)` | `JqueryBuilder` для JS-манипуляций; `$input` — селектор (возможно с путём-узлом `path:selector`) |
| `_selector($input=false)` | селектор по `node id` (с учётом инстанса) |
| `widget()` | обёртка над `jquery()->widget(...)` |
| `_w($path)` | виджет-хендл `selector|nodeId` |
| `console($input)` | вывод в браузерную консоль |

## Модели / ячейки / поля (pack/unpack)

`unpackModel/unxpackModel/packModel/xpackModel`, `packModels/unpackModels`, `unpackCell/unxpackCell/packCell/xpackCell`, `unpackField/unxpackField/packField/xpackField` — обёртки над глобальными `pack_model/unpack_model/...` (ссылки на модели/ячейки/поля строкой; `x*` — с шифрованием). По умолчанию читают из `data('model'|'cell'|'field')`.

## Cookies

`_cookie($name)` — чтение, `cookie_($name, $value=null, $timeout=false, $path=false)` — запись (через `response`).

## Роутинг

- `route($pattern=false, $matchCallback=false)` — сопоставить текущий маршрут с шаблоном; вернуть `ResolvedRoute` либо `BlackHole` (если не совпало).
- `routeResponse()` — вернуть и очистить сохранённый ответ маршрута.
- `ResolvedRoute::to($callPath, $data, $callback)` — выполнить узел при совпадении (см. модуль `ewma-routers`).

## Шпаргалка по группам

| Группа | Методы |
|---|---|
| Данные | `data`, `dataHas` |
| Конвейер | `input_*`, `_input`, `output_*`, `_output` |
| Вызовы | `c`, `n`, `c_`, `async`, `proc`, `_c`, `_call`, `_abs` |
| Хранилища | `d`, `s`, `otherS`, `dmap*`, `smap*` |
| Представление | `v`, `css`, `js`, `jsCall`, `jsRaw`, `jquery`, `widget`, `_selector`, `_w` |
| Адресация | `_p`, `_nodeId`, `_nodeNs`, `_nodeInstance`, `_instance`, `instance_`, `_route`, `_nodeFilePath` |
| Контекст | `_module`, `_masterModule`, `_moduleController`, `_appConfig`, `_appName`, `_envName` |
| Доступ | `_user`, `isSuperuser`, `a`, `lock`, `unlock` |
| Роутинг | `route`, `routeResponse` |
| Прочее | `log`, `console`, `_cookie`, `cookie_`, `bindCall` |

## Заметки

- `async()`/`proc()` не возвращают результат синхронно.
- `v()`, `css()`, `js()`, `jquery()` — основные точки сборки UI узла.
- Хранилища «липкие»: `d()`/`s()` живут между запросами (storage) или в рамках сессии.
- В коде есть пометки `todo` (в т.ч. на `d/s` — «сделать как у css», на `async` — «ничего не возвращает в output», на `bindCall`).
