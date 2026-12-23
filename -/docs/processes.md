# Система процессов

Фоновое выполнение узлов в отдельных CLI-процессах: запуск, мониторинг (вывод/прогресс/ошибки), управление сигналами и IPC. Используется очередью (`std-queue`), командным центром (`ewma-call-center`), `Controller::proc()/async()` и UI `ewma-process-dispatcher`.

Исходники: `Process/ProcessDispatcher.php`, `Process/Process.php`, `Process/AppProcess.php`, `Process/Signals.php`; ядровые узлы `ewma/-/controllers/main/process*`; корневой `modules/-/controllers/processHandler.php`; хелпер `process()` в `ewma/-/src/helpers.php`.

## Каталоги и файлы

`ProcessDispatcher::boot()` создаёт:

```
proc/pids/                     # по каталогу на процесс
proc/pids/<pid>/call.json      # исходный вызов [path, data]
proc/pids/<pid>/input.json     # входные данные (можно менять на лету)
proc/pids/<pid>/output.json    # вывод процесса
proc/pids/<pid>/config.json    # { outputs: [файлы, куда дублировать вывод], errors: [...] }
proc/pids/<pid>/progress.json  # прогресс
proc/pids/<pid>/signal         # текущий сигнал (см. Signals)
proc/pids/<pid>/xpid           # внешний id процесса
proc/pids/<pid>/alive.lock     # lock, удерживаемый живым процессом
proc/locks/<md5>.lock          # блокировки (flock)
proc/tmp/<name>.json           # временный вывод для wait()
proc/xpids.json                # карта xpid -> pid
public_html/proc/<xpid>.json   # публичное состояние (output/progress/errors/terminated)
logs/proc.log                  # лог процессов
```

Два идентификатора:
- **pid** — внутренний, случайный 5-значный (`rand(11111,99999)`), имя каталога в `proc/pids`. Это НЕ OS-pid.
- **xpid** — внешний (`k()`), для клиента: `public_html/proc/<xpid>.json`, мапа `proc/xpids.json`.

## Классы

### `ProcessDispatcher` (сервис `$app->processDispatcher`)

- `create($path, $data)` — новый `Process` + `setCall`.
- `open($pid)` / `openByXpid($xpid)` — открыть существующий процесс.
- pid/xpid: `getNewPid/getNewXPid`; мапа `xpidsMapAdd/Remove/getPidByXPid`; `removeXPid`.
- `cleanup()` — удаляет terminated xpid-файлы старше 60 c и осиротевшие `proc/pids/<pid>` через `cleanupOrphanedPids()`.
- `clearTerminatedXPids()` — алиас `cleanup()`.
- `cleanupOrphanedPids($graceSeconds = 60, $includeLegacy = false)` — удаляет осиротевшие `proc/pids/<pid>`: папка старше grace-периода, `alive.lock` свободен (`flock` берётся). Папки без `alive.lock` (legacy) пропускаются, если `$includeLegacy` не true.
- пути: `getPidDir/getXPidFilePath/getTmpOutputFilePath/getLockFile(Path)`.
- `log()` — пишет в узел `\ewma~process`.

### `Process` (сторона, запускающая процесс)

- Создание: `Process::create($dispatcher)` (pid+xpid, файлы, мапа), `Process::open($pid, $dispatcher)`.
- Настройка: `setCall($call)`, `user(\ewma\access\models\User)`, `lock($instance)`, `pathLock($instance)` (см. «Блокировки»).
- **`run($input = [])`**:
  - если блокировка занята — процесс не стартует, каталог чистится, возвращается `false`;
  - иначе пишет `call.json`/`input.json` и запускает CLI-команду:
    ```
    nohup ./cli [-u '<login>'] -j '<processHandler:handle + { "<label> <env>" : pid, "call": call }>' 2>&1 | ./cli-dt >> logs/proc.log &
    ```
    через `exec` (с временным `chdir(app root)`); pid передаётся дочернему процессу в данных. Возвращает `$this`.
- **`wait()`**: добавляет временный output-файл в `config.outputs`, ждёт исчезновения каталога `proc/pids/<pid>` (опрос `usleep(100000)`), читает и удаляет временный output.
- Сигналы: `pause()/resume()/togglePause()/break()/isPaused()` — запись в файл `signal`.
- Ввод: `input_()/inputAA/RA/RR` — перечитывает `input.json`, меняет и пишет сигнал `UPDATE_INPUT`.
- Чтение: `_output($path)` (output.json), `_progress()`; `addOutput($filePath)` (добавить получателя вывода); `getPid()/getXPid()`.

### `Signals`

```
NONE = 0, PAUSE = 1, RESUME = 2, BREAK = 3, UPDATE_INPUT = 4
```

