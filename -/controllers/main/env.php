<?php namespace ewma\controllers\main;

class Env extends \Controller
{
    public function enableQueryLog()
    {
        write(abs_path('config/.env/queryLogEnabled'), true);
    }

    public function disableQueryLog()
    {
        write(abs_path('config/.env/queryLogEnabled'), false);
    }
}
