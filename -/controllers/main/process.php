<?php namespace ewma\controllers\main;

class Process extends \Controller
{
    public function cleanup()
    {
        return $this->app->processDispatcher->cleanup();
    }

    public function clearTerminatedXPids()
    {
        return $this->cleanup();
    }
}
