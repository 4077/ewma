<?php namespace ewma\App\Config;

class Compiler
{
    private $envConfigPath;

    private $appName;

    private $appLocalGroup;

    public function __construct($envConfigPath)
    {
        $this->envConfigPath = $envConfigPath;
    }

    public function compile()
    {
        $config = $this->compileConfig($this->envConfigPath);

        $this->appName = ap($config, 'app/name');
        $this->appLocalGroup = ap($config, 'env/local_group');

        if (!file_exists('cache')) {
            mkdir('cache', ap($config, 'mkdir_chmod') ?: 0755, true);
        }

        file_put_contents('cache/config.php', '<?php return ' . var_export($config, true) . ';', LOCK_EX);

        $this->compileEnvFile();

        $this->compileEnvsData();

        return $config;
    }

    private function compileConfig($envConfigPath)
    {
        $config = aread('config/main.php');

        if ($envConfig = aread(path('config/envs', $envConfigPath) . '.php')) {
            ra($config, $envConfig);

            $config = $this->fixMysqlConnections($config);
            $config = $this->fixRedisConnection($config);
            $config = $this->fixWsConnection($config);
        }

        aa($config, [
            'env' => [
                'path' => $envConfigPath,
                'host' => '0.0.0.0',
            ],
        ]);

        return $config;
    }

    private function fixMysqlConnections($config)
    {
        if (ap($config, 'docker/use')) {
            $mysqlConfig = ap($config, 'mysql');

            $defaultConnectionName = ap($mysqlConfig, 'default_connection') ?: 'default';

            $defaultConnection = [
                'host'      => ap($config, 'app/name') . '_' . ap($config, 'env/name') . '_mysql',
                'user'      => 'root',
                'pass'      => ap($mysqlConfig, 'pass'),
                'name'      => 'main',
                'charset'   => ap($mysqlConfig, 'charset') ?: 'utf8',
                'collation' => ap($mysqlConfig, 'collation') ?: 'utf8_unicode_ci',
            ];

            $defaultConnectionData = ap($mysqlConfig, path('connections', $defaultConnectionName));

            ra($defaultConnectionData, $defaultConnection);

            ap($config, 'mysql/connections/' . $defaultConnectionName, $defaultConnectionData);
        }

        return $config;
    }

    public function fixRedisConnection($config)
    {
        $redisConfig = ap($config, 'redis') ?? [];

        if (ap($config, 'docker/use')) {
            ra($redisConfig, [
                'host' => ap($config, 'app/name') . '_' . ap($config, 'env/name') . '_redis',
            ]);
        }

        aa($redisConfig, [
            'db_index' => 0,
        ]);

        ap($config, 'redis', $redisConfig);

        //
        // отдельный redis для std-ws (redis_ws)
        //

        $redisWsConfig = ap($config, 'redis_ws') ?? [];

        if (ap($config, 'docker/use')) {
            ra($redisWsConfig, [
                'host' => ap($config, 'app/name') . '_' . ap($config, 'env/name') . '_redis-ws',
            ]);
        }

        aa($redisWsConfig, [
            'db_index' => 0,
        ]);

        ap($config, 'redis_ws', $redisWsConfig);

        return $config;
    }

    public function fixWsConnection($config)
    {
        $wsConfig = ap($config, 'ws') ?? [];

        if (ap($config, 'docker/use')) {
            ra($wsConfig, [
                'host' => ap($config, 'app/name') . '_' . ap($config, 'env/name') . '_ws',
            ]);
        }

        aa($wsConfig, [
            'port' => 8000,
        ]);

        ap($config, 'ws', $wsConfig);

        return $config;
    }

    private function compileEnvsData()
    {
        $directory = new \RecursiveDirectoryIterator('config/envs');
        $iterator = new \RecursiveIteratorIterator($directory);

        $envsConfig = [];

        foreach ($iterator as $fileInfo) {
            if ($fileInfo->isFile()) {
                $filePath = $fileInfo->getPathName();

                $envConfigPath = str_replace(['config/envs/', '.php'], '', $filePath);

                $envConfig = $this->compileConfig($envConfigPath);

                $envAppName = ap($envConfig, 'app/name');
                $envLocalGroup = ap($envConfig, 'env/local_group');

                if (!$envLocalGroup || $envLocalGroup == $this->appLocalGroup) {
                    $envName = ap($envConfig, 'env/name');

                    $envFullName = $envAppName . ':' . $envName;

                    $envsConfig[$envFullName] = $envConfig;
                }
            }
        }

        file_put_contents('cache/envs.php', '<?php return ' . var_export($envsConfig, true) . ';', LOCK_EX);
    }

