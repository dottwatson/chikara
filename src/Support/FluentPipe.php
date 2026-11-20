<?php

namespace Chikara\Support;

use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Pipeline;
use ReflectionFunction;
use Throwable;

class FluentPipe
{
    protected array $pipes = [];

    protected bool $useTransaction = false;

    protected ?Closure $onError = null;

    public function __construct(
        protected mixed $passable
    ) {}

    public function then(callable|string $pipe): self
    {
        if ($pipe instanceof Closure && (new ReflectionFunction($pipe))->getNumberOfParameters() === 1) {
            $this->pipes[] = function ($passable, Closure $next) use ($pipe) {
                return $next($pipe($passable));
            };
        } else {
            $this->pipes[] = $pipe;
        }

        return $this;
    }

    public function thenIf(bool|Closure $condition, callable|string $pipe): self
    {
        $shouldRun = $condition instanceof Closure
            ? $condition($this->passable)
            : $condition;

        if ($shouldRun) {
            return $this->then($pipe);
        }

        return $this;
    }

    public function withTransaction(): self
    {
        $this->useTransaction = true;

        return $this;
    }

    public function catch(Closure $callback): self
    {
        $this->onError = $callback;

        return $this;
    }

    public function get(): mixed
    {
        $execution = fn () => Pipeline::send($this->passable)
            ->through($this->pipes)
            ->thenReturn();

        try {
            return $this->useTransaction
                ? DB::transaction($execution)
                : $execution();
        } catch (Throwable $e) {
            if ($this->onError) {
                return ($this->onError)($e, $this->passable);
            }

            throw $e;
        }
    }
}
