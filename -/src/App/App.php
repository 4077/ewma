<?php namespace ewma\App;

use ewma\Service\Service;

class App extends Service
{
    /**
     * @var self
     */
    public static $instance;

    /**
     * @param null $root
     *
     * @return \ewma\App\App
     * @throws \Exception
     */
    public static function getInstance($root = null, $mode = null)
    {
        if (null === static::$instance) {
            if (null == $root) {
                throw new \Exception('Get App instance without root');
            } else {
                $app = new self;

                $app->root = force_r_slash($root); // todo rm slash
                $app->publicRoot = $app->root . 'public_html';

                if (null !== $mode) {
                    $app->mode = $mode;
                }

                static::$instance = $app;
                static::$instance->__register__();
            }
        }

        return static::$instance;
    }

    protected $services = [
        'cache',
        'request',
        'response',
        'roundelay',
        'html',
        'css',
        'js',
        'access',
        'database',
        'events',
        'sessionEvents',
        'storageEvents',
        'session',
        'storage',
        'paths',
        'modules',
        'controllers',
        'views',
        'process',
        'processDispatcher',
        'openssl'
    ];

    /**
     * @var \ewma\Cache\Cache
     */
    public $cache = \ewma\Cache\Cache::class;

    /**
     * @var \ewma\Request\Request
     */
    public $request = \ewma\Request\Request::class;

    /**
     * @var \ewma\Response\Response
     */
    public $response = \ewma\Response\Response::class;

    /**
     * @var \ewma\App\Roundelay
     */
    public $roundelay = \ewma\App\Roundelay::class;

    /**
     * @var \ewma\Html\Html
     */
    public $html = \ewma\Html\Html::class;

    /**
     * @var \ewma\Css\Css
     */
    public $css = \ewma\Css\Css::class;

    /**
     * @var \ewma\Js\Js
     */
    public $js = \ewma\Js\Js::class;

    /**
     * @var \ewma\Access\Access
     */
    public $access = \ewma\Access\Access::class;

    /**
     * @var \ewma\Database\Service
     */
    public $database = \ewma\Database\Service::class;

    /**
     * @var \ewma\Events\Events
     */
    public $events = \ewma\Events\Events::class;

    /**
     * @var \ewma\SessionEvents\SessionEvents
     */
    public $sessionEvents = \ewma\SessionEvents\SessionEvents::class;

    /**
     * @var \ewma\StorageEvents\StorageEvents
     */
    public $storageEvents = \ewma\StorageEvents\StorageEvents::class;

    /**
     * @var \ewma\Session\Session
     */
    public $session = \ewma\Session\Session::class;

    /**
     * @var \ewma\Storage\Storage
     */
    public $storage = \ewma\Storage\Storage::class;

    /**
     * @var \ewma\Paths\Paths
     */
    public $paths = \ewma\Paths\Paths::class;

    /**
     * @var \ewma\Modules\Modules
     */
    public $modules = \ewma\Modules\Modules::class;

    /**
     * @var \ewma\Controllers\Controllers
     */
    public $controllers = \ewma\Controllers\Controllers::class;

    /**
     * @var \ewma\Views\Views
     */
    public $views = \ewma\Views\Views::class;

    /**
     * @var \ewma\Process\AppProcess
     */
    public $process = \ewma\Process\AppProcess::class;

    /**
     * @var \ewma\Process\ProcessDispatcher
     */
    public $processDispatcher = \ewma\Process\ProcessDispatcher::class;

    /**
     * @var \ewma\Openssl\Openssl
     */
    public $openssl = \ewma\Openssl\Openssl::class;

    //
    //
    //

    private $config = [];

    private $envsConfig = [];

