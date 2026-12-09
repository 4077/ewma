<?php namespace ewma\controllers\main;

class XData extends \Controller
{
    public function _xj()
    {
        return _xj($this->data('input'));
    }

    public function xj_()
    {
        return strlen(xj_($this->data('input')));
    }

    public function xj64_()
    {
        return xj64_($this->data('input'));
    }

    public function _xj64()
    {
        return _xj64($this->data('input'));
    }

    public function xj64h_()
    {
        return xj64h_($this->data('input'));
    }

    public function _xj64h()
    {
        return _xj64h($this->data('input'));
    }
}
