<?php namespace ewma\Data;

class Recursion_kimi
{
    /** @var \Model[] */
    public $branch = [];

    public $level = 0;

    private $nestedBuilder;

    private $nodeHandler;

    private $exited = false;

    public function __construct()
    {
        $this->nestedBuilder = function ($model) {
            return $model->nested()->orderBy('position');
        };
    }

    public function setNestedBuilder(\Closure $builder): void
    {
        $this->nestedBuilder = $builder;
    }

    public function setNodeHandler(\Closure $handler): void
    {
        $this->nodeHandler = $handler;
    }

    public function break(): void
    {
        $this->exited = true;
    }

    public function leafToRoot(\Model $model)
    {
        $this->reset();

        return $this->walkLeafToRoot($model);
    }

    public function rootToLeaf(\Model $model, $parentOutput = null)
    {
        $this->reset();

        return $this->walkRootToLeaf($model, $parentOutput);
    }

    private function reset(): void
    {
        $this->exited = false;
        $this->level  = 0;
        $this->branch = [];
    }

    private function getNested(\Model $model)
    {
        return ($this->nestedBuilder)($model)->get();
    }

    private function walkLeafToRoot(\Model $model)
    {
        $nestedOutputs = [];

        foreach ($this->getNested($model) as $nestedModel) {
            if ($this->exited) {
                break;
            }

            $this->level++;
            $this->branch[] = $nestedModel;

            $nestedOutputs[] = $this->walkLeafToRoot($nestedModel);

            $this->level--;
            array_pop($this->branch);
        }

        if ($this->exited) {
            return null; // или другое «пустое» значение
        }

        return ($this->nodeHandler)($model, $nestedOutputs);
    }

    private function walkRootToLeaf(\Model $model, $parentOutput = null)
    {
        if ($this->exited) {
            return null;
        }

        $output = ($this->nodeHandler)($model, $parentOutput);

        foreach ($this->getNested($model) as $nestedModel) {
            if ($this->exited) {
                break;
            }

            $this->level++;
            $this->branch[] = $nestedModel;

            $output = $this->walkRootToLeaf($nestedModel, $output); // результат сохранён

            $this->level--;
            array_pop($this->branch);
        }

        return $output;
    }
}