    protected function boot()
    {
        $this->instanceRandomCode = k(4);

        chdir($this->root);

        mb_internal_encoding("UTF-8");

        #1 настройки кеша (обязательно перед #2)
        $this->cache->setDir(abs_path('cache'));
        $this->cache->setMode(\ewma\Cache\Cache::PHP);

        $rootModule = $this->modules->getRootModule();

        #2 загрузка конфига приложения (обязательно перед #3)
        $this->config = \ewma\App\Config::get();
        $this->envsConfig = \ewma\App\Config::getEnvsConfig();

        $this->name = \ewma\App\Config::getAppName();

        $this->setEnvName(\ewma\App\Config::getEnvName());

        #3 загрузка бд (обязательно перед #6)
        $this->database->up();

        #4 загрузка резолвера путей (обязательно перед #6)
        $this->paths->resolver->up();

        #5 контроллеры корневого модуля, модуля фреймворка и контроллер для выполнения запроса (обязательно перед #6)
        $this->rootController = $rootModule->getController();
        $this->ewmaController = $this->modules->getByNamespace('ewma')->getController();
        $this->requestHandlerController = $this->c('requestHandler');

        $this->ewmaController->c('~events:bindDispatchers');

        #6 авторизация
        if ($this->mode != self::REQUEST_MODE_CLI) {
            $this->access->auth->perform();
        }

        #7
        $this->storage->up();
        $this->session->up();

        #8 остальное
        $this->openssl->up();

        if ($this->mode == self::REQUEST_MODE_CLI) {
            $this->host = $this->getConfig('cli/host');
        } else {
            $this->host = $this->request->getHost();
        }

        $this->scheme = $this->request->getScheme();

        $sslHosts = l2a($this->getConfig('ssl_hosts'));

        if (in_array($this->host, $sslHosts)) {
            $this->url = force_r_slash('https://' . $this->host);
        } else {
            $this->url = force_r_slash($this->request->getSchemeAndHttpHost());
        }

        setlocale(LC_ALL, $this->getConfig('locale') ?? 'ru_RU.utf8');

        if (!headers_sent()) {
            header('Content-type: text/html; charset=utf-8'); // todo response
        }
    }

    /**
     * @var \ewma\Controllers\Controller
     */
    public $rootController;

    /**
     * @var \ewma\Controllers\Controller
     */
    public $requestHandlerController;

    /**
     * @var \ewma\Controllers\Controller
     */
    public $ewmaController;

    const REQUEST_MODE_ROUTE = 0;
    const REQUEST_MODE_XHR = 1;
    const REQUEST_MODE_CLI = 2;

    public $instanceRandomCode;

    private $name;
    private $envName;
    private $envFullName;

    public $mode;
    public $route;

    public $root;
    public $publicRoot;
    public $scheme;
    public $url;
    public $host;
    public $tab;

    public function getConfig($path = '')
    {
        return ap($this->config, $path);
    }

    public function getEnvConfig($envName, $path = '')
    {
        $envFullName = $this->getEnvFullName($envName);

        if ($envConfig = $this->envsConfig[$envFullName] ?? false) {
            return ap($envConfig, $path);
        }
    }

    // app

    public function getAppName()
    {
        return $this->name;
    }

    private function setAppName($name)
    {
        $this->name = $name;
    }

    // env

    public function setEnvName($envName)
    {
        $this->envFullName = $this->getEnvFullName($envName);

        [$this->name, $this->envName] = explode(':', $this->envFullName);
    }

    public function getEnvName()
    {
        return $this->envName;
    }

    public function getEnvFullName($envName = null)
    {
        if (null === $envName) {
            return $this->envFullName;
        } else {
            $parts = explode(':', $envName);

            if (count($parts) == 2) {
                return $envName;
            } elseif (count($parts) == 1) {
                return $this->name . ':' . $parts[0];
            } else {
                throw new \Exception('wrong env');
            }
        }
    }

    // pid

    private $pid;

    public function setPid($pid)
    {
        if (null === $this->pid) {
            $this->pid = $pid;
        }
    }

    public function getPid()
    {
        return $this->pid;
    }

    /**
     * @return \ewma\Controllers\Controller
     */
    public function c()
    {
        $args = func_get_args();

        if ($args) {
            $output = call_user_func_array([$this->rootController, 'c'], $args);
        } else {
            $output = $this->rootController;
        }

        return $output;
    }
}
