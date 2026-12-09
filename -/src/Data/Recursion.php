<?php namespace ewma\Data;

class Recursion
{
    public $level = 0;

    public $branch = [];

    private $nestedBuilder;

    private $nodeHandler;

    public function __construct()
    {
        $this->nestedBuilder = function ($model) {
            return $model->nested()->orderBy('position');
        };
    }

    public function setNestedBuilder(\Closure $builder)
    {
        $this->nestedBuilder = $builder;
    }

    public function setNodeHandler(\Closure $handler)
    {
        $this->nodeHandler = $handler;
    }

    private $exited;

    public function break()
    {
        $this->exited = true;
    }

    public function leafToRoot(\Model $model)
    {
        $nestedOutputs = [];

        $nested = ($this->nestedBuilder)($model)->get();

        foreach ($nested as $nestedModel) {
            if ($this->exited) {
                break;
            }

            $this->level++;
            $this->branch[] = $nestedModel;

            $nestedOutputs[] = $this->leafToRoot($nestedModel);

            $this->level--;
            array_pop($this->branch);
        }

        $output = ($this->nodeHandler)($model, $nestedOutputs);

        return $output;
    }

    public function rootToLeaf(\Model $model, $parentOutput = null)
    {
        $nested = ($this->nestedBuilder)($model)->get();

        $output = ($this->nodeHandler)($model, $parentOutput);

        foreach ($nested as $nestedModel) {
            if ($this->exited) {
                break;
            }

            $this->level++;
            $this->branch[] = $nestedModel;

            $this->rootToLeaf($nestedModel, $output);

            $this->level--;
            array_pop($this->branch);
        }

        return $output;
    }
}
