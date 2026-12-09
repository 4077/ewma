<?php namespace ewma\controllers\main;

class Events extends \Controller
{
    public function bindDispatchers()
    {
        if ($dispatchers = $this->_appConfig('app/eventDispatchers')) {
            foreach ($dispatchers as $dispatcher) {
                $this->app->c($dispatcher . ':bind');
            }
        }
    }
}
