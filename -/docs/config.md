# Система конфигов

Конфиг собирается из **базы** + **окружения** в один скомпилированный массив; часть настроек развёртывания (пути к конфигам сервисов) тоже живёт в конфигах окружений и компилируется в `.docker/.env`.

## Файлы

| Файл | Роль |
|---|---|
| `config/env` | одна строка — какое окружение активно: `<app>/<env>` (например `td3/local-fed`). **gitignored** |
| `config/main.php` | база конфига (общие ключи) |
| `config/envs/<app>/<env>.php` | оверрайды конкретного окружения |
| `config/compile.sh` | компилятор (запускает `php:7.4-cli`-контейнер) |
| `config/compile.php` | точка входа компиляции |
| `config/.openssl/{key,iv}` | ключ/iv для шифрования. **gitignored** |

Примеры окружений: `config/envs/td3/{local-fed,local-viktor,dev,crm,prod}.php`.

## Компиляция

`config/compile.sh` → `docker run … php:7.4-cli php /app/config/compile.php` → `ewma\App\Config\Compiler`.

`Compiler::compile()`:

1. **`compileConfig`** — `main.php` + env-файл через `ra()` (глубокий merge); для докера правит подключения: `fixMysqlConnections` (host `<app>_<env>_mysql`), `fixRedisConnection` (host `<app>_<env>_redis`); добавляет `env.path` и `env.host = 0.0.0.0`. Пишет **`cache/config.php`**.
2. **`compileEnvsData`** — рекурсивно сканирует `config/envs/**`, компилирует каждое, оставляет только окружения с тем же `env/local_group` (или без него) и пишет **`cache/envs.php`** (`"app:env" => конфиг`).
3. **`compileEnvFile`** — если `docker/use`, генерирует **`.docker/.env`** (см. ниже).

Результаты — в `cache/` (не коммитятся) и `.docker/.env` (gitignored).

## Рантайм

- `ewma\App\Config`: `getEnvConfigPath()` (из `config/env`), `get()` (из `cache/config.php` или компилирует), `getEnvsConfig()` (из `cache/envs.php`), `getAppName()`, `getEnvName()`.
- `App`: `getConfig($path)`, `getEnvConfig($envName, $path)`, `getEnvFullName()`, `setEnvName()`.
- **Полное имя окружения** — `"<app>:<env>"` (например `td3:local`). Короткое имя дополняется текущим app.
- Доступ к узлам конфига — через `ap($config, 'a/b/c')` (чтение/запись по ссылке).
- Кеши конфига сбрасываются `\ewma~cache:reset` (или перекомпиляцией `config/compile.sh`).

## Ключи конфига (основные)

```
app.name, app.label, app.root        # имя/метка/корень приложения
env.name, env.local_group, env.user  # имя окружения, локальная группа, хост-пользователь
env.host, env.path                   # добавляются компилятором
cli.host, cli.user                   # хост/пользователь для CLI
docker.use                            # использовать ли docker (влияет на компиляцию подключений и .env)
docker.local
docker.network.base                   # базовый адрес окружения, напр. '192.168.201'
docker.network.subnet                 # необязательно; по умолчанию <base>.0/24
docker.services.<svc>.addr            # последний октет сервиса (необязательно — иначе авто)
docker.services.mysql.pass            # root-пароль mysql
docker.services.mysql.etc             # путь к каталогу mysql-конфигов (см. ниже)
docker.services.php.etc               # путь к каталогу php-конфигов (см. ниже)
docker.custom_vars                    # доп. переменные в .docker/.env
mysql.pass, mysql.default_connection, mysql.connections.<name>.{host,user,pass,name,charset,collation}
redis.host, redis.db_index
redis_ws.host, redis_ws.port, redis_ws.db_index   # отдельный redis для std-ws
ws.host, ws.port                                   # WebSocket-шлюз std-ws (host в docker — <app>_<env>_ws)
access.superusers, access.guest_session_timeout, access.user_session_timeout
cookies_prefix                        # префикс cookies (<prefix>_t, <prefix>_k)
openssl.cipher, openssl.ivlen
locale, mkdir_chmod, ssl_hosts
remote-call.{enabled,host,ssl}
```

## Сеть: базовый адрес + авто-октеты