    private function compileEnvFile()
    {
        $config = aread('cache/config.php');

        if (ap($config, 'docker/use')) {
            $envFileRows = [];

            $envFileRows[] = 'COMPOSE_PROJECT_NAME=' . ap($config, 'app/name') . '_' . ap($config, 'env/name');
            $envFileRows[] = '';
            $envFileRows[] = 'APP_NAME=' . ap($config, 'app/name') . '_' . ap($config, 'env/name');
            $envFileRows[] = '';

            //
            // network: базовый адрес окружения; последний октет — по сервисам
            //

            $netBase = $this->getNetBase($config);

            $netSubnet = ap($config, 'docker/network/subnet') ?: $netBase . '.0/24';

            $envFileRows[] = 'NET_BASE=' . $netBase;
            $envFileRows[] = 'NET_SUBNET=' . $netSubnet;
            $envFileRows[] = '';

            $services = ap($config, 'docker/services');

            $serviceAddr = 1;
            foreach ($services as $service => $serviceConfig) {
                if ($addr = ap($serviceConfig, 'addr')) {
                    $serviceAddr = $addr;
                } else {
                    $serviceAddr += 1;
                }

                $envFileRows[] = 'ADDR_' . strtoupper($service) . '=' . $serviceAddr;
            }

            $envFileRows[] = '';

            $etcMysql = ap($config, path('docker/services/mysql/etc')) ?: '/etc/mysql';
            $envFileRows[] = 'ETC_MYSQL=' . $etcMysql;

            $etcPhp = ap($config, path('docker/services/php/etc')) ?: '/etc/php';
            $envFileRows[] = 'ETC_PHP=' . $etcPhp;

            $envFileRows[] = '';
            $envFileRows[] = 'HOST_USER=' . ap($config, 'env/user');
            $envFileRows[] = '';
            $envFileRows[] = 'CLI_MODE_HOST=' . ap($config, 'cli/host');
            $envFileRows[] = 'CLI_MODE_USER=' . ap($config, 'cli/user');
            $envFileRows[] = '';
            $envFileRows[] = 'MYSQL_ROOT_PASSWORD=' . (ap($config, 'docker/services/mysql/pass') ?: ap($config, 'mysql/pass'));
            $envFileRows[] = '';

            $customVars = ap($config, 'docker/custom_vars');

            if ($customVars) {
                foreach ($customVars as $var => $value) {
                    $envFileRows[] = $var . '=' . $value;
                }

                $envFileRows[] = '';
            }

            $envFileContent = implode("\n", $envFileRows);

            if (!file_exists('cache')) {
                mkdir('cache', ap($config, 'mkdir_chmod') ?: 0755, true);
            }

            file_put_contents('.docker/.env', $envFileContent, LOCK_EX);

            $this->compileNginxUpstreams($config);
        }
    }

    private function getNetBase($config)
    {
        $netBase = ap($config, 'docker/network/base');

        if (!$netBase) {
            $legacyAddr = ap($config, 'docker/addr');
            $netBase = '192.168.' . (null !== $legacyAddr ? $legacyAddr : '201');
        }

        return $netBase;
    }

    /**
     * Генерирует upstream'ы для хостового nginx, чтобы в его конфигах
     * не хардкодить IP контейнеров.
     */
    private function compileNginxUpstreams($config)
    {
        $netBase = $this->getNetBase($config);

        $addresses = [];

        $serviceAddr = 1;
        foreach (ap($config, 'docker/services') as $service => $serviceConfig) {
            if ($addr = ap($serviceConfig, 'addr')) {
                $serviceAddr = $addr;
            } else {
                $serviceAddr += 1;
            }

            $addresses[$service] = $serviceAddr;
        }

        $appEnv = ap($config, 'app/name') . '_' . ap($config, 'env/name');

        $upstreams = [
            'app'        => ['nginx', 80],
            'adminer'    => ['adminer', 8080],
            'redisadmin' => ['phpredisadmin', 80],
            'ws'         => ['ws', 8000],
        ];

        $rows = [];

        foreach ($upstreams as $name => [$service, $port]) {
            if (isset($addresses[$service])) {
                $rows[] = 'upstream ' . $appEnv . '_' . $name . ' { server ' . $netBase . '.' . $addresses[$service] . ':' . $port . '; }';
            }
        }

        $filePath = '.docker/host/nginx/upstreams.conf';

        mdir(dirname($filePath));

        file_put_contents($filePath, implode("\n", $rows) . "\n", LOCK_EX);
    }
}
