<?php namespace ewma\controllers\main\html\dev;

class Xhr extends \Controller
{
    public $allow = self::XHR;

    public function getNavData()
    {
        $branch = $this->data('branch');

        $this->jquery("#ewma_dev_nav")->html($this->c('@nodesNav:view', [
            'branch' => $branch
        ]));
    }

    public function loadConsole()
    {
        $jqueryBuilder = $this->jquery("#ewma_dev_console");

        $jqueryBuilder->html($this->c('\ewma\dev\console~:view'));
    }
}
