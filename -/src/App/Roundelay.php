<?php namespace ewma\App;

use ewma\Service\Service;

class Roundelay extends Service
{
    private $data = [];

    public function data($path = false, $value = null)
    {
        if (null !== $value) {
            ap($this->data, $path, $value);

            return $this;
        } else {
            return ap($this->data, $path);
        }
    }

    public function dataAA($data)
    {
        aa($this->data, $data);
    }

    public function dataRA($data)
    {
        ra($this->data, $data);
    }

    public function dataRR($data)
    {
        rr($this->data, $data);
    }
}