Окружение задаёт **базовый адрес** сети; последний октет каждому сервису присваивается автоматически (по порядку в `docker/services`, начиная с `.2`), либо явно через `services.<svc>.addr`:

```php
// config/envs/td3/local-fed.php
'docker' => [
    'use'     => true,
    'network' => ['base' => '192.168.201'],   // подсеть 192.168.201.0/24
    'services' => [
        'nginx' => ['addr' => 2],              // можно не указывать
    ],
],
```

Компилятор пишет в `.docker/.env`:

```
NET_BASE=192.168.201
NET_SUBNET=192.168.201.0/24
ADDR_NGINX=2
ADDR_PHP=3
ADDR_MYSQL=4
ADDR_ADMINER=5
ADDR_REDIS=6
ADDR_PHPREDISADMIN=7
```

`docker-compose.yml` строит адреса как `${NET_BASE}.${ADDR_<SERVICE>}`. **Порты на хост не публикуются** — хостовый nginx проксирует в контейнеры (см. `docs/app/deployment.md`).

Адреса контейнеров для nginx не хардкодятся: компилятор дополнительно пишет `.docker/host/nginx/upstreams.conf` (upstream'ы `<app>_<env>_app|adminer|redisadmin|ws`), а хостовые конфиги ссылаются на них. Октеты `ws`/`redis_ws` — 8/9 по порядку сервисов в `config/main.php` (явный `addr` не обязателен).

## Пути к конфигам сервисов → `.docker/.env`

Пути к php/mysql-конфигам **не захардкожены** — они задаются в конфиге окружения и компилируются в `.docker/.env`:

```php
// config/envs/td3/local-fed.php
'docker' => [
    'use'      => true,
    'services' => [
        'mysql' => ['etc' => '/etc/mysql/local'],
        'php'   => ['etc' => '/etc/php/local'],
    ],
],
```

Компилятор пишет в `.docker/.env`:

```
APP_NAME=td3_local
NET_BASE=192.168.201
NET_SUBNET=192.168.201.0/24
ADDR_NGINX=2 … ADDR_PHPREDISADMIN=7, ADDR_WS=8, ADDR_REDIS_WS=9
ETC_MYSQL=/etc/mysql/local
ETC_PHP=/etc/php/local
HOST_USER=fed
CLI_MODE_HOST=td3.fw
CLI_MODE_USER=dev
MYSQL_ROOT_PASSWORD=…
```

`docker-compose.yml` монтирует `.${ETC_PHP}/php.ini`, `.${ETC_PHP}/php-fpm.conf`, `.${ETC_MYSQL}`. Значение по умолчанию, если `etc` не задан, — `/etc/php` и `/etc/mysql`.

**Имена папок (`local`, `dev`, `crm`, `prod`, …) — произвольные**, выбраны для удобства; жёсткой привязки к имени окружения нет. Главное — чтобы путь в конфиге окружения совпадал с каталогом в `.docker/etc`.

## Секреты

- Пароли MySQL в `config/envs/*.php` — **закоммичены** (так исторически сложилось).
- `.docker/.env` (с `MYSQL_ROOT_PASSWORD`) — gitignored.
- `config/env` и `config/.openssl` — gitignored.
- Смена openssl-ключа: `\ewma\dev openssl:updateConfig cipher=<cipher>` (пишет `config/.openssl` и правит `config/main.php`).

## Типовой цикл

```bash
# 1) выбрать окружение
echo 'td3/local-fed' > config/env

# 2) перекомпилировать конфиг (обновит cache/config.php, cache/envs.php, .docker/.env)
bash config/compile.sh

# 3) применить к приложению (сбросить кеши)
./cli -j '["\\ewma~cache:reset",{}]'
```

## Замечания

- `config/env` обязателен: без него `Config::getEnvConfigPath()` бросает исключение.
- `envs.php` фильтруется по `env/local_group` — «чужие» локальные окружения не попадают.
- После правок PHP-кода/установки пакетов/`git pull` достаточно `\ewma~cache:reset` (PHP перезапускать не нужно).
- `.docker/etc/redis/redis.conf` сейчас — **каталог**, а compose монтирует его как файл (известная шероховатость).

## Связанные документы

- [../modules/README.md](../modules/README.md) — модули.
- Развёртывание — `docs/app/deployment.md` (модуль `-`).