### `AppProcess` (сервис `$app->process`, сторона запущенного процесса)

`declare(ticks=1)` (для pcntl).

- `boot()` — если задан `$app->getPid()` (мы в дочернем процессе), инициализирует файлы.
- **`run()`** — `readInput()`, регистрирует `SIGTERM → break`, затем выполняет исходный вызов: `$app->c()->_call(getCall())->perform()`. Именно это вызывает `processHandler:handle`.
- `handleIteration($sleepMs = false)` — обработка сигналов в цикле процесса (пауза до RESUME, `UPDATE_INPUT` → перечитать ввод, `BREAK` → вернуть `true`; опц. пауза). Используется воркерами (напр. `std-queue`).
- `terminate()` — помечает xpid.json `terminated = time()`, удаляет `proc/pids/<pid>` и закрывает `alive.lock`.
- `boot()` — открывает `proc/pids/<pid>/alive.lock` и держит `flock(LOCK_EX)` всё время жизни процесса; lock снимается ядром при завершении/падении процесса.
- Вывод: `output_()/outputAA/RA/RR` → `output.json` + во все файлы из `config.outputs` + в `xpid.json`.
- Ошибки: `error($message)` → в `config.errors` и `xpid.json`.
- Прогресс: `progress($current, $total = null, $comment = false, $data = [])` (считает `percent`).
- Ввод: `_input($path)`; `getCall()/getPid()/getXPid()`.
- Чтение `config`/`signal` кешируется по `mtime`.

### Хелпер `process()`

```php
process()  // $app->process, если у текущего процесса есть pid; иначе BlackHole
```
Применяется **внутри** процессного узла (там, где `AppProcess` активен).

## Поток запуска

1. Код вызывает `$this->proc('>path', $data)` (или `processDispatcher->create(...)->run()`).
2. `Process::run` формирует CLI-команду и стартует дочерний процесс; pid передаётся ему в данных.
3. Дочерний `./cli` поднимает App; `processHandler:handle` ставит pid (`App::setPid`), вешает на `app/terminate` → `AppProcess::terminate`, зовёт `$app->process->run()`, который выполняет исходный call.
4. Внутри узла пишут вывод/прогресс/ошибки через `$app->process` (или `process()`).
5. Запускающая сторона либо `wait()` (блокирующе), либо клиент следит по `xpid.json`.
6. Управление: ядровые XHR-узлы по `xpid`.

## Управление и UI

- Ядро `\ewma~process`:
  - `main/process:cleanup` (алиас `main/process:clearTerminatedXPids`);
  - `main/process/xhr:pause|resume|break` (по `xpid`) → `$app->processDispatcher->openByXpid(...)->pause()/resume()/break()`.
- Модуль [ewma-process-dispatcher](../modules/ewma-process-dispatcher/README.md) — UI-просмотр `proc/pids/*` (pid, syspid, call/output/signal, mtime).
- [std-queue](../modules/std-queue/README.md) — воркер в отдельном процессе, `handleIteration()` в цикле.
- [ewma-call-center](../modules/ewma-call-center/README.md) — асинхронные команды.

## Блокировки

`Process::lock($instance)` (файл по `md5($instance)`) и `Process::pathLock($instance)` (по `jmd5([callPath, instance])`) → `fopen(proc/locks/<name>.lock,'w')` + `flock(LOCK_EX|LOCK_NB)`. Если блокировка занята — `run()` не запускает процесс (защита от параллельного выполнения одного и того же).

## Особенности и подводные камни

- **IPC через файлы** + `flock`; согласованность зависит от ФС (локальная — ок).
- `wait()` — активный опрос (100 мс) до исчезновения каталога процесса.
- **pid — свой, не OS-pid.** Реальный системный pid вычисляется в `ewma-process-dispatcher` через `ps`. Соответствие — в мапе xpid↔pid.
- В `AppProcess::getConfig()` есть вероятный баг: `$this->configFileMTime = filemtime($this->configFileMTime)` (передаётся не путь) — кеширование config может работать некорректно при частых изменениях.
- `errors.json` в `Process::initFiles` не создаётся (по умолчанию есть `config.json` с `outputs`); ошибки пишутся в файлы из `config.errors` по мере появления.
- Данные процесса дублируются в `public_html/proc/<xpid>.json` (публично) — **не кладите туда секреты**.
- `Async` (`Controller::async`) — отдельный, более простой механизм (просто `nohup ./cli` без pid-инфраструктуры); не путать с полноценными процессами через `proc()`.

## Связанные документы

- [controller.md](controller.md) — `proc()/async()`.
- [overview.md](overview.md) — bootstrap и CLI-вход.
- Модули: `std-queue`, `ewma-process-dispatcher`, `ewma-call-center`.
