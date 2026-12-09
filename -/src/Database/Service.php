<?php namespace ewma\Database;

use ewma\App\App;
use Illuminate\Events\Dispatcher;
use Illuminate\Container\Container;

class Service extends \ewma\Service\Service
{
    protected $services = ['app'];

    /**
     * @var App
     */
    public $app = App::class;

    /**
     * @var \ewma\Database\Database
     */
    public $manager;

    protected function boot()
    {
        $this->manager = new Database;

        foreach ($this->app->getConfig('mysql/connections') as $name => $config) {
            $this->addConnection($name, $config);
        }

        $defaultConnection = $this->app->getConfig('mysql/default_connection');

        $this->manager->getDatabaseManager()->setDefaultConnection($defaultConnection);
        $this->manager->setEventDispatcher(new Dispatcher(new Container));
        $this->manager->setAsGlobal();
        $this->manager->bootEloquent();
    }

    public function addConnection($name, $config)
    {
        $this->manager->addConnection([
                                          'driver'    => $config['driver'] ?? 'mysql',
                                          'host'      => $config['host'],
                                          'database'  => $config['name'],
                                          'username'  => $config['user'],
                                          'password'  => $config['pass'],
                                          'charset'   => $config['charset'] ?? 'utf8',
                                          'collation' => $config['collation'] ?? 'utf8_unicode_ci',
                                          'prefix'    => '',
                                      ],
                                      $name);
    }

    private $queryLogSettings;

    public function startQueryLog()
    {
        $this->queryLogSettings = &appd('\ewma~queryLog');

        $enabled = ap($this->queryLogSettings, 'enabled');

        if (null === $enabled) {
            appd('\ewma~queryLog', [
                'enabled'  => false,
                'settings' => [
                    'max_requests' => 10000,
                    'slow_log'     => [
                        'enabled'      => false,
                        'threshold_ms' => 100,
                    ],
                ],
            ]);
        }

        if ($enabled) {
            \DB::enableQueryLog();

            return true;
        }
    }

    public function writeQueryLog($requestLogString, $requestDuration)
    {
        $slowLogEnabled = ap($this->queryLogSettings, 'settings/slow_log/enabled');
        $slowLogThreshold = ap($this->queryLogSettings, 'settings/slow_log/threshold_ms');

        //
        //
        //

        $queryLog = \DB::getQueryLog();

        $rows = [];
        $slowRows = [];
        $queriesDataRows = [];

        $totalSqlDuration = 0;

        foreach ($queryLog as $n => $queryLogItem) {
            $query = vsprintf(str_replace(['%', '?'], ['%%', '\'%s\''], $queryLogItem['query']), $queryLogItem['bindings']);

            $queryDuration = $queryLogItem['time'];

            $totalSqlDuration += $queryDuration;

            //

            $row = \Carbon\Carbon::now()->toDateTimeString() . ' ' . $this->app->instanceRandomCode . ' [' . str_pad(\ewma\Data\Formats\Numeric::parseDecimal($queryDuration, 2), 8, ' ', STR_PAD_LEFT) . ' ms] ' . $query . PHP_EOL;

            $rows[] = $row;

            //

            if ($slowLogEnabled && $queryDuration > $slowLogThreshold) {
                $slowRows[] = $row;
            }

            //

            $queriesDataRows[] = j_([
                                        'app_irc'   => $this->app->instanceRandomCode,
                                        'duration'  => $queryLogItem['time'],
                                        'statement' => $queryLogItem['query'],
                                        'query'     => $query,
                                    ]) . PHP_EOL;
        }

        $sqlDurationRate = $totalSqlDuration / (float)$requestDuration * 100;

        array_unshift(
            $rows,
            'REQUEST............: ' . $requestLogString . PHP_EOL,
            'request duration...: ' . \ewma\Data\Formats\Numeric::parseDecimal($requestDuration, 2) . PHP_EOL,
            'sql duration.......: ' . \ewma\Data\Formats\Numeric::parseDecimal($totalSqlDuration, 2) . PHP_EOL,
            'sql duration rate..: ' . \ewma\Data\Formats\Numeric::parseDecimal($sqlDurationRate, 2) . '%' . PHP_EOL,
            'queries............: ' . count($rows) . PHP_EOL,
            PHP_EOL
        );

        // ruquests

        $requestFilePath = 'logs/mysql/requests/' . $this->app->instanceRandomCode . '.log';

        write($requestFilePath, $rows);

        // queries data

        $queriesDataLogFilePath = 'logs/mysql/queries_data.log';

        if (!file_exists($queriesDataLogFilePath)) {
            write($queriesDataLogFilePath);
        }

        $queriesDataLogFile = fopen($queriesDataLogFilePath, 'a');

        foreach ($queriesDataRows as $row) {
            fwrite($queriesDataLogFile, $row);
        }

        fclose($queriesDataLogFile);

        // slow

        if ($slowLogEnabled) {
            $slowLogFilePath = abs_path('logs/mysql/slow.log');

            if (!file_exists($slowLogFilePath)) {
                write($slowLogFilePath);
            }

            $slowLogFile = fopen($slowLogFilePath, 'a');

            foreach ($slowRows as $row) {
                fwrite($slowLogFile, $row);
            }

            fclose($slowLogFile);
        }
    }
}
