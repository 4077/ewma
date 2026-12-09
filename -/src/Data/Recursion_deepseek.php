<?php

namespace ewma\Data;

use Closure;
use Model;

class Recursion_deepseek
{
    public int $level = 0;

    public array $branch = [];

    private Closure $nestedBuilder;

    private ?Closure $nodeHandler = null;

    private bool $exited = false;

    public function __construct()
    {
        $this->nestedBuilder = static fn($model) => $model->nested()->orderBy('position');
    }

    public function setNestedBuilder(Closure $builder): void
    {
        $this->nestedBuilder = $builder;
    }

    public function setNodeHandler(Closure $handler): void
    {
        $this->nodeHandler = $handler;
    }

    public function stop(): void
    {
        $this->exited = true;
    }

    public function leafToRoot(Model $model): mixed
    {
        $this->resetState();

        return $this->runLeafToRoot($model);
    }

    public function rootToLeaf(Model $model, mixed $parentOutput = null): mixed
    {
        $this->resetState();

        $output = null;
        $this->runRootToLeaf($model, $parentOutput, $output);

        return $output;
    }

    private function runLeafToRoot(Model $model): mixed
    {
        $nestedOutputs = [];

        foreach (($this->nestedBuilder)($model)->get() as $nestedModel) {
            if ($this->exited) {
                break;
            }

            $this->enter($nestedModel);
            $nestedOutputs[] = $this->runLeafToRoot($nestedModel);
            $this->leave();
        }

        return ($this->nodeHandler)($model, $nestedOutputs);
    }

    private function runRootToLeaf(Model $model, mixed $parentOutput, mixed &$output): void
    {
        $output = ($this->nodeHandler)($model, $parentOutput);

        foreach (($this->nestedBuilder)($model)->get() as $nestedModel) {
            if ($this->exited) {
                break;
            }

            $this->enter($nestedModel);
            $this->runRootToLeaf($nestedModel, $output, $output);
            $this->leave();
        }
    }

    private function enter(Model $model): void
    {
        $this->level++;
        $this->branch[] = $model;
    }

    private function leave(): void
    {
        $this->level--;
        array_pop($this->branch);
    }

    private function resetState(): void
    {
        $this->level = 0;
        $this->branch = [];
        $this->exited = false;
    }
}