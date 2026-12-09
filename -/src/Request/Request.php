<?php namespace ewma\Request;

use ewma\App\App;
use ewma\Service\Service;
use ewma\Controllers\Controller;
use ewma\Views\View;

class Request extends Service
{
    /**
     * @var \Symfony\Component\HttpFoundation\Request
     */
    protected $proxy;

    protected function boot()
    {
        $this->proxy = \Symfony\Component\HttpFoundation\Request::createFromGlobals();
    }

    protected $services = ['app'];

    /**
     * @var App
     */
    public $app = App::class;

    public function handleCliRequest($call)
    {
        $this->app->mode = App::REQUEST_MODE_CLI;

        $this->renderLogString($call);

        $response = $this->app->requestHandlerController->_call($call)->perform();

        $this->app->response->sendAppResponse($response);
    }

    public function handle()
    {
        if ('Fetch' == $this->proxy->headers->get('X-Requested-With')) {
            $this->handleFetchRequest();
        } elseif ($this->proxy->isXmlHttpRequest()) {
            $this->handleXmlHttpRequest();
        } else {
            $this->handleRouteRequest();
        }
    }

    private function handleFetchRequest()
    {
        $requestPayload = _j($this->proxy->getContent());

        $call = $requestPayload['call'] ?? ['-', []];
        $tab = $requestPayload['tab'] ?? null;
        $roundelay = $requestPayload['roundelay'] ?? [];

        $this->handleBackgroundRequest($call, $tab, $roundelay);
    }

    private function handleXmlHttpRequest()
    {
        $call = _j($this->proxy->request->get('call') ?: $this->proxy->query->get('call')) ?? ['-', []];
        $tab = $this->proxy->request->get('tab') ?: $this->proxy->query->get('tab');
        $roundelay = _j($this->proxy->request->get('roundelay'));

        $this->handleBackgroundRequest($call, $tab, $roundelay);
    }

    private function handleBackgroundRequest($call, $tab, $roundelay)
    {
        $this->app->roundelay->data(false, $roundelay);

        $this->app->mode = App::REQUEST_MODE_XHR;
        $this->app->tab = $tab;

        $sDevConsoleNetworkListen = false;
        $sDevConsoleNetworkBreak = false;

        if ($user = $this->app->access->getUser() and $user->isSuperuser()) {
            $whoops = new \Whoops\Run;
            $whoops->prependHandler(new \Whoops\Handler\JsonResponseHandler());
            $whoops->register();

            $sDevConsoleNetwork = $this->app->ewmaController->s('\ewma\dev\console\network~');

            $sDevConsoleNetworkListen = ap($sDevConsoleNetwork, 'listen');
            $sDevConsoleNetworkBreak = ap($sDevConsoleNetwork, 'break');
        }

        if ($sDevConsoleNetworkListen) {
            $callPath = $call[0];
            $callDataJson = j_($call[1]);

            if (false === strpos($callDataJson, '\/std-ui-dialogs main\/xhr:focus|ewma\/dev')) {
                $this->app->ewmaController->c('\ewma\dev\console\network app:write', [
                    'timestamp' => time(),
                    'tab'       => $this->app->tab,
                    'call'      => $call,
                ]);

                $this->app->ewmaController->c('\ewma\dev\console\network~:reload');
            }
        }

        $this->renderLogString($call);

        if ($call[0] != '-') {
            if ('#' == substr($call[0], 0, 1)) {
                $handlerSource = substr($call[0], 1);

                handlers()->render($handlerSource, $call[1]);
            } else {
                $this->app->requestHandlerController->_call($call)->perform(Controller::XHR);
            }
        }

        $this->app->response->sendAppResponse();
    }

    private function handleRouteRequest()
    {
        $this->app->mode = App::REQUEST_MODE_ROUTE;
        $this->app->tab = h(8);

        if ($user = $this->app->access->getUser() and $user->isSuperuser()) {
            $whoops = new \Whoops\Run;
            $handler = new \Whoops\Handler\PrettyPageHandler;

            $handler->setEditor(function ($filePath, $line) {
                $appConfig = $this->app->getConfig();

                if (ap($appConfig, 'docker/use')) {
                    $appRoot = ap($appConfig, 'docker/services/php/root');
                } else {
                    $appRoot = ap($appConfig, 'app/root');
                }

                $appRoot = (string)$appRoot;

                if (substr($filePath, 0, strlen((string)$appRoot)) == $appRoot) {
                    $filePath = trim_l_slash(substr($filePath, strlen((string)$appRoot)));
                }

                return 'phpstorm://open/?app=' . $this->app->getAppName() . '&file=' . $filePath . '&line=' . $line;
            });

            $whoops->prependHandler($handler);
            $whoops->register();
        }

        $this->setRoute();
        $this->setData();

        $this->renderLogString();

        $response = $this->app->ewmaController->c('~request:handle');

        if ($response instanceof View) {
            $response = $response->render();
        }

        $this->app->response->sendAppResponse($response);
    }

    public $data = [];

    private function setRoute()
    {
        $requestPath = rawurldecode($this->proxy->getPathInfo());

        $this->app->route = trim_slashes($requestPath);
    }

    private function setData()
    {
        $requestData = $this->proxy->query->all();

        foreach ($requestData as $path => $value) {
            $this->data($path, $value);
        }
    }

    public $logString;

    private function renderLogString($data = false)
    {
        $clientName = $this->app->rootController->_user('login') or
        $clientName = $this->app->session->getPublicKey();

        $output = [
            $this->app->host,
            $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '0.0.0.0',
            '[' . $clientName . ']'
        ];

        if ($this->app->mode == App::REQUEST_MODE_XHR) {
            $output[] = 'XHR: ' . $data[0] . ' ' . j_($data[1]);
        }

        if ($this->app->mode == App::REQUEST_MODE_CLI) {
            $output[] = 'CLI: ' . $data[0] . ' ' . j_($data[1]);
        }

        if ($this->app->mode == App::REQUEST_MODE_ROUTE) {
            $output[] = 'ROUTE: ' . $this->app->route . ($this->data ? ' DATA: ' . j_($this->data) : '');
        }

        $this->logString = implode(' ', $output);
    }

    /**
     * @param bool|false $path
     * @param null       $value
     *
     * @return $this|null
     */
    public function data($path = false, $value = null)
    {
        if (null !== $value) {
            ap($this->data, $path, $value);

            return $this;
        } else {
            return ap($this->data, $path);
        }
    }
}
